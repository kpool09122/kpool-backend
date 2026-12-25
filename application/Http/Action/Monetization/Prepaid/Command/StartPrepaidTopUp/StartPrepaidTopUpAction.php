<?php

declare(strict_types=1);

namespace Application\Http\Action\Monetization\Prepaid\Command\StartPrepaidTopUp;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\MonetizationContext;
use Application\Http\Exceptions\ConflictHttpException;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\ServiceUnavailableHttpException;
use Application\Http\Exceptions\UnauthorizedHttpException;
use Application\Http\Exceptions\UnprocessableEntityHttpException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodIdentifier;
use Source\Monetization\Prepaid\Application\Exception\ApprovedSnapshotRequiredException;
use Source\Monetization\Prepaid\Application\Exception\PrepaidTopUpGatewayException;
use Source\Monetization\Prepaid\Application\Exception\TopUpAmountOutOfRangeException;
use Source\Monetization\Prepaid\Application\Exception\TopUpConfigurationException;
use Source\Monetization\Prepaid\Application\Exception\TopUpIdempotencyConflictException;
use Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp\StartPrepaidTopUpInput;
use Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp\StartPrepaidTopUpInterface;
use Source\Monetization\Prepaid\Application\UseCase\Command\StartPrepaidTopUp\StartPrepaidTopUpOutput;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpIdempotencyKey;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpPaymentStatus;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Source\Monetization\Shared\Exception\InvalidPaymentMethodException;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class StartPrepaidTopUpAction
{
    public function __construct(
        private StartPrepaidTopUpInterface $startPrepaidTopUp,
        private AccountContext $accountContext,
        private MonetizationContext $monetizationContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(StartPrepaidTopUpRequest $request): JsonResponse
    {
        try {
            try {
                $input = new StartPrepaidTopUpInput(
                    $this->accountContext->principal()->accountIdentifier(),
                    $this->monetizationContext->principalIdentifier,
                    new PaymentMethodIdentifier($request->paymentMethodIdentifier()),
                    new Money($request->amount(), Currency::USD),
                    new TopUpIdempotencyKey($request->idempotencyKey()),
                );
                $output = new StartPrepaidTopUpOutput();
                // The reservation is a single atomic insert committed before any provider call.
                $this->startPrepaidTopUp->process($input, $output);
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            } catch (StepUpAuthenticationRequiredException $e) {
                throw new UnauthorizedHttpException(detail: error_message('recent_authentication_required', $this->actorContext->language->value), extensions: ['code' => 'recent_authentication_required'], previous: $e);
            } catch (TopUpIdempotencyConflictException $e) {
                throw new ConflictHttpException(detail: error_message('top_up_idempotency_conflict', $this->actorContext->language->value), extensions: ['code' => 'top_up_idempotency_conflict'], previous: $e);
            } catch (ApprovedSnapshotRequiredException $e) {
                throw new ConflictHttpException(detail: error_message('approved_account_snapshot_required', $this->actorContext->language->value), extensions: ['code' => 'approved_account_snapshot_required'], previous: $e);
            } catch (InvalidPaymentMethodException $e) {
                throw new ConflictHttpException(detail: error_message('invalid_payment_method', $this->actorContext->language->value), extensions: ['code' => 'invalid_payment_method'], previous: $e);
            } catch (TopUpAmountOutOfRangeException|InvalidArgumentException $e) {
                throw new UnprocessableEntityHttpException(detail: error_message('top_up_amount_out_of_range', $this->actorContext->language->value), extensions: ['code' => 'top_up_amount_out_of_range'], previous: $e);
            } catch (PrepaidTopUpGatewayException|TopUpConfigurationException $e) {
                throw new ServiceUnavailableHttpException(previous: $e);
            }
        } catch (ForbiddenHttpException|UnauthorizedHttpException|ConflictHttpException|UnprocessableEntityHttpException $e) {
            $this->logger->error((string) $e);

            return response()->json($e->toProblemDetails(), $e->getHttpStatus(), ['Cache-Control' => 'no-store']);
        } catch (ServiceUnavailableHttpException $e) {
            $this->logger->error('Prepaid top-up is unavailable; retry the original idempotency key.');

            return response()->json($e->toProblemDetails(), $e->getHttpStatus(), ['Cache-Control' => 'no-store']);
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }
        $status = match ($output->status()) {
            TopUpPaymentStatus::PENDING => Response::HTTP_ACCEPTED,
            TopUpPaymentStatus::REJECTED => Response::HTTP_PAYMENT_REQUIRED,
            default => $output->created() ? Response::HTTP_CREATED : Response::HTTP_OK,
        };

        return response()->json($output->toArray(), $status)->header('Cache-Control', 'no-store');
    }
}

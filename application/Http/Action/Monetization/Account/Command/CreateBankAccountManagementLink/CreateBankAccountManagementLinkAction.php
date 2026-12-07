<?php

declare(strict_types=1);

namespace Application\Http\Action\Monetization\Account\Command\CreateBankAccountManagementLink;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\MonetizationContext;
use Application\Http\Exceptions\ConflictHttpException;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\ServiceUnavailableHttpException;
use Application\Http\Exceptions\UnauthorizedHttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLinkInput;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLinkInterface;
use Source\Monetization\Account\Application\UseCase\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLinkOutput;
use Source\Monetization\Account\Domain\Exception\ConnectedAccountNotLinkedException;
use Source\Monetization\Account\Infrastructure\Exception\StripeConnectException;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class CreateBankAccountManagementLinkAction
{
    public function __construct(
        private CreateBankAccountManagementLinkInterface $createBankAccountManagementLink,
        private AccountContext $accountContext,
        private MonetizationContext $monetizationContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(): JsonResponse
    {
        try {
            try {
                $input = new CreateBankAccountManagementLinkInput(
                    $this->accountContext->principal()->accountIdentifier(),
                    $this->monetizationContext->principalIdentifier,
                );
                $output = new CreateBankAccountManagementLinkOutput();
                DB::transaction(fn () => $this->createBankAccountManagementLink->process($input, $output));
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            } catch (StepUpAuthenticationRequiredException $e) {
                throw new UnauthorizedHttpException(detail: error_message('recent_authentication_required', $this->actorContext->language->value), extensions: ['code' => 'recent_authentication_required'], previous: $e);
            } catch (StripeConnectException $e) {
                throw new ServiceUnavailableHttpException(previous: $e);
            } catch (ConnectedAccountNotLinkedException $e) {
                throw new ConflictHttpException(detail: error_message('connected_account_not_linked', $this->actorContext->language->value), previous: $e);
            }
        } catch (ForbiddenHttpException|UnauthorizedHttpException|ConflictHttpException $e) {
            $this->logger->error((string) $e);

            return response()->json($e->toProblemDetails(), $e->getHttpStatus());
        } catch (ServiceUnavailableHttpException $e) {
            $this->logger->error('Bank account link issuance failed.');

            return response()->json($e->toProblemDetails(), $e->getHttpStatus());
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }

        return response()->json($output->toArray(), Response::HTTP_OK)->header('Cache-Control', 'no-store');
    }
}

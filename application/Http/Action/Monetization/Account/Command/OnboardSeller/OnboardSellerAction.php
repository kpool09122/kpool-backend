<?php

declare(strict_types=1);

namespace Application\Http\Action\Monetization\Account\Command\OnboardSeller;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\MonetizationContext;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\ServiceUnavailableHttpException;
use Application\Http\Exceptions\UnauthorizedHttpException;
use Application\Http\Exceptions\UnprocessableEntityHttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Application\UseCase\Command\OnboardSeller\OnboardSellerInput;
use Source\Monetization\Account\Application\UseCase\Command\OnboardSeller\OnboardSellerInterface;
use Source\Monetization\Account\Application\UseCase\Command\OnboardSeller\OnboardSellerOutput;
use Source\Monetization\Account\Domain\Exception\CapabilityAlreadyGrantedException;
use Source\Monetization\Account\Domain\Exception\ConnectedAccountAlreadyLinkedException;
use Source\Monetization\Account\Domain\Exception\UnsupportedOnboardingCountryException;
use Source\Monetization\Account\Infrastructure\Exception\StripeConnectException;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\ValueObject\CountryCode;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class OnboardSellerAction
{
    public function __construct(
        private OnboardSellerInterface $onboardSeller,
        private AccountContext $accountContext,
        private MonetizationContext $monetizationContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(OnboardSellerRequest $request): JsonResponse
    {
        try {
            try {
                $input = new OnboardSellerInput(
                    $this->accountContext->principal()->accountIdentifier(),
                    $this->monetizationContext->principalIdentifier,
                    CountryCode::from($request->countryCode()),
                );
                $output = new OnboardSellerOutput();
                DB::transaction(fn () => $this->onboardSeller->process($input, $output));
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            } catch (StepUpAuthenticationRequiredException $e) {
                throw new UnauthorizedHttpException(detail: error_message('recent_authentication_required', $this->actorContext->language->value), extensions: ['code' => 'recent_authentication_required'], previous: $e);
            } catch (UnsupportedOnboardingCountryException $e) {
                throw new UnprocessableEntityHttpException(extensions: ['code' => 'unsupported_onboarding_country'], previous: $e);
            } catch (StripeConnectException $e) {
                throw new ServiceUnavailableHttpException(previous: $e);
            } catch (CapabilityAlreadyGrantedException|ConnectedAccountAlreadyLinkedException $e) {
                throw new ServiceUnavailableHttpException(previous: $e);
            }
        } catch (ForbiddenHttpException|UnauthorizedHttpException|UnprocessableEntityHttpException $e) {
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

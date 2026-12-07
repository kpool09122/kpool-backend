<?php

declare(strict_types=1);

namespace Application\Http\Action\Monetization\Account\Query\GetBankAccounts;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\MonetizationContext;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\UnauthorizedHttpException;
use Illuminate\Http\JsonResponse;
use Psr\Log\LoggerInterface;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsInput;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsInterface;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsOutput;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class GetBankAccountsAction
{
    public function __construct(
        private GetBankAccountsInterface $getBankAccounts,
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
                $input = new GetBankAccountsInput($this->accountContext->principal()->accountIdentifier(), $this->monetizationContext->principalIdentifier);
                $output = new GetBankAccountsOutput();
                $this->getBankAccounts->process($input, $output);
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            } catch (StepUpAuthenticationRequiredException $e) {
                throw new UnauthorizedHttpException(
                    detail: error_message('recent_authentication_required', $this->actorContext->language->value),
                    extensions: ['code' => 'recent_authentication_required'],
                    previous: $e,
                );
            }
        } catch (ForbiddenHttpException|UnauthorizedHttpException $e) {
            $this->logger->error((string) $e);

            return response()->json($e->toProblemDetails(), $e->getHttpStatus());
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }

        return response()->json($output->toArray(), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }
}

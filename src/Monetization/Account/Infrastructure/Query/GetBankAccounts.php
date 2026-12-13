<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Infrastructure\Query;

use Application\Models\Monetization\MonetizationAccount;
use Application\Models\Monetization\MonetizationPayoutAccount;
use Source\Account\Principal\Application\Service\PrincipalReachabilityInterface;
use Source\Identity\Application\Service\StepUpAuthenticationStorageServiceInterface;
use Source\Identity\Domain\Exception\StepUpAuthenticationRequiredException;
use Source\Identity\Domain\ValueObject\StepUpAuthenticationScope;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\BankAccountReadModel;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsInputPort;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsInterface;
use Source\Monetization\Account\Application\UseCase\Query\GetBankAccounts\GetBankAccountsOutputPort;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\Capability;
use Source\Monetization\Account\Domain\ValueObject\PayoutAccountStatus;
use Source\Monetization\Account\Infrastructure\Exception\StripeConnectException;
use Source\Monetization\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Monetization\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Monetization\Principal\Domain\ValueObject\Action;
use Source\Monetization\Principal\Domain\ValueObject\PrincipalStatus;
use Source\Monetization\Principal\Domain\ValueObject\Resource;
use Source\Monetization\Principal\Domain\ValueObject\ResourceType;
use Source\Monetization\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\Support\TypedValue;
use Source\Shared\Domain\ValueObject\CountryCode;

readonly class GetBankAccounts implements GetBankAccountsInterface
{
    public function __construct(
        private PrincipalRepositoryInterface $principalRepository,
        private PrincipalReachabilityInterface $principalReachability,
        private PolicyEvaluatorInterface $policyEvaluator,
        private StepUpAuthenticationStorageServiceInterface $stepUpAuthenticationStorageService,
        private ConnectGatewayInterface $connectGateway,
    ) {
    }

    /**
     * @throws UnauthorizedException
     * @throws StepUpAuthenticationRequiredException
     */
    public function process(GetBankAccountsInputPort $input, GetBankAccountsOutputPort $output): void
    {
        $principal = $this->principalRepository->findById($input->operatorPrincipalIdentifier());
        if ($principal === null
            || $principal->status() !== PrincipalStatus::ACTIVE
            || (string) $principal->accountIdentifier() !== (string) $input->accountIdentifier()
            || ! $this->principalReachability->canAccess($principal->identityIdentifier(), $input->accountIdentifier())
            || ! $this->policyEvaluator->evaluate($principal, Action::BANK_ACCOUNT_MANAGE, new Resource(ResourceType::BANK_ACCOUNT, $input->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $this->stepUpAuthenticationStorageService->requireValid($principal->identityIdentifier(), StepUpAuthenticationScope::RECENT_AUTHENTICATION);

        $account = MonetizationAccount::query()->select(['id', 'capabilities'])->where('account_id', (string) $input->accountIdentifier())->first();
        if ($account === null) {
            $output->output(false, [], $this->onboardingCountryCodes());

            return;
        }
        $banks = MonetizationPayoutAccount::query()
            ->select(['id', 'bank_name', 'last4', 'currency', 'is_default'])
            ->where('monetization_account_id', $account->id)
            ->where('status', PayoutAccountStatus::ACTIVE->value)
            ->orderBy('id')->get()
            ->map(static fn (MonetizationPayoutAccount $bank): BankAccountReadModel => new BankAccountReadModel($bank->id, $bank->bank_name, $bank->last4, $bank->currency, $bank->is_default))->all();

        $capabilities = TypedValue::stringArray(json_decode($account->capabilities, true, 512, JSON_THROW_ON_ERROR));
        $output->output(
            in_array(Capability::RECEIVE_PAYOUT->value, $capabilities, true),
            array_values($banks),
            $banks === [] ? $this->onboardingCountryCodes() : null,
        );
    }

    /** @return list<string>|null */
    private function onboardingCountryCodes(): ?array
    {
        try {
            return array_map(static fn (CountryCode $code): string => $code->value, $this->connectGateway->supportedOnboardingCountries());
        } catch (StripeConnectException) {
            return null;
        }
    }
}

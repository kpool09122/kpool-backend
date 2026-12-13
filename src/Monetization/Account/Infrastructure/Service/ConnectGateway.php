<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Infrastructure\Service;

use Application\Http\Client\StripeClient\CreateAccountLink\CreateAccountLinkRequest;
use Application\Http\Client\StripeClient\CreateConnectedAccount\CreateConnectedAccountRequest;
use Application\Http\Client\StripeClient\RetrieveAccount\RetrieveAccountRequest;
use Application\Http\Client\StripeClient\StripeClient;
use Psr\Log\LoggerInterface;
use Source\Monetization\Account\Domain\Exception\PayoutAccountSynchronizationException;
use Source\Monetization\Account\Domain\Service\ConnectGatewayInterface;
use Source\Monetization\Account\Domain\ValueObject\ConnectAccountStatus;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalPayoutAccount;
use Source\Monetization\Account\Domain\ValueObject\PayoutAccountMeta;
use Source\Monetization\Account\Infrastructure\Exception\StripeConnectException;
use Source\Shared\Domain\Support\TypedValue;
use Source\Shared\Domain\ValueObject\CountryCode;
use Source\Shared\Domain\ValueObject\Email;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\UnexpectedValueException;

readonly class ConnectGateway implements ConnectGatewayInterface
{
    public function __construct(
        private StripeClient $stripeClient,
        private LoggerInterface $logger,
    ) {
    }

    /** @return list<CountryCode> */
    public function supportedOnboardingCountries(): array
    {
        try {
            $supported = $this->stripeClient->supportedTransferCountries();
        } catch (ApiErrorException|UnexpectedValueException $e) {
            $this->logger->warning('Failed to load Stripe Connect transfer countries.');

            throw new StripeConnectException('Failed to load Stripe Connect transfer countries.', previous: $e);
        }

        return array_values(array_filter(
            CountryCode::cases(),
            static fn (CountryCode $country): bool => in_array($country->value, $supported, true),
        ));
    }

    /**
     * @throws StripeConnectException
     */
    public function createConnectedAccount(Email $email, CountryCode $countryCode): ConnectedAccountId
    {
        try {
            $request = new CreateConnectedAccountRequest(
                email: (string) $email,
                country: $countryCode->value,
            );

            $response = $this->stripeClient->createConnectedAccount($request);

            $this->logger->info('Stripe Connected Account created', [
                'account_id' => $response->id(),
                'email' => (string) $email,
                'country' => $countryCode->value,
            ]);

            return new ConnectedAccountId($response->id());
        } catch (ApiErrorException $e) {
            $this->logger->error('Failed to create Stripe Connected Account', [
                'email' => (string) $email,
                'country' => $countryCode->value,
                'error' => $e->getMessage(),
                'code' => $e->getError()?->code,
            ]);

            throw new StripeConnectException(
                sprintf('Failed to create connected account: %s', $e->getMessage()),
                $e
            );
        }
    }

    /**
     * @throws StripeConnectException
     */
    public function createAccountLink(
        ConnectedAccountId $accountId
    ): string {
        try {
            $bankAccountUrl = rtrim(TypedValue::string(config('app.frontend_url')), '/') . '/admin/monetization/bank-accounts';
            $request = new CreateAccountLinkRequest(
                accountId: (string) $accountId,
                refreshUrl: $bankAccountUrl,
                returnUrl: $bankAccountUrl,
            );

            $response = $this->stripeClient->createAccountLink($request);

            $this->logger->info('Stripe Account Link created', [
                'account_id' => (string) $accountId,
            ]);

            return $response->url();
        } catch (ApiErrorException $e) {
            $this->logger->error('Failed to create Stripe Account Link');

            throw new StripeConnectException('Failed to create account link.', $e);
        }
    }

    /** @throws StripeConnectException */
    public function createLoginLink(ConnectedAccountId $accountId): string
    {
        try {
            return $this->stripeClient->createLoginLink((string) $accountId);
        } catch (ApiErrorException $e) {
            $this->logger->error('Failed to create Stripe Login Link');

            throw new StripeConnectException('Failed to create login link.', $e);
        }
    }

    /**
     * @return list<ExternalPayoutAccount>
     * @throws PayoutAccountSynchronizationException
     */
    public function getPayoutAccounts(ConnectedAccountId $accountId): array
    {
        try {
            $result = [];
            foreach ($this->stripeClient->listBankAccounts((string) $accountId) as $bank) {
                $result[] = new ExternalPayoutAccount(
                    new ExternalAccountId($bank->id),
                    new PayoutAccountMeta(bankName: $bank->bank_name, last4: $bank->last4, country: $bank->country, currency: $bank->currency),
                    $bank->default_for_currency ?? false,
                );
            }

            return $result;
        } catch (ApiErrorException|UnexpectedValueException) {
            // Provider exception chains may contain bank details; keep them out of logs and queued failures.
            throw new PayoutAccountSynchronizationException();
        }
    }

    /**
     * @throws StripeConnectException
     */
    public function getAccountStatus(ConnectedAccountId $accountId): ConnectAccountStatus
    {
        try {
            $request = new RetrieveAccountRequest(
                accountId: (string) $accountId,
            );

            $response = $this->stripeClient->retrieveAccount($request);

            if (! $response->detailsSubmitted()) {
                return ConnectAccountStatus::PENDING;
            }

            if ($response->disabledReason() !== null) {
                return ConnectAccountStatus::RESTRICTED;
            }

            if ($response->chargesEnabled() && $response->payoutsEnabled()) {
                return ConnectAccountStatus::ENABLED;
            }

            return ConnectAccountStatus::RESTRICTED;
        } catch (ApiErrorException $e) {
            $this->logger->error('Failed to retrieve Stripe Account status', [
                'account_id' => (string) $accountId,
                'error' => $e->getMessage(),
                'code' => $e->getError()?->code,
            ]);

            throw new StripeConnectException(
                sprintf('Failed to get account status: %s', $e->getMessage()),
                $e
            );
        }
    }
}

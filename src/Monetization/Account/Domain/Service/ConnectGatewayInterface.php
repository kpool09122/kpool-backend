<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Domain\Service;

use Source\Monetization\Account\Domain\Exception\PayoutAccountSynchronizationException;
use Source\Monetization\Account\Domain\ValueObject\ConnectAccountStatus;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalPayoutAccount;
use Source\Monetization\Account\Infrastructure\Exception\StripeConnectException;
use Source\Shared\Domain\ValueObject\CountryCode;
use Source\Shared\Domain\ValueObject\Email;

interface ConnectGatewayInterface
{
    /**
     * @return list<CountryCode>
     * @throws StripeConnectException
     */
    public function supportedOnboardingCountries(): array;

    /**
     * 販売者用のStripe Connected Accountを作成
     *
     * @param Email $email
     * @param CountryCode $countryCode
     * @return ConnectedAccountId
     * @throws StripeConnectException
     */
    public function createConnectedAccount(Email $email, CountryCode $countryCode): ConnectedAccountId;

    /** @throws StripeConnectException */
    public function createAccountLink(ConnectedAccountId $accountId): string;

    /** @throws StripeConnectException */
    public function createLoginLink(ConnectedAccountId $accountId): string;

    /**
     * アカウントの検証状態を取得
     *
     * @param ConnectedAccountId $accountId
     * @return ConnectAccountStatus
     * @throws StripeConnectException
     */
    public function getAccountStatus(ConnectedAccountId $accountId): ConnectAccountStatus;

    /**
     * @return list<ExternalPayoutAccount>
     * @throws PayoutAccountSynchronizationException
     */
    public function getPayoutAccounts(ConnectedAccountId $accountId): array;
}

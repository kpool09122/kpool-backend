<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Application\Service;

use Source\Monetization\Account\Application\Exception\CardGatewayException;
use Source\Monetization\Account\Application\Exception\CardRegistrationRejectedException;
use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\SetupIntentIdentifier;

interface CardGatewayInterface
{
    /** @throws CardGatewayException */
    public function createCustomer(MonetizationAccountIdentifier $accountIdentifier): PaymentCustomerId;

    /** @throws CardGatewayException */
    public function prepareRegistration(PaymentCustomerId $customerId, ExternalPaymentMethodId $externalPaymentMethodId): CardRegistrationPreparation;

    /**
     * @throws CardGatewayException
     * @throws CardRegistrationRejectedException
     */
    public function getUnattachedCard(ExternalPaymentMethodId $externalPaymentMethodId): VerifiedCard;

    /**
     * Schedules detachment after commit when a transaction is open.
     *
     * @throws CardGatewayException
     * @throws CardRegistrationRejectedException
     */
    public function detach(PaymentCustomerId $customerId, ExternalPaymentMethodId $externalPaymentMethodId): void;

    /** @throws CardGatewayException */
    public function findAttachedCard(PaymentCustomerId $customerId, ExternalPaymentMethodId $externalPaymentMethodId): ?VerifiedCard;

    /**
     * @throws CardGatewayException
     * @throws CardRegistrationRejectedException
     */
    public function verify(PaymentCustomerId $customerId, SetupIntentIdentifier $setupIntentIdentifier): VerifiedCard;
}

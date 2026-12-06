<?php

declare(strict_types=1);

namespace Source\Monetization\Account\Infrastructure\Service;

use Application\Http\Client\StripeClient\StripeClient;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use Source\Monetization\Account\Application\Exception\CardGatewayException;
use Source\Monetization\Account\Application\Exception\CardRegistrationRejectedException;
use Source\Monetization\Account\Application\Service\CardGatewayInterface;
use Source\Monetization\Account\Application\Service\CardRegistrationPreparation;
use Source\Monetization\Account\Application\Service\VerifiedCard;
use Source\Monetization\Account\Domain\ValueObject\ExternalPaymentMethodId;
use Source\Monetization\Account\Domain\ValueObject\MonetizationAccountIdentifier;
use Source\Monetization\Account\Domain\ValueObject\PaymentCustomerId;
use Source\Monetization\Account\Domain\ValueObject\PaymentMethodMeta;
use Source\Monetization\Account\Domain\ValueObject\SetupIntentIdentifier;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\InvalidRequestException;
use Stripe\PaymentMethod as StripePaymentMethod;

readonly class CardGateway implements CardGatewayInterface
{
    public function __construct(
        private StripeClient $stripeClient,
        private LoggerInterface $logger,
    ) {
    }

    public function createCustomer(MonetizationAccountIdentifier $accountIdentifier): PaymentCustomerId
    {
        try {
            return new PaymentCustomerId($this->stripeClient->createPaymentCustomer((string) $accountIdentifier));
        } catch (ApiErrorException) {
            throw new CardGatewayException();
        }
    }

    public function prepareRegistration(PaymentCustomerId $customerId, ExternalPaymentMethodId $externalPaymentMethodId): CardRegistrationPreparation
    {
        try {
            $intent = $this->stripeClient->createCardSetupIntent((string) $customerId, (string) $externalPaymentMethodId);
            if ($intent->client_secret === null) {
                throw new CardGatewayException();
            }

            return new CardRegistrationPreparation(new SetupIntentIdentifier($intent->id), $intent->client_secret);
        } catch (ApiErrorException) {
            throw new CardGatewayException();
        }
    }

    public function detach(PaymentCustomerId $customerId, ExternalPaymentMethodId $externalPaymentMethodId): void
    {
        if (DB::transactionLevel() === 0) {
            $this->detachFromStripe($customerId, $externalPaymentMethodId);

            return;
        }

        DB::afterCommit(function () use ($customerId, $externalPaymentMethodId): void {
            try {
                $this->detachFromStripe($customerId, $externalPaymentMethodId);
            } catch (CardGatewayException|CardRegistrationRejectedException) {
                $this->logger->warning('Failed to detach a payment method after commit.', [
                    'payment_method_id' => (string) $externalPaymentMethodId,
                ]);
            }
        });
    }

    public function getUnattachedCard(ExternalPaymentMethodId $externalPaymentMethodId): VerifiedCard
    {
        try {
            $method = $this->stripeClient->retrievePaymentMethodObject((string) $externalPaymentMethodId);
        } catch (InvalidRequestException $e) {
            if ($e->getStripeCode() === 'resource_missing') {
                throw new CardRegistrationRejectedException();
            }

            throw new CardGatewayException();
        } catch (ApiErrorException) {
            throw new CardGatewayException();
        }

        $card = $this->readCard($method);
        if ($card === null || $method->customer !== null) {
            throw new CardRegistrationRejectedException();
        }

        return $card;
    }

    public function findAttachedCard(PaymentCustomerId $customerId, ExternalPaymentMethodId $externalPaymentMethodId): ?VerifiedCard
    {
        try {
            $method = $this->stripeClient->retrievePaymentMethodObject((string) $externalPaymentMethodId);

            return $method->customer === (string) $customerId ? $this->readCard($method) : null;
        } catch (ApiErrorException) {
            throw new CardGatewayException();
        }
    }

    public function verify(PaymentCustomerId $customerId, SetupIntentIdentifier $setupIntentIdentifier): VerifiedCard
    {
        try {
            $intent = $this->stripeClient->retrieveCardSetupIntent((string) $setupIntentIdentifier);
            if ($intent->status !== 'succeeded' || $intent->customer !== (string) $customerId
                || $intent->usage !== 'off_session' || ! is_string($intent->payment_method)) {
                throw new CardRegistrationRejectedException();
            }
            $preparedPaymentMethod = $intent->metadata['registration_payment_method'] ?? null;
            if ($preparedPaymentMethod !== null && $preparedPaymentMethod !== $intent->payment_method) {
                throw new CardRegistrationRejectedException();
            }

            $method = $this->stripeClient->retrievePaymentMethodObject($intent->payment_method);
            $card = $this->readCard($method);
            if ($card === null || $method->customer !== (string) $customerId) {
                throw new CardRegistrationRejectedException();
            }

            return $card;
        } catch (ApiErrorException) {
            // Provider payloads and client secrets must not enter application exception chains.
            throw new CardGatewayException();
        }
    }

    private function detachFromStripe(PaymentCustomerId $customerId, ExternalPaymentMethodId $externalPaymentMethodId): void
    {
        try {
            $method = $this->stripeClient->retrievePaymentMethodObject((string) $externalPaymentMethodId);
            if ($method->customer === null) {
                return;
            }
            if ($method->customer !== (string) $customerId || $method->type !== 'card') {
                throw new CardRegistrationRejectedException();
            }
            $detached = $this->stripeClient->detachPaymentMethod((string) $externalPaymentMethodId);
            if ($detached->customer !== null) {
                throw new CardGatewayException();
            }
        } catch (ApiErrorException) {
            throw new CardGatewayException();
        }
    }

    private function readCard(StripePaymentMethod $method): ?VerifiedCard
    {
        if ($method->type !== 'card' || ! isset($method->card)) {
            return null;
        }

        $details = $method->card;
        $fingerprint = $details['fingerprint'] ?? null;

        return new VerifiedCard(
            new ExternalPaymentMethodId($method->id),
            new PaymentMethodMeta($details->brand, $details->last4, $details->exp_month, $details->exp_year),
            is_string($fingerprint) ? $fingerprint : null,
        );
    }
}

<?php

declare(strict_types=1);

namespace Source\Monetization\Prepaid\Infrastructure\Service;

use Application\Http\Client\StripeClient\StripeClient;
use DateTimeImmutable;
use InvalidArgumentException;
use Source\Monetization\Payment\Domain\ValueObject\StripePaymentIntentId;
use Source\Monetization\Prepaid\Application\Exception\PrepaidTopUpGatewayException;
use Source\Monetization\Prepaid\Application\Service\PrepaidTopUpGatewayInterface;
use Source\Monetization\Prepaid\Application\Service\TopUpPaymentResult;
use Source\Monetization\Prepaid\Domain\Entity\PrepaidTopUp;
use Source\Monetization\Prepaid\Domain\ValueObject\TopUpPaymentStatus;
use Source\Monetization\Shared\Exception\InvalidPaymentMethodException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\CardException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\PaymentIntent;

readonly class PrepaidTopUpGateway implements PrepaidTopUpGatewayInterface
{
    public function __construct(private StripeClient $stripeClient)
    {
    }

    /**
     * @throws PrepaidTopUpGatewayException
     * @throws InvalidPaymentMethodException
     */
    public function startOrResume(PrepaidTopUp $topUp): TopUpPaymentResult
    {
        // Stripe may prune idempotency keys after 24h. Never recreate an unresolved older payment.
        if ($topUp->paymentIntentId() === null && $topUp->createdAt() <= new DateTimeImmutable('-23 hours')) {
            throw new PrepaidTopUpGatewayException();
        }

        try {
            $method = $this->stripeClient->retrievePaymentMethodObject((string) $topUp->externalPaymentMethodId());
            if ($method->type !== 'card' || $method->customer !== (string) $topUp->paymentCustomerId()) {
                throw new InvalidPaymentMethodException();
            }

            try {
                $intent = $topUp->paymentIntentId() === null
                    ? $this->stripeClient->createPrepaidTopUpIntent($topUp->money()->amount(), (string) $topUp->paymentCustomerId(), (string) $topUp->externalPaymentMethodId(), (string) $topUp->topUpIdentifier())
                    : $this->stripeClient->retrievePrepaidTopUpIntent((string) $topUp->paymentIntentId());
            } catch (CardException $e) {
                $failedIntent = $e->getError()?->payment_intent;
                if (! $failedIntent instanceof PaymentIntent) {
                    throw new PrepaidTopUpGatewayException();
                }
                $intent = $failedIntent;
            }
            if ($intent->amount !== $topUp->money()->amount() || $intent->currency !== 'usd'
                || $intent->customer !== (string) $topUp->paymentCustomerId()
                || $intent->metadata['prepaid_top_up_id'] !== (string) $topUp->topUpIdentifier()
                || ($topUp->paymentIntentId() !== null && $intent->id !== (string) $topUp->paymentIntentId())
                || ($intent->payment_method !== (string) $topUp->externalPaymentMethodId()
                    && ! ($intent->payment_method === null && $intent->status === 'requires_payment_method'))) {
                throw new PrepaidTopUpGatewayException();
            }
            $status = match ($intent->status) {
                'requires_action' => TopUpPaymentStatus::REQUIRES_ACTION,
                'succeeded', 'processing' => TopUpPaymentStatus::PENDING,
                'requires_payment_method', 'canceled' => TopUpPaymentStatus::REJECTED,
                default => throw new PrepaidTopUpGatewayException(),
            };
            if ($status === TopUpPaymentStatus::REQUIRES_ACTION && ($intent->client_secret === null || $intent->client_secret === '')) {
                throw new PrepaidTopUpGatewayException();
            }

            return new TopUpPaymentResult(new StripePaymentIntentId($intent->id), $status, $status === TopUpPaymentStatus::REQUIRES_ACTION ? $intent->client_secret : null);
        } catch (ApiErrorException|UnexpectedValueException|InvalidArgumentException) {
            // Do not retain provider payloads or client secrets in exception chains or logs.
            throw new PrepaidTopUpGatewayException();
        }
    }
}

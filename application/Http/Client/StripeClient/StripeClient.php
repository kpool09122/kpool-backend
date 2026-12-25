<?php

declare(strict_types=1);

namespace Application\Http\Client\StripeClient;

use Application\Http\Client\StripeClient\CapturePaymentIntent\CapturePaymentIntentRequest;
use Application\Http\Client\StripeClient\CapturePaymentIntent\CapturePaymentIntentResponse;
use Application\Http\Client\StripeClient\CreateAccountLink\CreateAccountLinkRequest;
use Application\Http\Client\StripeClient\CreateAccountLink\CreateAccountLinkResponse;
use Application\Http\Client\StripeClient\CreateConnectedAccount\CreateConnectedAccountRequest;
use Application\Http\Client\StripeClient\CreateConnectedAccount\CreateConnectedAccountResponse;
use Application\Http\Client\StripeClient\CreatePaymentIntent\CreatePaymentIntentRequest;
use Application\Http\Client\StripeClient\CreatePaymentIntent\CreatePaymentIntentResponse;
use Application\Http\Client\StripeClient\CreateRefund\CreateRefundRequest;
use Application\Http\Client\StripeClient\CreateRefund\CreateRefundResponse;
use Application\Http\Client\StripeClient\CreateTransfer\CreateTransferRequest;
use Application\Http\Client\StripeClient\CreateTransfer\CreateTransferResponse;
use Application\Http\Client\StripeClient\RetrieveAccount\RetrieveAccountRequest;
use Application\Http\Client\StripeClient\RetrieveAccount\RetrieveAccountResponse;
use Application\Http\Client\StripeClient\RetrievePaymentMethod\RetrievePaymentMethodRequest;
use Application\Http\Client\StripeClient\RetrievePaymentMethod\RetrievePaymentMethodResponse;
use Stripe\BankAccount;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\PaymentIntent;
use Stripe\PaymentMethod;
use Stripe\SetupIntent;
use Stripe\StripeClient as BaseStripeClient;

class StripeClient
{
    private ?BaseStripeClient $client = null;

    public function __construct(
        private readonly string $secretKey,
        private readonly string $apiVersion = '2026-09-30.endive',
    ) {
    }

    /**
     * @throws ApiErrorException
     */
    public function createTransfer(CreateTransferRequest $request): CreateTransferResponse
    {
        $transfer = $this->client()->transfers->create([
            'amount' => $request->amount(),
            'currency' => $request->currency(),
            'destination' => $request->destination(),
            'metadata' => $request->metadata(),
        ]);

        return new CreateTransferResponse(
            id: $transfer->id,
        );
    }

    /**
     * @return list<string>
     * @throws ApiErrorException|UnexpectedValueException
     */
    public function supportedTransferCountries(): array
    {
        $client = $this->client();
        $country = $client->accounts->retrieve()->country;
        if ($country === null || $country === '') {
            throw new UnexpectedValueException('Stripe platform country is missing.');
        }

        return array_values($client->countrySpecs->retrieve($country)->supported_transfer_countries);
    }

    /** @throws ApiErrorException */
    public function createConnectedAccount(CreateConnectedAccountRequest $request): CreateConnectedAccountResponse
    {
        $account = $this->client()->v2->core->accounts->create([
            'contact_email' => $request->email(),
            'identity' => ['country' => strtolower($request->country())],
            'dashboard' => 'express',
            'defaults' => [
                'responsibilities' => [
                    'fees_collector' => 'application',
                    'losses_collector' => 'application',
                ],
            ],
            'configuration' => [
                'merchant' => ['capabilities' => ['card_payments' => ['requested' => true]]],
                'recipient' => ['capabilities' => ['stripe_balance' => ['stripe_transfers' => ['requested' => true]]]],
            ],
        ]);

        return new CreateConnectedAccountResponse(
            id: $account->id,
        );
    }

    /**
     * @throws ApiErrorException
     */
    public function createAccountLink(CreateAccountLinkRequest $request): CreateAccountLinkResponse
    {
        try {
            $accountLink = $this->client()->v2->core->accountLinks->create([
                'account' => $request->accountId(),
                'use_case' => [
                    'type' => 'account_onboarding',
                    'account_onboarding' => [
                        'refresh_url' => $request->refreshUrl(),
                        'return_url' => $request->returnUrl(),
                    ],
                ],
            ]);
        } catch (ApiErrorException $exception) {
            // Existing v1 accounts can only resume onboarding through a v1 Account Link.
            if ($exception->getStripeCode() !== 'v1_account_instead_of_v2_account') {
                throw $exception;
            }

            $accountLink = $this->client()->accountLinks->create([
                'account' => $request->accountId(),
                'refresh_url' => $request->refreshUrl(),
                'return_url' => $request->returnUrl(),
                'type' => 'account_onboarding',
            ]);
        }

        return new CreateAccountLinkResponse(
            url: $accountLink->url,
        );
    }

    /**
     * @throws ApiErrorException
     */
    public function retrieveAccount(RetrieveAccountRequest $request): RetrieveAccountResponse
    {
        $account = $this->client()->accounts->retrieve($request->accountId());

        return new RetrieveAccountResponse(
            detailsSubmitted: $account->details_submitted ?? false,
            disabledReason: $account->requirements?->disabled_reason,
            chargesEnabled: $account->charges_enabled ?? false,
            payoutsEnabled: $account->payouts_enabled ?? false,
        );
    }

    /**
     * @throws ApiErrorException
     */
    public function createPaymentIntent(CreatePaymentIntentRequest $request): CreatePaymentIntentResponse
    {
        $paymentIntent = $this->client()->paymentIntents->create([
            'amount' => $request->amount(),
            'currency' => $request->currency(),
            'customer' => $request->customerId(),
            'payment_method' => $request->paymentMethodId(),
            'allowed_payment_method_types' => $request->paymentMethodTypes(),
            'capture_method' => 'manual',
            'confirm' => true,
            'off_session' => true,
            'metadata' => $request->metadata(),
        ]);

        return new CreatePaymentIntentResponse(
            id: $paymentIntent->id,
            status: $paymentIntent->status,
        );
    }

    /**
     * @throws ApiErrorException
     */
    public function capturePaymentIntent(CapturePaymentIntentRequest $request): CapturePaymentIntentResponse
    {
        $paymentIntent = $this->client()->paymentIntents->capture(
            $request->paymentIntentId(),
            [
                'amount_to_capture' => $request->amountToCapture(),
            ]
        );

        return new CapturePaymentIntentResponse(
            id: $paymentIntent->id,
            status: $paymentIntent->status,
        );
    }

    /**
     * @throws ApiErrorException
     */
    public function createRefund(CreateRefundRequest $request): CreateRefundResponse
    {
        $refund = $this->client()->refunds->create([
            'payment_intent' => $request->paymentIntentId(),
            'amount' => $request->amount(),
            'reason' => $request->reason(),
            'metadata' => $request->metadata(),
        ]);

        return new CreateRefundResponse(
            id: $refund->id,
            status: $refund->status,
        );
    }

    /**
     * @throws ApiErrorException
     */
    public function retrievePaymentMethod(RetrievePaymentMethodRequest $request): RetrievePaymentMethodResponse
    {
        $paymentMethod = $this->client()->paymentMethods->retrieve($request->paymentMethodId());

        return new RetrievePaymentMethodResponse(
            id: $paymentMethod->id,
            type: $paymentMethod->type,
            brand: $paymentMethod->card?->brand,
            last4: $paymentMethod->card?->last4,
            expMonth: $paymentMethod->card?->exp_month,
            expYear: $paymentMethod->card?->exp_year,
        );
    }

    /** @throws ApiErrorException */
    public function createPaymentCustomer(string $monetizationAccountId): string
    {
        return $this->client()->customers->create([
            'metadata' => ['monetization_account_id' => $monetizationAccountId],
        ], ['idempotency_key' => 'account-customer-' . $monetizationAccountId])->id;
    }

    /** @throws ApiErrorException */
    public function createCardSetupIntent(string $customerId, string $paymentMethodId): SetupIntent
    {
        return $this->client()->setupIntents->create([
            'customer' => $customerId,
            'payment_method' => $paymentMethodId,
            'metadata' => ['registration_payment_method' => $paymentMethodId],
            'allowed_payment_method_types' => ['card'],
            'usage' => 'off_session',
        ]);
    }

    /** @throws ApiErrorException */
    public function retrieveCardSetupIntent(string $setupIntentId): SetupIntent
    {
        return $this->client()->setupIntents->retrieve($setupIntentId);
    }

    /** @throws ApiErrorException */
    public function retrievePaymentMethodObject(string $paymentMethodId): PaymentMethod
    {
        return $this->client()->paymentMethods->retrieve($paymentMethodId);
    }

    /** @throws ApiErrorException */
    public function detachPaymentMethod(string $paymentMethodId): PaymentMethod
    {
        return $this->client()->paymentMethods->detach($paymentMethodId);
    }

    /** @throws ApiErrorException */
    public function createLoginLink(string $accountId): string
    {
        return $this->client()->accounts->createLoginLink($accountId)->url;
    }

    /**
     * @return list<BankAccount>
     * @throws ApiErrorException
     * @throws UnexpectedValueException
     */
    public function listBankAccounts(string $accountId): array
    {
        $accounts = [];
        $page = $this->client()->accounts->allExternalAccounts($accountId, ['object' => 'bank_account', 'limit' => 100]);
        foreach ($page->autoPagingIterator() as $account) {
            if ($account instanceof BankAccount) {
                $accounts[] = $account;
            }
        }

        return $accounts;
    }

    /** @throws ApiErrorException */
    public function createPrepaidTopUpIntent(int $amount, string $customerId, string $paymentMethodId, string $topUpId): PaymentIntent
    {
        return $this->client()->paymentIntents->create([
            'amount' => $amount,
            'currency' => 'usd',
            'customer' => $customerId,
            'payment_method' => $paymentMethodId,
            'allowed_payment_method_types' => ['card'],
            'capture_method' => 'automatic',
            'confirm' => true,
            'off_session' => false,
            'use_stripe_sdk' => true,
            'metadata' => ['prepaid_top_up_id' => $topUpId],
        ], ['idempotency_key' => 'prepaid-top-up-' . $topUpId]);
    }

    /** @throws ApiErrorException */
    public function retrievePrepaidTopUpIntent(string $paymentIntentId): PaymentIntent
    {
        return $this->client()->paymentIntents->retrieve($paymentIntentId);
    }

    private function client(): BaseStripeClient
    {
        if ($this->client === null) {
            $this->client = new BaseStripeClient([
                'api_key' => $this->secretKey,
                'stripe_version' => $this->apiVersion,
            ]);
        }

        return $this->client;
    }
}

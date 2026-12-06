<?php

declare(strict_types=1);

namespace Application\Http\Action\Webhook\Stripe\SyncReceivePayoutCapability;

use Application\Http\Exceptions\InternalServerErrorHttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability\SyncReceivePayoutCapabilityInput;
use Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability\SyncReceivePayoutCapabilityInterface;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class SyncReceivePayoutCapabilityAction
{
    public function __construct(
        private SyncReceivePayoutCapabilityInterface $syncReceivePayoutCapability,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $secret = config('services.stripe.webhook_secret');
            if (! is_string($secret) || $secret === '') {
                return response()->json(['status' => 'unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
            }

            try {
                $event = Webhook::constructEvent($request->getContent(), $request->header('Stripe-Signature') ?? '', $secret);
            } catch (SignatureVerificationException | UnexpectedValueException) {
                return response()->json(['status' => 'invalid_event'], Response::HTTP_BAD_REQUEST);
            }

            if ($event->type !== 'account.updated') {
                return response()->json(['status' => 'ignored']);
            }

            try {
                $input = new SyncReceivePayoutCapabilityInput(new ConnectedAccountId($event->account ?? ''));
            } catch (InvalidArgumentException) {
                return response()->json(['status' => 'invalid_account'], Response::HTTP_BAD_REQUEST);
            }

            DB::transaction(fn () => $this->syncReceivePayoutCapability->process($input));

            return response()->json(['status' => 'accepted']);
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }
    }
}

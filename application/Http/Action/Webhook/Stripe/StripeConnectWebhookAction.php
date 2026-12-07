<?php

declare(strict_types=1);

namespace Application\Http\Action\Webhook\Stripe;

use Application\Http\Exceptions\InternalServerErrorHttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Source\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount\DeletePayoutAccountInput;
use Source\Monetization\Account\Application\UseCase\Command\DeletePayoutAccount\DeletePayoutAccountInterface;
use Source\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount\SyncPayoutAccountInput;
use Source\Monetization\Account\Application\UseCase\Command\SyncPayoutAccount\SyncPayoutAccountInterface;
use Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability\SyncReceivePayoutCapabilityInput;
use Source\Monetization\Account\Application\UseCase\Command\SyncReceivePayoutCapability\SyncReceivePayoutCapabilityInterface;
use Source\Monetization\Account\Domain\ValueObject\ConnectedAccountId;
use Source\Monetization\Account\Domain\ValueObject\ExternalAccountId;
use Stripe\BankAccount;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class StripeConnectWebhookAction
{
    public function __construct(
        private SyncReceivePayoutCapabilityInterface $syncReceivePayoutCapability,
        private SyncPayoutAccountInterface $syncPayoutAccount,
        private DeletePayoutAccountInterface $deletePayoutAccount,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $secret = config('services.stripe.webhook_secret');
            if (! is_string($secret) || $secret === '') {
                throw new RuntimeException('Stripe webhook signing secret is not configured.');
            }

            try {
                $event = Webhook::constructEvent($request->getContent(), $request->header('Stripe-Signature') ?? '', $secret);
            } catch (SignatureVerificationException | UnexpectedValueException) {
                return response()->json(['status' => 'invalid_event'], Response::HTTP_BAD_REQUEST);
            }

            if (! in_array($event->type, ['account.updated', 'account.external_account.created', 'account.external_account.updated', 'account.external_account.deleted'], true)) {
                return response()->json(['status' => 'ignored']);
            }

            try {
                $connectedAccountId = new ConnectedAccountId($event->account ?? '');
            } catch (InvalidArgumentException) {
                return response()->json(['status' => 'invalid_account'], Response::HTTP_BAD_REQUEST);
            }

            switch ($event->type) {
                case 'account.updated':
                    $input = new SyncReceivePayoutCapabilityInput($connectedAccountId);
                    DB::transaction(fn () => $this->syncReceivePayoutCapability->process($input));

                    break;

                case 'account.external_account.created':
                case 'account.external_account.updated':
                    if ($event->data->object instanceof BankAccount) {
                        $input = new SyncPayoutAccountInput($connectedAccountId);
                        DB::transaction(fn () => $this->syncPayoutAccount->process($input));
                    }

                    break;

                case 'account.external_account.deleted':
                    $eventObject = $event->data->object;
                    if (! $eventObject instanceof BankAccount) {
                        break;
                    }

                    try {
                        $input = new DeletePayoutAccountInput($connectedAccountId, new ExternalAccountId($eventObject->id));
                    } catch (InvalidArgumentException) {
                        return response()->json(['status' => 'invalid_account'], Response::HTTP_BAD_REQUEST);
                    }

                    DB::transaction(fn () => $this->deletePayoutAccount->process($input));

                    break;
            }

            return response()->json(['status' => 'accepted']);
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }
    }
}

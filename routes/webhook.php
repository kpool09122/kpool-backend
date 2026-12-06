<?php

declare(strict_types=1);

use Application\Http\Action\Webhook\Stripe\SyncReceivePayoutCapability\SyncReceivePayoutCapabilityAction;
use Illuminate\Support\Facades\Route;

Route::post('/stripe/connect', SyncReceivePayoutCapabilityAction::class);

// Disabled by #605: Route::post('/stripe', StripeWebhookAction::class);

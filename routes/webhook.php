<?php

declare(strict_types=1);

use Application\Http\Action\Webhook\Stripe\StripeConnectWebhookAction;
use Illuminate\Support\Facades\Route;

Route::post('/stripe/connect', StripeConnectWebhookAction::class);

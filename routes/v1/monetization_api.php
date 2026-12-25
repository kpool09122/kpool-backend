<?php

declare(strict_types=1);

use Application\Http\Action\Monetization\Account\Command\CreateBankAccountManagementLink\CreateBankAccountManagementLinkAction;
use Application\Http\Action\Monetization\Account\Command\DeletePaymentMethod\DeletePaymentMethodAction;
use Application\Http\Action\Monetization\Account\Command\OnboardSeller\OnboardSellerAction;
use Application\Http\Action\Monetization\Account\Command\PrepareCardRegistration\PrepareCardRegistrationAction;
use Application\Http\Action\Monetization\Account\Command\RegisterPaymentMethod\RegisterPaymentMethodAction;
use Application\Http\Action\Monetization\Account\Query\GetBankAccounts\GetBankAccountsAction;
use Application\Http\Action\Monetization\Account\Query\GetPaymentMethod\GetPaymentMethodAction;
use Application\Http\Action\Monetization\Account\Query\ListPaymentMethods\ListPaymentMethodsAction;
use Application\Http\Action\Monetization\Command\ActivateMonetization\ActivateMonetizationAction;
use Application\Http\Action\Monetization\Prepaid\Command\StartPrepaidTopUp\StartPrepaidTopUpAction;
use Application\Http\Action\Monetization\Principal\Command\UpdatePrincipalGroupMembers\UpdatePrincipalGroupMembersAction;
use Application\Http\Action\Monetization\Principal\Query\GetCurrentPrincipal\GetCurrentPrincipalAction;
use Application\Http\Action\Monetization\Principal\Query\ListMembers\ListMembersAction;
use Application\Http\Action\Monetization\Principal\Query\ListPrincipalGroups\ListPrincipalGroupsAction;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'rate-limit:screen,command'])->group(function () {
    Route::post('/activation', ActivateMonetizationAction::class);
});
Route::middleware(['auth.api', 'resolve.actor', 'resolve.account', 'rate-limit:screen,query'])->group(function () {
    Route::get('/principal/me', GetCurrentPrincipalAction::class);
});

Route::middleware(['auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'resolve.monetization', 'rate-limit:screen,query'])->group(function () {
    Route::get('/principal-groups', ListPrincipalGroupsAction::class);
    Route::get('/members', ListMembersAction::class);
    Route::get('/bank-accounts', GetBankAccountsAction::class);
    Route::get('/payment-methods', ListPaymentMethodsAction::class);
    Route::get('/payment-methods/{paymentMethodIdentifier}', GetPaymentMethodAction::class);
});

Route::middleware(['auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'resolve.monetization', 'rate-limit:screen,command'])->group(function () {
    Route::post('/bank-accounts/onboarding-links', OnboardSellerAction::class);
    Route::post('/bank-accounts/management-links', CreateBankAccountManagementLinkAction::class);
    Route::patch('/principal-groups/members', UpdatePrincipalGroupMembersAction::class);
    Route::post('/payment-methods/setup-intents', PrepareCardRegistrationAction::class);
    Route::post('/payment-methods', RegisterPaymentMethodAction::class);
    Route::post('/prepaid-top-ups', StartPrepaidTopUpAction::class);
    Route::delete('/payment-methods/{paymentMethodIdentifier}', DeletePaymentMethodAction::class);
});

// Account
// Disabled by #605: Route::post('/accounts/{monetizationAccountId}/register-payment-method', RegisterPaymentMethodAction::class);

// Payment
// Disabled by #605: Route::post('/payments/authorize', AuthorizePaymentAction::class);
// Disabled by #605: Route::post('/payments/{paymentId}/capture', CapturePaymentAction::class);
// Disabled by #605: Route::post('/payments/{paymentId}/refund', RefundPaymentAction::class);

// Billing
// Disabled by #605: Route::post('/invoices', CreateInvoiceAction::class);
// Disabled by #605: Route::post('/invoices/{invoiceId}/record-payment', RecordPaymentAction::class);

// Settlement
// Disabled by #605: Route::post('/transfers/{transferId}/execute', ExecuteTransferAction::class);
// Disabled by #605: Route::post('/settlements/settle-revenue', SettleRevenueAction::class);

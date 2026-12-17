<?php

declare(strict_types=1);

use Application\Http\Action\Advertisement\Command\ActivateAdvertisement\ActivateAdvertisementAction;
use Application\Http\Action\Advertisement\Principal\Query\GetCurrentPrincipal\GetCurrentPrincipalAction;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'rate-limit:screen,command'])->group(function () {
    Route::post('/activation', ActivateAdvertisementAction::class);
});
Route::middleware(['auth.api', 'resolve.actor', 'resolve.account', 'rate-limit:screen,query'])->group(function () {
    Route::get('/principal/me', GetCurrentPrincipalAction::class);
});

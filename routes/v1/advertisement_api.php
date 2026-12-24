<?php

declare(strict_types=1);

use Application\Http\Action\Advertisement\Advertisement\Command\CreateAdvertisement\CreateAdvertisementAction;
use Application\Http\Action\Advertisement\Advertisement\Command\DeleteAdvertisement\DeleteAdvertisementAction;
use Application\Http\Action\Advertisement\Advertisement\Command\UpdateAdvertisement\UpdateAdvertisementAction;
use Application\Http\Action\Advertisement\Advertisement\Query\GetAdvertisement\GetAdvertisementAction;
use Application\Http\Action\Advertisement\Advertisement\Query\ListAdvertisements\ListAdvertisementsAction;
use Application\Http\Action\Advertisement\Image\Command\DeleteImage\DeleteImageAction;
use Application\Http\Action\Advertisement\Image\Command\UploadImage\UploadImageAction;
use Application\Http\Action\Advertisement\Image\Query\GetImage\GetImageAction;
use Application\Http\Action\Advertisement\Image\Query\ListImages\ListImagesAction;
use Application\Http\Action\Advertisement\Principal\Command\ActivateAdvertisement\ActivateAdvertisementAction;
use Application\Http\Action\Advertisement\Principal\Command\UpdatePrincipalGroupMembers\UpdatePrincipalGroupMembersAction;
use Application\Http\Action\Advertisement\Principal\Query\GetCurrentPrincipal\GetCurrentPrincipalAction;
use Application\Http\Action\Advertisement\Principal\Query\ListMembers\ListMembersAction;
use Application\Http\Action\Advertisement\Principal\Query\ListPrincipalGroups\ListPrincipalGroupsAction;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'rate-limit:screen,command'])->group(function () {
    Route::post('/activation', ActivateAdvertisementAction::class);
});
Route::middleware(['auth.api', 'resolve.actor', 'resolve.account', 'rate-limit:screen,query'])->group(function () {
    Route::get('/principal/me', GetCurrentPrincipalAction::class);
});


Route::middleware(['auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'resolve.advertisement', 'rate-limit:screen,query'])->group(function () {
    Route::get('/principal-groups', ListPrincipalGroupsAction::class);
    Route::get('/members', ListMembersAction::class);
    Route::get('/advertisements', ListAdvertisementsAction::class);
    Route::get('/advertisements/{advertisementIdentifier}', GetAdvertisementAction::class)->whereUuid('advertisementIdentifier');
    Route::get('/images', ListImagesAction::class);
    Route::get('/images/{imageIdentifier}', GetImageAction::class)->whereUuid('imageIdentifier');
});
Route::middleware(['auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'resolve.advertisement', 'rate-limit:screen,command'])->group(function () {
    Route::patch('/principal-groups/members', UpdatePrincipalGroupMembersAction::class);
    Route::post('/images', UploadImageAction::class);
    Route::post('/advertisements', CreateAdvertisementAction::class);
    Route::patch('/advertisements/{advertisementIdentifier}', UpdateAdvertisementAction::class)->whereUuid('advertisementIdentifier');
    Route::delete('/advertisements/{advertisementIdentifier}', DeleteAdvertisementAction::class)->whereUuid('advertisementIdentifier');
    Route::delete('/images/{imageIdentifier}', DeleteImageAction::class)->whereUuid('imageIdentifier');
});

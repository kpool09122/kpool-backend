<?php

declare(strict_types=1);

namespace Application\Providers\Advertisement;

use Illuminate\Support\ServiceProvider;
use Source\Advertisement\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisement;
use Source\Advertisement\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisementInterface;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInterface;
use Source\Advertisement\Principal\Infrastructure\Query\GetCurrentPrincipal;

class UseCaseServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->singleton(ActivateAdvertisementInterface::class, ActivateAdvertisement::class);
        $this->app->singleton(GetCurrentPrincipalInterface::class, GetCurrentPrincipal::class);
    }
}

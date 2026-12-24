<?php

declare(strict_types=1);

namespace Application\Providers\Advertisement;

use Illuminate\Support\ServiceProvider;
use Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement\CreateAdvertisement;
use Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement\CreateAdvertisementInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement\DeleteAdvertisement;
use Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement\DeleteAdvertisementInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisement;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisementInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement\GetAdvertisementInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInterface;
use Source\Advertisement\Advertisement\Infrastructure\Query\GetAdvertisement;
use Source\Advertisement\Advertisement\Infrastructure\Query\ListAdvertisements;
use Source\Advertisement\Image\Application\UseCase\Command\DeleteImage\DeleteImage;
use Source\Advertisement\Image\Application\UseCase\Command\DeleteImage\DeleteImageInterface;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImage;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInterface;
use Source\Advertisement\Image\Application\UseCase\Query\GetImage\GetImageInterface;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInterface;
use Source\Advertisement\Image\Infrastructure\Query\GetImage;
use Source\Advertisement\Image\Infrastructure\Query\ListImages;
use Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisement;
use Source\Advertisement\Principal\Application\UseCase\Command\ActivateAdvertisement\ActivateAdvertisementInterface;
use Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers\UpdatePrincipalGroupMembers;
use Source\Advertisement\Principal\Application\UseCase\Command\UpdatePrincipalGroupMembers\UpdatePrincipalGroupMembersInterface;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInterface;
use Source\Advertisement\Principal\Application\UseCase\Query\ListMembers\ListMembersInterface;
use Source\Advertisement\Principal\Application\UseCase\Query\ListPrincipalGroups\ListPrincipalGroupsInterface;
use Source\Advertisement\Principal\Infrastructure\Query\GetCurrentPrincipal;
use Source\Advertisement\Principal\Infrastructure\Query\ListMembers;
use Source\Advertisement\Principal\Infrastructure\Query\ListPrincipalGroups;

class UseCaseServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->singleton(UpdateAdvertisementInterface::class, UpdateAdvertisement::class);
        $this->app->singleton(DeleteAdvertisementInterface::class, DeleteAdvertisement::class);
        $this->app->singleton(GetAdvertisementInterface::class, GetAdvertisement::class);
        $this->app->singleton(ListAdvertisementsInterface::class, ListAdvertisements::class);
        $this->app->singleton(CreateAdvertisementInterface::class, CreateAdvertisement::class);
        $this->app->singleton(DeleteImageInterface::class, DeleteImage::class);
        $this->app->singleton(UploadImageInterface::class, UploadImage::class);
        $this->app->singleton(ListImagesInterface::class, ListImages::class);
        $this->app->singleton(GetImageInterface::class, GetImage::class);
        $this->app->singleton(ActivateAdvertisementInterface::class, ActivateAdvertisement::class);
        $this->app->singleton(UpdatePrincipalGroupMembersInterface::class, UpdatePrincipalGroupMembers::class);
        $this->app->singleton(ListMembersInterface::class, ListMembers::class);
        $this->app->singleton(ListPrincipalGroupsInterface::class, ListPrincipalGroups::class);
        $this->app->singleton(GetCurrentPrincipalInterface::class, GetCurrentPrincipal::class);
    }
}

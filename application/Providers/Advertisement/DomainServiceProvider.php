<?php

declare(strict_types=1);

namespace Application\Providers\Advertisement;

use Illuminate\Support\ServiceProvider;
use Source\Advertisement\Advertisement\Application\Service\WikiExistenceServiceInterface;
use Source\Advertisement\Advertisement\Domain\Factory\AdvertisementFactoryInterface;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Infrastructure\Factory\AdvertisementFactory;
use Source\Advertisement\Advertisement\Infrastructure\Repository\AdvertisementRepository;
use Source\Advertisement\Advertisement\Infrastructure\Service\WikiExistenceService;
use Source\Advertisement\AdvertisementRequest\Domain\Factory\AdvertisementRequestFactoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\Repository\AdvertisementRequestRepositoryInterface;
use Source\Advertisement\AdvertisementRequest\Infrastructure\Factory\AdvertisementRequestFactory;
use Source\Advertisement\AdvertisementRequest\Infrastructure\Repository\AdvertisementRequestRepository;
use Source\Advertisement\Image\Application\Service\ImageStorageServiceInterface;
use Source\Advertisement\Image\Domain\Factory\ImageFactoryInterface;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Image\Infrastructure\Factory\ImageFactory;
use Source\Advertisement\Image\Infrastructure\Repository\ImageRepository;
use Source\Advertisement\Image\Infrastructure\Service\ImageStorageService;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Factory\PolicyFactoryInterface;
use Source\Advertisement\Principal\Domain\Factory\PrincipalFactoryInterface;
use Source\Advertisement\Principal\Domain\Factory\PrincipalGroupFactoryInterface;
use Source\Advertisement\Principal\Domain\Factory\RoleFactoryInterface;
use Source\Advertisement\Principal\Domain\Repository\PolicyRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalGroupRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Repository\RoleRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Infrastructure\Factory\PolicyFactory;
use Source\Advertisement\Principal\Infrastructure\Factory\PrincipalFactory;
use Source\Advertisement\Principal\Infrastructure\Factory\PrincipalGroupFactory;
use Source\Advertisement\Principal\Infrastructure\Factory\RoleFactory;
use Source\Advertisement\Principal\Infrastructure\Repository\PolicyRepository;
use Source\Advertisement\Principal\Infrastructure\Repository\PrincipalGroupRepository;
use Source\Advertisement\Principal\Infrastructure\Repository\PrincipalRepository;
use Source\Advertisement\Principal\Infrastructure\Repository\RoleRepository;
use Source\Advertisement\Principal\Infrastructure\Service\AccountMembershipService;
use Source\Advertisement\Principal\Infrastructure\Service\PolicyEvaluator;

class DomainServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->singleton(WikiExistenceServiceInterface::class, WikiExistenceService::class);
        $this->app->singleton(ImageStorageServiceInterface::class, ImageStorageService::class);
        $this->app->singleton(AdvertisementRequestRepositoryInterface::class, AdvertisementRequestRepository::class);
        $this->app->singleton(AdvertisementRepositoryInterface::class, AdvertisementRepository::class);
        $this->app->singleton(AdvertisementRequestFactoryInterface::class, AdvertisementRequestFactory::class);
        $this->app->singleton(ImageRepositoryInterface::class, ImageRepository::class);
        $this->app->singleton(ImageFactoryInterface::class, ImageFactory::class);
        $this->app->singleton(AdvertisementFactoryInterface::class, AdvertisementFactory::class);
        $this->app->singleton(AccountMembershipServiceInterface::class, AccountMembershipService::class);
        $this->app->singleton(PrincipalFactoryInterface::class, PrincipalFactory::class);
        $this->app->singleton(PrincipalGroupFactoryInterface::class, PrincipalGroupFactory::class);
        $this->app->singleton(RoleFactoryInterface::class, RoleFactory::class);
        $this->app->singleton(PolicyFactoryInterface::class, PolicyFactory::class);
        $this->app->singleton(PrincipalRepositoryInterface::class, PrincipalRepository::class);
        $this->app->singleton(PrincipalGroupRepositoryInterface::class, PrincipalGroupRepository::class);
        $this->app->singleton(RoleRepositoryInterface::class, RoleRepository::class);
        $this->app->singleton(PolicyRepositoryInterface::class, PolicyRepository::class);
        $this->app->singleton(PolicyEvaluatorInterface::class, PolicyEvaluator::class);
    }
}

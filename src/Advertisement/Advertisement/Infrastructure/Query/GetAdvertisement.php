<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Infrastructure\Query;

use Application\Models\Advertisement\Advertisement as AdvertisementModel;
use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Application\UseCase\Query\AdvertisementDetailReadModel;
use Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement\GetAdvertisementInputPort;
use Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement\GetAdvertisementInterface;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

readonly class GetAdvertisement implements GetAdvertisementInterface
{
    public function __construct(
        private PrincipalRepositoryInterface $principalRepository,
        private PolicyEvaluatorInterface $policyEvaluator,
        private AccountMembershipServiceInterface $accountMembershipService,
    ) {
    }

    /**
     * @throws UnauthorizedException
     * @throws AdvertisementNotFoundException
     */
    public function process(GetAdvertisementInputPort $input): AdvertisementDetailReadModel
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if (
            $principal === null
            || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier())
            || ! $this->policyEvaluator->evaluate($principal, Action::ADVERTISEMENT_READ, new Resource(ResourceType::ADVERTISEMENT, $input->accountIdentifier()))
        ) {
            throw new UnauthorizedException();
        }

        $advertisement = AdvertisementModel::query()
            ->withTargetWiki()
            ->where('account_id', (string) $input->accountIdentifier())
            ->find((string) $input->advertisementIdentifier());
        if ($advertisement === null) {
            throw new AdvertisementNotFoundException();
        }

        return new AdvertisementDetailReadModel(
            advertisementIdentifier: $advertisement->id,
            wikiIdentifier: $advertisement->wiki_id,
            wikiName: $advertisement->wiki?->displayName(),
            imageIdentifier: $advertisement->image_id,
            imageUrl: '/api/v1/advertisement/images/' . $advertisement->image_id,
            mobileImageIdentifier: $advertisement->mobile_image_id ?? $advertisement->image_id,
            mobileImageUrl: '/api/v1/advertisement/images/' . ($advertisement->mobile_image_id ?? $advertisement->image_id),
            destinationUrl: $advertisement->destination_url,
            cpc: $advertisement->cpc,
            budget: $advertisement->budget,
            startsAt: $advertisement->starts_at->format(DATE_ATOM),
            endsAt: $advertisement->ends_at->format(DATE_ATOM),
            autoRenew: $advertisement->auto_renew,
            status: $advertisement->status,
        );
    }
}

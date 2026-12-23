<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Infrastructure\Query;

use Application\Models\Advertisement\Advertisement as AdvertisementModel;
use InvalidArgumentException;
use Source\Advertisement\Advertisement\Application\UseCase\Query\AdvertisementReadModel;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInputPort;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsOutputPort;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

readonly class ListAdvertisements implements ListAdvertisementsInterface
{
    public function __construct(
        private PrincipalRepositoryInterface $principalRepository,
        private PolicyEvaluatorInterface $policyEvaluator,
        private AccountMembershipServiceInterface $accountMembershipService,
    ) {
    }

    /**
     * @throws UnauthorizedException
     * @throws InvalidArgumentException
     */
    public function process(ListAdvertisementsInputPort $input, ListAdvertisementsOutputPort $output): void
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if (
            $principal === null
            || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier())
            || ! $this->policyEvaluator->evaluate($principal, Action::ADVERTISEMENT_READ, new Resource(ResourceType::ADVERTISEMENT, $input->accountIdentifier()))
        ) {
            throw new UnauthorizedException();
        }

        if ($input->perPage() < 1 || $input->perPage() > 100) {
            throw new InvalidArgumentException('Invalid advertisement page size.');
        }

        $page = AdvertisementModel::query()
            ->withTargetWiki()
            ->where('account_id', (string) $input->accountIdentifier())
            ->orderByDesc('id')
            ->cursorPaginate(
                perPage: $input->perPage(),
                columns: ['id', 'wiki_id', 'image_id', 'mobile_image_id', 'cpc', 'budget', 'starts_at', 'ends_at', 'status'],
                cursor: $input->cursor(),
            );

        $output->output(
            advertisements: array_map(
                static fn (AdvertisementModel $advertisement): AdvertisementReadModel => new AdvertisementReadModel(
                    advertisementIdentifier: $advertisement->id,
                    wikiIdentifier: $advertisement->wiki_id,
                    wikiName: $advertisement->wiki?->displayName(),
                    imageIdentifier: $advertisement->image_id,
                    imageUrl: '/api/v1/advertisement/images/' . $advertisement->image_id,
                    mobileImageIdentifier: $advertisement->mobile_image_id ?? $advertisement->image_id,
                    mobileImageUrl: '/api/v1/advertisement/images/' . ($advertisement->mobile_image_id ?? $advertisement->image_id),
                    cpc: $advertisement->cpc,
                    budget: $advertisement->budget,
                    startsAt: $advertisement->starts_at->format(DATE_ATOM),
                    endsAt: $advertisement->ends_at->format(DATE_ATOM),
                    status: $advertisement->status,
                ),
                array_values($page->items()),
            ),
            nextCursor: $page->nextCursor()?->encode(),
        );
    }
}

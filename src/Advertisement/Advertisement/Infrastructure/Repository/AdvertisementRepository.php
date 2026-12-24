<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Infrastructure\Repository;

use Application\Models\Advertisement\Advertisement as AdvertisementModel;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\ContractPeriod;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Advertisement\Domain\ValueObject\DestinationUrl;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

class AdvertisementRepository implements AdvertisementRepositoryInterface
{
    public function findById(AdvertisementIdentifier $identifier): ?Advertisement
    {
        $model = AdvertisementModel::query()->find((string) $identifier);

        return $model === null ? null : new Advertisement(
            new AdvertisementIdentifier($model->id),
            new AccountIdentifier($model->account_id),
            new WikiIdentifier($model->wiki_id),
            new Creative(
                new ImageIdentifier($model->image_id),
                new DestinationUrl($model->destination_url),
                new ImageIdentifier($model->mobile_image_id),
            ),
            new AdvertisementTerms(new Money($model->cpc, Currency::USD), new ContractPeriod($model->starts_at->toDateTimeImmutable(), $model->ends_at->toDateTimeImmutable()), new Money($model->budget, Currency::USD), $model->auto_renew),
            AdvertisementStatus::from($model->status),
        );
    }

    public function save(Advertisement $advertisement): void
    {
        AdvertisementModel::query()->updateOrCreate(['id' => (string) $advertisement->advertisementIdentifier()], [
            'account_id' => (string) $advertisement->accountIdentifier(),
            'wiki_id' => (string) $advertisement->wikiIdentifier(),
            'image_id' => (string) $advertisement->creative()->imageIdentifier(),
            'mobile_image_id' => (string) $advertisement->creative()->mobileImageIdentifier(),
            'destination_url' => (string) $advertisement->creative()->destinationUrl(),
            'cpc' => $advertisement->terms()->cpc()->amount(),
            'budget' => $advertisement->terms()->budget()->amount(),
            'starts_at' => $advertisement->terms()->period()->startsAt(),
            'ends_at' => $advertisement->terms()->period()->endsAt(),
            'auto_renew' => $advertisement->terms()->autoRenew(),
            'status' => $advertisement->status()->value,
        ]);
    }

    public function delete(Advertisement $advertisement): void
    {
        AdvertisementModel::query()->whereKey((string) $advertisement->advertisementIdentifier())->delete();
    }
}

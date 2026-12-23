<?php

declare(strict_types=1);

namespace Source\Advertisement\AdvertisementRequest\Infrastructure\Repository;

use Application\Models\Advertisement\AdvertisementRequest as AdvertisementRequestModel;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\ContractPeriod;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Advertisement\Domain\ValueObject\DestinationUrl;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\AdvertisementRequest\Domain\Repository\AdvertisementRequestRepositoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\RejectionReason;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

class AdvertisementRequestRepository implements AdvertisementRequestRepositoryInterface
{
    public function findById(AdvertisementRequestIdentifier $identifier): ?AdvertisementRequest
    {
        $model = AdvertisementRequestModel::query()->find((string) $identifier);

        return $model === null ? null : $this->toEntity($model);
    }

    public function save(AdvertisementRequest $advertisementRequest): void
    {
        AdvertisementRequestModel::query()->updateOrCreate(['id' => (string) $advertisementRequest->requestIdentifier()], [
            'account_id' => (string) $advertisementRequest->accountIdentifier(),
            'applicant_id' => (string) $advertisementRequest->applicantIdentifier(),
            'wiki_id' => (string) $advertisementRequest->wikiIdentifier(),
            'advertisement_id' => $advertisementRequest->advertisementIdentifier() === null ? null : (string) $advertisementRequest->advertisementIdentifier(),
            'image_id' => (string) $advertisementRequest->creative()->imageIdentifier(),
            'mobile_image_id' => (string) $advertisementRequest->creative()->mobileImageIdentifier(),
            'destination_url' => (string) $advertisementRequest->creative()->destinationUrl(),
            'cpc' => $advertisementRequest->terms()->cpc()->amount(),
            'budget' => $advertisementRequest->terms()->budget()->amount(),
            'starts_at' => $advertisementRequest->terms()->period()->startsAt(),
            'ends_at' => $advertisementRequest->terms()->period()->endsAt(),
            'auto_renew' => $advertisementRequest->terms()->autoRenew(),
            'requested_at' => $advertisementRequest->requestedAt(),
            'status' => $advertisementRequest->status()->value,
            'reviewed_by' => $advertisementRequest->reviewedBy() === null ? null : (string) $advertisementRequest->reviewedBy(),
            'reviewed_at' => $advertisementRequest->reviewedAt(),
            'rejection_reason' => $advertisementRequest->rejectionReason() === null ? null : (string) $advertisementRequest->rejectionReason(),
        ]);
    }

    /** @return AdvertisementRequest[] */
    public function findByAdvertisement(AdvertisementIdentifier $advertisementIdentifier): array
    {
        return AdvertisementRequestModel::query()->where('advertisement_id', (string) $advertisementIdentifier)
            ->orderBy('requested_at')->orderBy('id')->get()
            ->map(fn (AdvertisementRequestModel $model): AdvertisementRequest => $this->toEntity($model))->all();
    }

    private function toEntity(AdvertisementRequestModel $model): AdvertisementRequest
    {
        return new AdvertisementRequest(
            new AdvertisementRequestIdentifier($model->id),
            new AccountIdentifier($model->account_id),
            new PrincipalIdentifier($model->applicant_id),
            new WikiIdentifier($model->wiki_id),
            new Creative(
                new ImageIdentifier($model->image_id),
                new DestinationUrl($model->destination_url),
                $model->mobile_image_id === null ? null : new ImageIdentifier($model->mobile_image_id),
            ),
            new AdvertisementTerms(new Money($model->cpc, Currency::USD), new ContractPeriod($model->starts_at->toDateTimeImmutable(), $model->ends_at->toDateTimeImmutable()), new Money($model->budget, Currency::USD), $model->auto_renew),
            $model->requested_at->toDateTimeImmutable(),
            $model->advertisement_id === null ? null : new AdvertisementIdentifier($model->advertisement_id),
            AdvertisementRequestStatus::from($model->status),
            $model->reviewed_by === null ? null : new PrincipalIdentifier($model->reviewed_by),
            $model->reviewed_at?->toDateTimeImmutable(),
            $model->rejection_reason === null ? null : new RejectionReason($model->rejection_reason),
        );
    }
}

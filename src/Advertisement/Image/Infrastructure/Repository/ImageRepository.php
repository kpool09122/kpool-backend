<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Infrastructure\Repository;

use Application\Models\Advertisement\Advertisement as AdvertisementModel;
use Application\Models\Advertisement\AdvertisementRequest as AdvertisementRequestModel;
use Application\Models\Advertisement\Image as ImageModel;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;

class ImageRepository implements ImageRepositoryInterface
{
    public function findById(ImageIdentifier $identifier): ?Image
    {
        $model = ImageModel::query()->find((string) $identifier);

        return $model === null ? null : $this->toEntity($model);
    }

    public function findByIds(array $imageIdentifiers): array
    {
        if ($imageIdentifiers === []) {
            return [];
        }

        $models = ImageModel::query()
            ->whereIn('id', array_map(static fn (ImageIdentifier $identifier): string => (string) $identifier, $imageIdentifiers))
            ->get();
        $imagesById = [];
        foreach ($models as $model) {
            $imagesById[$model->id] = $this->toEntity($model);
        }

        return $imagesById;
    }

    public function save(Image $image): void
    {
        ImageModel::query()->updateOrCreate(['id' => (string) $image->imageIdentifier()], [
            'account_id' => (string) $image->accountIdentifier(),
            'image_path' => (string) $image->imagePath(),
            'uploader_id' => (string) $image->uploaderIdentifier(),
            'uploaded_at' => $image->uploadedAt(),
        ]);
    }

    /** @return Image[] */
    public function findByAccount(AccountIdentifier $accountIdentifier): array
    {
        return ImageModel::query()->where('account_id', (string) $accountIdentifier)
            ->orderByDesc('uploaded_at')->orderByDesc('id')->get()
            ->map(fn (ImageModel $model): Image => $this->toEntity($model))->all();
    }

    public function isReferenced(Image $image): bool
    {
        $accountIdentifier = (string) $image->accountIdentifier();
        $imageIdentifier = (string) $image->imageIdentifier();

        return AdvertisementModel::query()
            ->where('account_id', $accountIdentifier)
            ->whereAny(['image_id', 'mobile_image_id'], '=', $imageIdentifier)
            ->exists()
            || AdvertisementRequestModel::query()
                ->where('account_id', $accountIdentifier)
                ->whereAny(['image_id', 'mobile_image_id'], '=', $imageIdentifier)
                ->exists();
    }

    public function delete(Image $image): void
    {
        ImageModel::query()->where('id', (string) $image->imageIdentifier())
            ->where('account_id', (string) $image->accountIdentifier())->delete();
    }

    private function toEntity(ImageModel $model): Image
    {
        return new Image(new ImageIdentifier($model->id), new AccountIdentifier($model->account_id), new ImagePath($model->image_path), new PrincipalIdentifier($model->uploader_id), $model->uploaded_at->toDateTimeImmutable());
    }
}

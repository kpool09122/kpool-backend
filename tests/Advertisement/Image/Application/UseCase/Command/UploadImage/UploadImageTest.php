<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Command\UploadImage;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Source\Advertisement\Image\Application\Service\ImageStorageServiceInterface;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInput;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInterface;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageOutput;
use Source\Advertisement\Image\Application\UseCase\Query\GetImagePreview\GetImagePreviewInput;
use Source\Advertisement\Image\Application\UseCase\Query\GetImagePreview\GetImagePreviewInterface;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInput;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInterface;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class UploadImageTest extends TestCase
{
    public function testStoresOwnedImageAndPrivatePreviewReference(): void
    {
        Storage::fake('advertisement-images');
        $data = AdvertisementImageTestData::create();
        $output = new UploadImageOutput();
        DB::transaction(fn () => $this->app()->make(UploadImageInterface::class)->process(new UploadImageInput($data->account, $data->principal, AdvertisementImageTestData::encodedImage()), $output));
        $image = $output->image();
        self::assertNotNull($image);
        self::assertSame((string) $data->account, DB::table('advertisement_images')->value('account_id'));
        self::assertSame((string) $data->principal, DB::table('advertisement_images')->value('uploader_id'));
        Storage::disk('advertisement-images')->assertExists((string) $image->imagePath());
        self::assertSame('/api/v1/advertisement/images/' . $image->imageIdentifier() . '/preview', $output->toArray()['previewUrl']);
    }

    public function testLateDatabaseFailureRemovesStoredFileAndRollsBackRow(): void
    {
        Storage::fake('advertisement-images');
        $data = AdvertisementImageTestData::create();
        $real = $this->app()->make(ImageRepositoryInterface::class);
        $repository = Mockery::mock(ImageRepositoryInterface::class);
        $failure = new RuntimeException('Injected persistence failure');
        $repository->shouldReceive('save')->once()->andReturnUsing(function (Image $image) use ($real, $failure): void {
            $real->save($image);
            self::assertSame(1, DB::table('advertisement_images')->count());
            self::assertCount(1, Storage::disk('advertisement-images')->allFiles());

            throw $failure;
        });
        $this->app()->instance(ImageRepositoryInterface::class, $repository);

        try {
            DB::transaction(fn () => $this->app()->make(UploadImageInterface::class)->process(new UploadImageInput($data->account, $data->principal, AdvertisementImageTestData::encodedImage()), new UploadImageOutput()));
            self::fail('Persistence failure must propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
            self::assertSame(0, DB::table('advertisement_images')->count());
            self::assertSame([], Storage::disk('advertisement-images')->allFiles());
        }
    }

    public function testAllOperationsRejectMissingForeignAndInactiveExecutionSubjects(): void
    {
        Storage::fake('advertisement-images');
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $image = new ImageIdentifier(StrTestHelper::generateUuid());
        $upload = $this->app()->make(UploadImageInterface::class);
        $list = $this->app()->make(ListImagesInterface::class);
        $preview = $this->app()->make(GetImagePreviewInterface::class);
        $cases = [
            ['advertisement_principals', 'id', (string) $data->principal, 'status', 'suspended'],
            ['advertisement_principals', 'id', (string) $data->principal, 'status', 'forced_stop'],
            ['account_principals', 'account_id', (string) $data->account, 'status', 'suspended'],
            ['account_principals', 'account_id', (string) $data->account, 'status', 'forced_stop'],
            ['accounts', 'id', (string) $data->account, 'status', 'suspended'],
            ['accounts', 'id', (string) $data->account, 'status', 'forced_stop'],
            ['accounts', 'id', (string) $data->account, 'type', 'individual'],
        ];
        foreach ($cases as [$table, $key, $id, $field, $value]) {
            DB::table($table)->where($key, $id)->update([$field => $value]);
            foreach ([
                fn () => $upload->process(new UploadImageInput($data->account, $data->principal, 'invalid'), new UploadImageOutput()),
                fn () => $list->process(new ListImagesInput($data->account, $data->principal)),
                fn () => $preview->process(new GetImagePreviewInput($data->account, $data->principal, $image)),
            ] as $call) {
                try {
                    $call();
                    self::fail('Inactive subject must be rejected before input or image lookup.');
                } catch (UnauthorizedException) {
                    $this->addToAssertionCount(1);
                }
            }
            DB::table($table)->where($key, $id)->update([$field => $field === 'type' ? 'corporation' : 'active']);
        }
        foreach ([new PrincipalIdentifier(StrTestHelper::generateUuid()), $other->principal] as $principal) {
            foreach ([
                fn () => $upload->process(new UploadImageInput($data->account, $principal, 'invalid'), new UploadImageOutput()),
                fn () => $list->process(new ListImagesInput($data->account, $principal)),
                fn () => $preview->process(new GetImagePreviewInput($data->account, $principal, $image)),
            ] as $call) {
                try {
                    $call();
                    self::fail('Unenrolled or foreign subject must fail.');
                } catch (UnauthorizedException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        self::assertSame(0, DB::table('advertisement_images')->count());
        self::assertSame([], Storage::disk('advertisement-images')->allFiles());
    }

    public function testStorageFailureDoesNotCreateRow(): void
    {
        $data = AdvertisementImageTestData::create();
        $storage = Mockery::mock(ImageStorageServiceInterface::class);
        $storage->shouldReceive('upload')->once()->andThrow(UnableToWriteFile::atLocation('test'));
        $this->app()->instance(ImageStorageServiceInterface::class, $storage);

        try {
            $this->app()->make(UploadImageInterface::class)->process(new UploadImageInput($data->account, $data->principal, 'bytes'), new UploadImageOutput());
            self::fail('Storage failure must propagate.');
        } catch (UnableToWriteFile) {
            self::assertSame(0, DB::table('advertisement_images')->count());
        }
    }

    public function testOwnerAndGeneralAloneCannotUpload(): void
    {
        Storage::fake('advertisement-images');
        foreach ([Role::OWNER, Role::GENERAL] as $role) {
            $data = AdvertisementImageTestData::create($role);

            try {
                $this->app()->make(UploadImageInterface::class)->process(new UploadImageInput($data->account, $data->principal, AdvertisementImageTestData::encodedImage()), new UploadImageOutput());
                self::fail('Image grants must be explicit.');
            } catch (UnauthorizedException) {
                self::assertSame(0, DB::table('advertisement_images')->count());
                self::assertSame([], Storage::disk('advertisement-images')->allFiles());
            }
        }
    }
}

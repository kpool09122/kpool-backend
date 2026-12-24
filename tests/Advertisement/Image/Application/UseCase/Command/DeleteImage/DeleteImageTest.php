<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Application\UseCase\Command\DeleteImage;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\AdvertisementRequest\Domain\Factory\AdvertisementRequestFactoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\Repository\AdvertisementRequestRepositoryInterface;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Application\Service\ImageStorageServiceInterface;
use Source\Advertisement\Image\Application\UseCase\Command\DeleteImage\DeleteImageInput;
use Source\Advertisement\Image\Application\UseCase\Command\DeleteImage\DeleteImageInterface;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInput;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInterface;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageOutput;
use Source\Advertisement\Image\Application\UseCase\Query\GetImage\GetImageInput;
use Source\Advertisement\Image\Application\UseCase\Query\GetImage\GetImageInterface;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInput;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInterface;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\Exception\ImageInUseException;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInput;
use Source\Advertisement\Principal\Application\UseCase\Query\GetCurrentPrincipal\GetCurrentPrincipalInterface;
use Source\Advertisement\Principal\Domain\Entity\Role;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\Support\TypedValue;
use Source\Shared\Domain\ValueObject\IdentityIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Helper\AdvertisementImageTestData;
use Tests\Helper\AdvertisementPersistenceTestData as Fixture;
use Tests\Helper\CreateWiki;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class DeleteImageTest extends TestCase
{
    public function testPrincipalSnapshotExposesDeleteGrantOnlyForAdministrator(): void
    {
        foreach ([Role::ADMINISTRATOR, Role::OWNER, Role::GENERAL] as $role) {
            $data = AdvertisementImageTestData::create($role);
            $identity = new IdentityIdentifier(TypedValue::string(DB::table('advertisement_principals')->where('id', (string) $data->principal)->soleValue('identity_id')));
            $snapshot = $this->app()->make(GetCurrentPrincipalInterface::class)->process(new GetCurrentPrincipalInput($identity, $data->account))->toArray();
            $actions = [];
            foreach ($snapshot['policies'] as $policy) {
                foreach ($policy['statements'] as $statement) {
                    array_push($actions, ...$statement['actions']);
                }
            }
            self::assertSame($role === Role::ADMINISTRATOR, in_array('image_delete', $actions, true));
            if ($role === Role::OWNER) {
                self::assertContains('principal_group_manage', $actions);
            }
        }
    }

    public function testMissingAndForeignImageAreNotFound(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $image = new Image(new ImageIdentifier(StrTestHelper::generateUuid()), $other->account, new ImagePath('images/foreign.webp'), $other->principal, new DateTimeImmutable('2026-12-21T00:00:00+00:00'));
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        foreach ([$image->imageIdentifier(), new ImageIdentifier(StrTestHelper::generateUuid())] as $identifier) {
            try {
                $this->app()->make(DeleteImageInterface::class)->process(new DeleteImageInput($data->account, $data->principal, $identifier));
                self::fail('Foreign and absent images must be hidden.');
            } catch (ImageNotFoundException) {
                self::assertNotNull($this->app()->make(ImageRepositoryInterface::class)->findById($image->imageIdentifier()));
            }
        }
    }

    public function testFreshAuthorizationRejectsInactiveMissingForeignAndUnprivilegedSubjects(): void
    {
        $data = AdvertisementImageTestData::create();
        $other = AdvertisementImageTestData::create();
        $useCase = $this->app()->make(DeleteImageInterface::class);
        $image = new ImageIdentifier(StrTestHelper::generateUuid());
        $rejected = 0;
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

            try {
                $useCase->process(new DeleteImageInput($data->account, $data->principal, $image));
                self::fail('Inactive subject must be rejected before image lookup.');
            } catch (UnauthorizedException) {
                ++$rejected;
            }
            DB::table($table)->where($key, $id)->update([$field => $field === 'type' ? 'corporation' : 'active']);
        }
        $unprivilegedPrincipals = [
            new PrincipalIdentifier(StrTestHelper::generateUuid()),
            $other->principal,
            AdvertisementImageTestData::create(Role::OWNER, $data->account)->principal,
            AdvertisementImageTestData::create(Role::GENERAL, $data->account)->principal,
        ];
        foreach ($unprivilegedPrincipals as $principal) {
            try {
                $useCase->process(new DeleteImageInput($data->account, $principal, $image));
                self::fail('Explicit image_delete permission is required.');
            } catch (UnauthorizedException) {
                ++$rejected;
            }
        }
        self::assertSame(count($cases) + count($unprivilegedPrincipals), $rejected);
        DB::table('advertisement_policies')->where('name', 'IMAGE_DELETE')->update(['statements' => json_encode([['effect' => 'deny', 'actions' => ['image_delete'], 'resource_types' => ['image'], 'condition' => null]], JSON_THROW_ON_ERROR)]);
        $this->expectException(UnauthorizedException::class);
        $useCase->process(new DeleteImageInput($data->account, $data->principal, $image));
    }

    #[TestWith([false, false], 'advertisement desktop')]
    #[TestWith([false, true], 'advertisement mobile')]
    #[TestWith([true, false], 'advertisement request desktop')]
    #[TestWith([true, true], 'advertisement request mobile')]
    public function testRejectsDeletionOfReferencedImage(bool $isRequest, bool $isMobile): void
    {
        $data = AdvertisementImageTestData::create();
        $wiki = new WikiIdentifier(StrTestHelper::generateUuid());
        CreateWiki::create((string) $wiki, 'talent', ['slug' => 'delete-image-' . $wiki]);
        $fixture = new Fixture($data->account, $data->principal, $wiki);
        $image = $fixture->image();
        $other = $fixture->image();
        $imageRepository = $this->app()->make(ImageRepositoryInterface::class);
        $imageRepository->save($image);
        $imageRepository->save($other);

        $creative = $isMobile ? Fixture::creative($other, $image) : Fixture::creative($image, $other);
        if ($isRequest) {
            $request = $this->app()->make(AdvertisementRequestFactoryInterface::class)
                ->create($data->account, $data->principal, $wiki, $creative, Fixture::terms(), Fixture::at());
            $this->app()->make(AdvertisementRequestRepositoryInterface::class)->save($request);
        } else {
            $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $data->account, $wiki, $creative, Fixture::terms(), AdvertisementStatus::UNPUBLISHED);
            $this->app()->make(AdvertisementRepositoryInterface::class)->save($advertisement);
        }

        $imageStorageService = $this->createMock(ImageStorageServiceInterface::class);
        $imageStorageService->expects(self::never())->method('delete');
        $this->app()->instance(ImageStorageServiceInterface::class, $imageStorageService);
        $input = new DeleteImageInput($data->account, $data->principal, $image->imageIdentifier());

        try {
            DB::transaction(fn () => $this->app()->make(DeleteImageInterface::class)->process($input));
            self::fail('Referenced images must not be deleted.');
        } catch (ImageInUseException) {
            self::assertEquals($image, $imageRepository->findById($image->imageIdentifier()));
        }
    }

    public function testLateFailureRollsBackImageDeletion(): void
    {
        $disk = Storage::fake('advertisement-images');
        $data = AdvertisementImageTestData::create();
        $image = new Image(new ImageIdentifier(StrTestHelper::generateUuid()), $data->account, new ImagePath('images/rollback.webp'), $data->principal, new DateTimeImmutable('2026-12-21T00:00:00+00:00'));
        $repository = $this->app()->make(ImageRepositoryInterface::class);
        $repository->save($image);
        $disk->put((string) $image->imagePath(), 'webp');
        $failure = new RuntimeException('late failure');

        try {
            DB::transaction(function () use ($data, $disk, $image, $failure): void {
                $this->app()->make(DeleteImageInterface::class)->process(new DeleteImageInput($data->account, $data->principal, $image->imageIdentifier()));
                $this->assertDatabaseMissing('advertisement_images', ['id' => (string) $image->imageIdentifier()]);
                $disk->assertExists((string) $image->imagePath());

                throw $failure;
            });
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
        self::assertEquals($image, $repository->findById($image->imageIdentifier()));
        $disk->assertExists((string) $image->imagePath());
    }

    public function testAdministratorDeletesSameAccountImageAndRequestsFileDeletionAfterCommit(): void
    {
        Storage::fake('advertisement-images');
        $data = AdvertisementImageTestData::create();
        $upload = new UploadImageOutput();
        $this->app()->make(UploadImageInterface::class)->process(new UploadImageInput($data->account, $data->principal, AdvertisementImageTestData::encodedImage()), $upload);
        $image = $upload->image();
        self::assertNotNull($image);
        $imageStorageService = $this->createMock(ImageStorageServiceInterface::class);
        $imageStorageService->expects(self::once())->method('delete')->with($image->imagePath());
        $this->app()->instance(ImageStorageServiceInterface::class, $imageStorageService);

        $this->app()->make(DeleteImageInterface::class)->process(new DeleteImageInput($data->account, $data->principal, $image->imageIdentifier()));
        $this->assertDatabaseMissing('advertisement_images', ['id' => (string) $image->imageIdentifier()]);
        self::assertSame([], $this->app()->make(ListImagesInterface::class)->process(new ListImagesInput($data->account, $data->principal))->toArray()['images']);
        $this->expectException(ImageNotFoundException::class);
        $this->app()->make(GetImageInterface::class)->process(new GetImageInput($data->account, $data->principal, $image->imageIdentifier()));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Advertisement\Image\Infrastructure\Repository;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Image\Domain\Entity\Image;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Shared\Domain\ValueObject\ImagePath;
use Tests\Helper\AdvertisementPersistenceTestData as Fixture;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class ImageRepositoryTest extends TestCase
{
    public function testDeleteUnreferencedImage(): void
    {
        $fixture = Fixture::create();
        $image = $fixture->image();
        $repository = $this->app()->make(ImageRepositoryInterface::class);
        $repository->save($image);
        $repository->delete($image);
        self::assertNull($repository->findById($image->imageIdentifier()));
        self::assertSame([], $repository->findByAccount($fixture->account));
    }

    public function testSaveRoundTripAndUpdate(): void
    {
        $fixture = Fixture::create();
        $image = $fixture->image();
        $repository = $this->app()->make(ImageRepositoryInterface::class);
        $repository->save($image);
        self::assertEquals($image, $repository->findById($image->imageIdentifier()));
        $updated = new Image($image->imageIdentifier(), $fixture->account, new ImagePath('/advertisements/updated.webp'), $fixture->principal, Fixture::at()->modify('+1 hour'));
        $repository->save($updated);
        self::assertEquals($updated, $repository->findById($image->imageIdentifier()));
        $this->assertDatabaseCount('advertisement_images', 1);
    }

    public function testMissingAndAccountIsolationWithStableOrder(): void
    {
        $fixture = Fixture::create();
        $other = Fixture::create();
        $repository = $this->app()->make(ImageRepositoryInterface::class);
        self::assertNull($repository->findById(new ImageIdentifier(StrTestHelper::generateUuid())));
        self::assertSame([], $repository->findByAccount($fixture->account));
        $low = $fixture->image('00000000-0000-7000-8000-000000000001');
        $high = $fixture->image('00000000-0000-7000-8000-000000000002');
        $newest = $fixture->image('00000000-0000-7000-8000-000000000003', Fixture::at()->modify('+1 hour'));
        foreach ([$low, $other->image(), $newest, $high] as $image) {
            $repository->save($image);
        }
        self::assertEquals([$newest, $high, $low], $repository->findByAccount($fixture->account));
        self::assertCount(1, $repository->findByAccount($other->account));
    }

    public function testUploaderMustBelongToOwnerAccount(): void
    {
        $fixture = Fixture::create();
        $other = Fixture::create();
        $image = new Image(new ImageIdentifier(StrTestHelper::generateUuid()), $fixture->account, new ImagePath('/advertisements/example.webp'), $other->principal, Fixture::at());
        $repository = $this->app()->make(ImageRepositoryInterface::class);
        $this->expectException(QueryException::class);
        DB::transaction(static fn () => $repository->save($image));
    }

    public function testAccountAndUploaderDeletionDoNotCascadeToImages(): void
    {
        $fixture = Fixture::create();
        $image = $fixture->image();
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        foreach (['accounts' => (string) $fixture->account, 'advertisement_principals' => (string) $fixture->principal] as $table => $id) {
            try {
                DB::transaction(static fn () => DB::table($table)->where('id', $id)->delete());
                self::fail('Referenced owner/uploader must not be deleted.');
            } catch (QueryException $exception) {
                self::assertContains($exception->getCode(), ['23001', '23503']);
            }
        }
        self::assertEquals($image, $this->app()->make(ImageRepositoryInterface::class)->findById($image->imageIdentifier()));
    }
}

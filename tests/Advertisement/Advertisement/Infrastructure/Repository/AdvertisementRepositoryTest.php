<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Infrastructure\Repository;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Helper\AdvertisementPersistenceTestData as Fixture;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class AdvertisementRepositoryTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function invalidReferences(): array
    {
        return ['foreign image' => ['foreign_image'], 'missing image' => ['missing_image'], 'missing wiki' => ['missing_wiki']];
    }

    #[DataProvider('invalidReferences')]
    public function testRejectsForeignAndMissingReferences(string $invalid): void
    {
        $fixture = Fixture::create();
        $other = Fixture::create();
        $image = $invalid === 'foreign_image' ? $other->image() : $fixture->image();
        if ($invalid !== 'missing_image') {
            $this->app()->make(ImageRepositoryInterface::class)->save($image);
        }
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $fixture->account, $invalid === 'missing_wiki' ? new WikiIdentifier(StrTestHelper::generateUuid()) : $fixture->wiki, Fixture::creative($image), Fixture::terms(), AdvertisementStatus::ACTIVE);
        $repository = $this->app()->make(AdvertisementRepositoryInterface::class);
        $this->expectException(QueryException::class);
        DB::transaction(static fn () => $repository->save($advertisement));
    }

    public function testReferencedImageAndWikiCannotBeDeletedWithoutRequests(): void
    {
        $fixture = Fixture::create();
        $image = $fixture->image();
        $mobileImage = $fixture->image();
        $images = $this->app()->make(ImageRepositoryInterface::class);
        $images->save($image);
        $images->save($mobileImage);
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $fixture->account, $fixture->wiki, Fixture::creative($image, $mobileImage), Fixture::terms(), AdvertisementStatus::ACTIVE);
        $repository = $this->app()->make(AdvertisementRepositoryInterface::class);
        $repository->save($advertisement);
        $references = [
            ['advertisement_images', (string) $image->imageIdentifier()],
            ['advertisement_images', (string) $mobileImage->imageIdentifier()],
            ['wikis', (string) $fixture->wiki],
        ];
        foreach ($references as [$table, $id]) {
            try {
                DB::transaction(static fn () => DB::table($table)->where('id', $id)->delete());
                self::fail('Referenced image/Wiki must not be deleted.');
            } catch (QueryException $exception) {
                self::assertContains($exception->getCode(), ['23001', '23503']);
            }
        }
        self::assertEquals($advertisement, $repository->findById($advertisement->advertisementIdentifier()));
    }

    public function testUnpublishedRoundTripDoesNotCreateARequest(): void
    {
        $fixture = Fixture::create();
        $image = $fixture->image();
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $fixture->account, $fixture->wiki, Fixture::creative($image), Fixture::terms(20, 20, false), AdvertisementStatus::UNPUBLISHED);
        $repository = $this->app()->make(AdvertisementRepositoryInterface::class);
        $repository->save($advertisement);
        self::assertEquals($advertisement, $repository->findById($advertisement->advertisementIdentifier()));
        $this->assertDatabaseHas('advertisements', ['id' => (string) $advertisement->advertisementIdentifier(), 'status' => 'unpublished', 'auto_renew' => false]);
        $this->assertDatabaseCount('advertisement_requests', 0);
    }

    public function testSaveRoundTripStopAndResume(): void
    {
        $fixture = Fixture::create();
        $image = $fixture->image();
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $fixture->account, $fixture->wiki, Fixture::creative($image), Fixture::terms(), AdvertisementStatus::ACTIVE);
        $repository = $this->app()->make(AdvertisementRepositoryInterface::class);
        self::assertNull($repository->findById($advertisement->advertisementIdentifier()));
        $repository->save($advertisement);
        self::assertEquals($advertisement, $repository->findById($advertisement->advertisementIdentifier()));
        $advertisement->stop();
        $repository->save($advertisement);
        self::assertEquals($advertisement, $repository->findById($advertisement->advertisementIdentifier()));
        $advertisement->resume();
        $repository->save($advertisement);
        self::assertEquals($advertisement, $repository->findById($advertisement->advertisementIdentifier()));
        $this->assertDatabaseHas('advertisements', ['id' => (string) $advertisement->advertisementIdentifier(), 'cpc' => 25, 'budget' => 10000]);
        $this->assertDatabaseCount('advertisements', 1);
    }
}

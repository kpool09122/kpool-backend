<?php

declare(strict_types=1);

namespace Tests\Advertisement\AdvertisementRequest\Infrastructure\Repository;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\AdvertisementRequest\Domain\Factory\AdvertisementRequestFactoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\Repository\AdvertisementRequestRepositoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\RejectionReason;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Tests\Helper\AdvertisementPersistenceTestData as Fixture;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

#[Group('useDb')]
class AdvertisementRequestRepositoryTest extends TestCase
{
    /** @return array<array{string}> */
    public static function reviewStates(): array
    {
        return [['pending'], ['approved'], ['rejected']];
    }

    #[DataProvider('reviewStates')]
    public function testNewRequestRoundTripAndReviewUpdate(string $state): void
    {
        $fixture = Fixture::create();
        $reviewer = Fixture::create();
        $image = $fixture->image();
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        $request = $this->app()->make(AdvertisementRequestFactoryInterface::class)->create($fixture->account, $fixture->principal, $fixture->wiki, Fixture::creative($image), Fixture::terms(), Fixture::at());
        $repository = $this->app()->make(AdvertisementRequestRepositoryInterface::class);
        self::assertNull($repository->findById($request->requestIdentifier()));
        $repository->save($request);
        self::assertEquals($request, $repository->findById($request->requestIdentifier()));
        if ($state === 'approved') {
            $request->approve($reviewer->principal, Fixture::at()->modify('+1 day'));
        } elseif ($state === 'rejected') {
            $request->reject($reviewer->principal, Fixture::at()->modify('+2 days'), new RejectionReason('審査で掲載条件の修正が必要と判断しました。'));
        }
        $repository->save($request);
        self::assertEquals($request, $repository->findById($request->requestIdentifier()));
        $this->assertDatabaseCount('advertisement_requests', 1);
        $this->assertDatabaseHas('advertisement_requests', ['id' => (string) $request->requestIdentifier(), 'status' => $state, 'cpc' => 25, 'budget' => 10000]);
    }

    public function testChangeSnapshotsAndAdvertisementHistoryIsolation(): void
    {
        $fixture = Fixture::create();
        $other = Fixture::create();
        $original = $fixture->image();
        $replacement = $fixture->image();
        $foreign = $other->image();
        $images = $this->app()->make(ImageRepositoryInterface::class);
        foreach ([$original, $replacement, $foreign] as $image) {
            $images->save($image);
        }
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $fixture->account, $fixture->wiki, Fixture::creative($original), Fixture::terms(), AdvertisementStatus::STOPPED);
        $otherAdvertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $other->account, $other->wiki, Fixture::creative($foreign), Fixture::terms(), AdvertisementStatus::ACTIVE);
        $advertisements = $this->app()->make(AdvertisementRepositoryInterface::class);
        $advertisements->save($advertisement);
        $advertisements->save($otherAdvertisement);
        $factory = $this->app()->make(AdvertisementRequestFactoryInterface::class);
        $repository = $this->app()->make(AdvertisementRequestRepositoryInterface::class);
        $first = $factory->create($fixture->account, $fixture->principal, $fixture->wiki, Fixture::creative($replacement, $original), Fixture::terms(50, 30000, false), Fixture::at(), $advertisement->advertisementIdentifier());
        $second = $factory->create($fixture->account, $fixture->principal, $fixture->wiki, Fixture::creative($original), Fixture::terms(75, 40000), Fixture::at()->modify('+1 hour'), $advertisement->advertisementIdentifier());
        $foreignRequest = $factory->create($other->account, $other->principal, $other->wiki, Fixture::creative($foreign), Fixture::terms(), Fixture::at(), $otherAdvertisement->advertisementIdentifier());
        foreach ([$second, $foreignRequest, $first] as $request) {
            $repository->save($request);
        }
        self::assertEquals([$first, $second], $repository->findByAdvertisement($advertisement->advertisementIdentifier()));
        self::assertEquals([$foreignRequest], $repository->findByAdvertisement($otherAdvertisement->advertisementIdentifier()));
        self::assertEquals($advertisement, $advertisements->findById($advertisement->advertisementIdentifier()));
        $first->approve($other->principal, Fixture::at()->modify('+1 day'));
        $repository->save($first);
        $advertisement->applyApprovedRequest($first);
        $advertisements->save($advertisement);
        $savedAdvertisement = $advertisements->findById($advertisement->advertisementIdentifier());
        self::assertNotNull($savedAdvertisement);
        self::assertEquals($advertisement, $savedAdvertisement);
        self::assertSame(AdvertisementStatus::STOPPED, $savedAdvertisement->status());
        self::assertEquals($replacement->imageIdentifier(), $savedAdvertisement->creative()->imageIdentifier());
        self::assertEquals($original->imageIdentifier(), $savedAdvertisement->creative()->mobileImageIdentifier());
        self::assertEquals([$first, $second], $repository->findByAdvertisement($advertisement->advertisementIdentifier()));
        $savedSecond = $repository->findById($second->requestIdentifier());
        self::assertNotNull($savedSecond);
        self::assertSame(AdvertisementRequestStatus::PENDING, $savedSecond->status());
    }

    public function testMissingRequestAndHistory(): void
    {
        $repository = $this->app()->make(AdvertisementRequestRepositoryInterface::class);
        self::assertNull($repository->findById(new AdvertisementRequestIdentifier(StrTestHelper::generateUuid())));
        self::assertSame([], $repository->findByAdvertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid())));
    }

    /** @return array<string, array{string}> */
    public static function invalidReferences(): array
    {
        return ['image' => ['image'], 'applicant' => ['applicant'], 'advertisement' => ['advertisement'], 'wiki' => ['wiki'], 'missing image' => ['missing_image'], 'missing advertisement' => ['missing_advertisement']];
    }

    #[DataProvider('invalidReferences')]
    public function testRejectsForeignOrMissingReferences(string $invalid): void
    {
        $fixture = Fixture::create();
        $other = Fixture::create();
        $image = $fixture->image();
        $otherImage = $other->image();
        $images = $this->app()->make(ImageRepositoryInterface::class);
        $images->save($image);
        $images->save($otherImage);
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $other->account, $other->wiki, Fixture::creative($otherImage), Fixture::terms(), AdvertisementStatus::ACTIVE);
        $this->app()->make(AdvertisementRepositoryInterface::class)->save($advertisement);
        $request = $this->app()->make(AdvertisementRequestFactoryInterface::class)->create(
            $invalid === 'wiki' ? $other->account : $fixture->account,
            in_array($invalid, ['applicant', 'wiki'], true) ? $other->principal : $fixture->principal,
            $invalid === 'wiki' ? $fixture->wiki : ($invalid === 'advertisement' ? $other->wiki : $fixture->wiki),
            Fixture::creative(match ($invalid) {
                'image', 'wiki' => $otherImage,
                'missing_image' => $fixture->image(),
                default => $image,
            }),
            Fixture::terms(),
            Fixture::at(),
            match ($invalid) {
                'advertisement', 'wiki' => $advertisement->advertisementIdentifier(),
                'missing_advertisement' => new AdvertisementIdentifier(StrTestHelper::generateUuid()),
                default => null,
            },
        );
        $repository = $this->app()->make(AdvertisementRequestRepositoryInterface::class);
        $this->expectException(QueryException::class);
        DB::transaction(static fn () => $repository->save($request));
    }

    public function testReferencesPreventDeletionWithoutLosingHistory(): void
    {
        $fixture = Fixture::create();
        $reviewer = Fixture::create();
        $image = $fixture->image();
        $this->app()->make(ImageRepositoryInterface::class)->save($image);
        $advertisement = new Advertisement(new AdvertisementIdentifier(StrTestHelper::generateUuid()), $fixture->account, $fixture->wiki, Fixture::creative($image), Fixture::terms(), AdvertisementStatus::ACTIVE);
        $this->app()->make(AdvertisementRepositoryInterface::class)->save($advertisement);
        $request = $this->app()->make(AdvertisementRequestFactoryInterface::class)->create($fixture->account, $fixture->principal, $fixture->wiki, Fixture::creative($image), Fixture::terms(), Fixture::at(), $advertisement->advertisementIdentifier());
        $request->reject($reviewer->principal, Fixture::at()->modify('+1 hour'), new RejectionReason('修正が必要です。'));
        $repository = $this->app()->make(AdvertisementRequestRepositoryInterface::class);
        $repository->save($request);
        foreach ([['advertisement_images', (string) $image->imageIdentifier()], ['advertisements', (string) $advertisement->advertisementIdentifier()], ['advertisement_principals', (string) $fixture->principal], ['advertisement_principals', (string) $reviewer->principal], ['accounts', (string) $fixture->account], ['wikis', (string) $fixture->wiki]] as [$table, $id]) {
            try {
                DB::transaction(static fn () => DB::table($table)->where('id', $id)->delete());
                self::fail('Referenced data must not be deleted: ' . $table);
            } catch (QueryException $exception) {
                self::assertContains($exception->getCode(), ['23001', '23503']);
            }
        }
        self::assertEquals($request, $repository->findById($request->requestIdentifier()));
    }
}

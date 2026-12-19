<?php

declare(strict_types=1);

namespace Tests\Advertisement\AdvertisementRequest\Infrastructure\Factory;

use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\Factory\AdvertisementRequestFactoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Helper\AdvertisementPersistenceTestData as Fixture;
use Tests\Helper\StrTestHelper;
use Tests\TestCase;

class AdvertisementRequestFactoryTest extends TestCase
{
    public function testCreatesNewAndChangePendingRequestsWithFreshIdentifiers(): void
    {
        $factory = $this->app()->make(AdvertisementRequestFactoryInterface::class);
        $fixture = new Fixture(new AccountIdentifier(StrTestHelper::generateUuid()), new PrincipalIdentifier(StrTestHelper::generateUuid()), new WikiIdentifier(StrTestHelper::generateUuid()));
        $creative = Fixture::creative($fixture->image());
        $terms = Fixture::terms();
        $at = Fixture::at();
        $target = new AdvertisementIdentifier(StrTestHelper::generateUuid());
        $new = $factory->create($fixture->account, $fixture->principal, $fixture->wiki, $creative, $terms, $at);
        $change = $factory->create($fixture->account, $fixture->principal, $fixture->wiki, $creative, $terms, $at, $target);
        self::assertNotSame((string) $new->requestIdentifier(), (string) $change->requestIdentifier());
        self::assertTrue($new->isNewAdvertisement());
        self::assertNull($new->advertisementIdentifier());
        self::assertFalse($change->isNewAdvertisement());
        self::assertSame($target, $change->advertisementIdentifier());
        foreach ([$new, $change] as $request) {
            self::assertSame($fixture->account, $request->accountIdentifier());
            self::assertSame($fixture->principal, $request->applicantIdentifier());
            self::assertSame($fixture->wiki, $request->wikiIdentifier());
            self::assertSame($creative, $request->creative());
            self::assertSame($terms, $request->terms());
            self::assertSame($at, $request->requestedAt());
            self::assertSame(AdvertisementRequestStatus::PENDING, $request->status());
            self::assertNull($request->reviewedBy());
            self::assertNull($request->reviewedAt());
            self::assertNull($request->rejectionReason());
        }
    }
}

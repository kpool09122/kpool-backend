<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Infrastructure\Factory;

use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Advertisement\Infrastructure\Factory\AdvertisementFactory;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;

class AdvertisementFactoryTest extends TestCase
{
    public function testCreatesFreshAdvertisementsWithUnpublishedStatus(): void
    {
        $uuidGenerator = $this->createMock(UuidGeneratorInterface::class);
        $uuidGenerator->expects(self::exactly(2))->method('generate')->willReturnOnConsecutiveCalls(Fixture::id(98), Fixture::id(99));
        $factory = new AdvertisementFactory($uuidGenerator);
        $account = new AccountIdentifier(Fixture::id());
        $wiki = new WikiIdentifier(Fixture::id(2));
        $creative = Fixture::creative();
        $terms = Fixture::terms();
        $first = $factory->create($account, $wiki, $creative, $terms);
        $second = $factory->create($account, $wiki, $creative, $terms);
        self::assertSame(Fixture::id(98), (string) $first->advertisementIdentifier());
        self::assertSame(Fixture::id(99), (string) $second->advertisementIdentifier());
        foreach ([$first, $second] as $advertisement) {
            self::assertSame($account, $advertisement->accountIdentifier());
            self::assertSame($wiki, $advertisement->wikiIdentifier());
            self::assertSame($creative, $advertisement->creative());
            self::assertSame($terms, $advertisement->terms());
            self::assertSame(AdvertisementStatus::UNPUBLISHED, $advertisement->status());
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement;

use LogicException;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisementOutput;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;

class UpdateAdvertisementOutputTest extends TestCase
{
    public function testSerializesTheUpdatedAdvertisement(): void
    {
        $advertisement = new Advertisement(
            new AdvertisementIdentifier(Fixture::id(1)),
            new AccountIdentifier(Fixture::id(2)),
            new WikiIdentifier(Fixture::id(3)),
            Fixture::creative(4),
            Fixture::terms(30),
            AdvertisementStatus::UNPUBLISHED,
        );
        $output = new UpdateAdvertisementOutput();
        self::assertNull($output->advertisement());
        $output->setAdvertisement($advertisement);
        self::assertSame($advertisement, $output->advertisement());
        self::assertSame([
            'advertisementIdentifier' => Fixture::id(1),
            'wikiIdentifier' => Fixture::id(3),
            'imageIdentifier' => Fixture::id(4),
            'mobileImageIdentifier' => Fixture::id(4),
            'destinationUrl' => 'https://example.com/4',
            'cpc' => 30,
            'budget' => 10000,
            'startsAt' => $advertisement->terms()->period()->startsAt()->format(DATE_ATOM),
            'endsAt' => $advertisement->terms()->period()->endsAt()->format(DATE_ATOM),
            'autoRenew' => true,
            'status' => 'unpublished',
        ], $output->toArray());
    }

    public function testUninitializedOutputCannotPretendToHaveSucceeded(): void
    {
        $this->expectException(LogicException::class);
        (new UpdateAdvertisementOutput())->toArray();
    }
}

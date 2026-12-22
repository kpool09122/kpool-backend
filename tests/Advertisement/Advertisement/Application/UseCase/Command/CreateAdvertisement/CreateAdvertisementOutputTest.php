<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement;

use LogicException;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement\CreateAdvertisementOutput;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;

class CreateAdvertisementOutputTest extends TestCase
{
    public function testRequiresCreatedAdvertisement(): void
    {
        $output = new CreateAdvertisementOutput();
        self::assertNull($output->advertisement());
        $this->expectException(LogicException::class);
        $output->toArray();
    }

    public function testSerializesOnlyIdentifier(): void
    {
        $advertisement = new Advertisement(new AdvertisementIdentifier(Fixture::id()), new AccountIdentifier(Fixture::id()), new WikiIdentifier(Fixture::id()), Fixture::creative(), Fixture::terms(), AdvertisementStatus::UNPUBLISHED);
        $output = new CreateAdvertisementOutput();
        $output->setAdvertisement($advertisement);
        self::assertSame($advertisement, $output->advertisement());
        self::assertSame(['advertisementIdentifier' => Fixture::id()], $output->toArray());
    }
}

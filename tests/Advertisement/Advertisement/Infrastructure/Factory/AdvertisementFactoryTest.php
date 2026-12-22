<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Infrastructure\Factory;

use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Advertisement\Infrastructure\Factory\AdvertisementFactory;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\RejectionReason;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Application\Service\Uuid\UuidGeneratorInterface;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;

class AdvertisementFactoryTest extends TestCase
{
    public function testCreatesFreshUnpublishedAdvertisementsWithoutApproval(): void
    {
        $uuidGenerator = $this->createMock(UuidGeneratorInterface::class);
        $uuidGenerator->expects(self::exactly(2))->method('generate')->willReturnOnConsecutiveCalls(Fixture::id(98), Fixture::id(99));
        $factory = new AdvertisementFactory($uuidGenerator);
        $account = new AccountIdentifier(Fixture::id());
        $wiki = new WikiIdentifier(Fixture::id(2));
        $creative = Fixture::creative();
        $terms = Fixture::terms();
        $first = $factory->createUnpublished($account, $wiki, $creative, $terms);
        $second = $factory->createUnpublished($account, $wiki, $creative, $terms);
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

    public function testCreatesAdvertisementFromApprovedNewRequest(): void
    {
        $request = Fixture::request();
        $request->approve(new PrincipalIdentifier(Fixture::id()), new DateTimeImmutable('2026-01-02'));
        $uuidGenerator = $this->createMock(UuidGeneratorInterface::class);
        $uuidGenerator->expects(self::once())->method('generate')->willReturn(Fixture::id(99));

        $advertisement = (new AdvertisementFactory($uuidGenerator))->create($request);

        self::assertSame(Fixture::id(99), (string) $advertisement->advertisementIdentifier());
        self::assertSame($request->accountIdentifier(), $advertisement->accountIdentifier());
        self::assertSame($request->wikiIdentifier(), $advertisement->wikiIdentifier());
        self::assertSame($request->creative(), $advertisement->creative());
        self::assertSame($request->terms(), $advertisement->terms());
        self::assertSame(AdvertisementStatus::ACTIVE, $advertisement->status());
    }

    #[DataProvider('invalidNewRequests')]
    public function testCannotCreateFromUnapprovedOrChangeRequest(AdvertisementRequestStatus $status, bool $change): void
    {
        $request = Fixture::request($change ? new AdvertisementIdentifier(Fixture::id()) : null);
        $reviewer = new PrincipalIdentifier(Fixture::id());
        $time = new DateTimeImmutable('2026-01-02');
        if ($status === AdvertisementRequestStatus::APPROVED) {
            $request->approve($reviewer, $time);
        } elseif ($status === AdvertisementRequestStatus::REJECTED) {
            $request->reject($reviewer, $time, new RejectionReason('Invalid'));
        }
        $uuidGenerator = $this->createMock(UuidGeneratorInterface::class);
        $uuidGenerator->expects(self::never())->method('generate');

        $this->expectException(DomainException::class);
        (new AdvertisementFactory($uuidGenerator))->create($request);
    }

    /** @return array<string, array{AdvertisementRequestStatus, bool}> */
    public static function invalidNewRequests(): array
    {
        return [
            'pending request' => [AdvertisementRequestStatus::PENDING, false],
            'rejected request' => [AdvertisementRequestStatus::REJECTED, false],
            'approved change request' => [AdvertisementRequestStatus::APPROVED, true],
        ];
    }
}

<?php

declare(strict_types=1);

namespace Tests\Advertisement\Advertisement\Domain\Entity;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\Entity\Advertisement;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementDeliveryControlUnavailableException;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementUpdateUnavailableException;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementChangeRequestException;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\RejectionReason;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;

class AdvertisementTest extends TestCase
{
    public function testUpdatesUnpublishedValuesWithoutChangingIdentityOrStatus(): void
    {
        $advertisement = $this->advertisement(AdvertisementStatus::UNPUBLISHED);
        $id = $advertisement->advertisementIdentifier();
        $account = $advertisement->accountIdentifier();
        $wiki = $advertisement->wikiIdentifier();
        $creative = Fixture::creative(2);
        $terms = Fixture::terms(30);
        $advertisement->updateUnpublished($creative, $terms);
        self::assertSame($creative, $advertisement->creative());
        self::assertSame($terms, $advertisement->terms());
        self::assertSame($id, $advertisement->advertisementIdentifier());
        self::assertSame($account, $advertisement->accountIdentifier());
        self::assertSame($wiki, $advertisement->wikiIdentifier());
        self::assertSame(AdvertisementStatus::UNPUBLISHED, $advertisement->status());
    }

    #[DataProvider('advertisementStatuses')]
    public function testDirectUpdateRejectsApprovedAdvertisementsWithoutMutation(AdvertisementStatus $status): void
    {
        $advertisement = $this->advertisement($status);
        $snapshot = clone $advertisement;

        try {
            $advertisement->updateUnpublished(Fixture::creative(2), Fixture::terms(30));
            self::fail('Approved advertisements cannot be directly updated.');
        } catch (AdvertisementUpdateUnavailableException) {
            self::assertEquals($snapshot, $advertisement);
        }
    }

    public function testUnpublishedCannotBeActivatedByStopOrResume(): void
    {
        $advertisement = $this->advertisement(AdvertisementStatus::UNPUBLISHED);
        foreach (['stop', 'resume'] as $operation) {
            try {
                $advertisement->$operation();
                self::fail('Unpublished advertisements cannot use delivery controls.');
            } catch (AdvertisementDeliveryControlUnavailableException) {
                self::assertSame(AdvertisementStatus::UNPUBLISHED, $advertisement->status());
            }
        }
    }

    public function testStopAndResumeDoNotChangeApprovedContractOrCreative(): void
    {
        $advertisement = $this->advertisement(AdvertisementStatus::ACTIVE);
        $terms = $advertisement->terms();
        $creative = $advertisement->creative();

        $advertisement->stop();
        self::assertSame(AdvertisementStatus::STOPPED, $advertisement->status());
        $advertisement->stop();
        self::assertSame(AdvertisementStatus::STOPPED, $advertisement->status());
        self::assertSame($terms, $advertisement->terms());
        self::assertSame($creative, $advertisement->creative());

        $advertisement->resume();
        self::assertSame(AdvertisementStatus::ACTIVE, $advertisement->status());
        $advertisement->resume();
        self::assertSame(AdvertisementStatus::ACTIVE, $advertisement->status());
        self::assertSame($terms, $advertisement->terms());
        self::assertSame($creative, $advertisement->creative());
    }

    #[DataProvider('advertisementStatuses')]
    public function testAppliesApprovedChangeWithoutChangingIdentityOrStatus(AdvertisementStatus $status): void
    {
        $advertisement = $this->advertisement($status);
        $id = $advertisement->advertisementIdentifier();
        $request = Fixture::request($id);
        $request->approve(new PrincipalIdentifier(Fixture::id()), new DateTimeImmutable('2026-01-02'));
        $snapshot = clone $request;
        $advertisement->applyApprovedRequest($request);
        self::assertSame($id, $advertisement->advertisementIdentifier());
        self::assertSame(Fixture::id(), (string) $advertisement->accountIdentifier());
        self::assertSame(Fixture::id(), (string) $advertisement->wikiIdentifier());
        self::assertSame($status, $advertisement->status());
        self::assertSame($request->creative(), $advertisement->creative());
        self::assertSame($request->terms(), $advertisement->terms());
        self::assertEquals($snapshot, $request);
    }

    /** @return list<array{AdvertisementStatus}> */
    public static function advertisementStatuses(): array
    {
        return [[AdvertisementStatus::ACTIVE], [AdvertisementStatus::STOPPED]];
    }

    #[DataProvider('invalidChanges')]
    public function testInvalidChangeLeavesApprovedValuesUnchanged(bool $approved, bool $rejected, ?int $target, int $account, int $wiki): void
    {
        $advertisement = $this->advertisement(AdvertisementStatus::STOPPED);
        $snapshot = clone $advertisement;
        $request = Fixture::request($target !== null ? new AdvertisementIdentifier(Fixture::id($target)) : null, $account, $wiki);
        $reviewer = new PrincipalIdentifier(Fixture::id());
        $time = new DateTimeImmutable('2026-01-02');
        if ($approved) {
            $request->approve($reviewer, $time);
        } elseif ($rejected) {
            $request->reject($reviewer, $time, new RejectionReason('Invalid'));
        }

        try {
            $advertisement->applyApprovedRequest($request);
            self::fail('Invalid request must not update approved values.');
        } catch (InvalidAdvertisementChangeRequestException) {
            self::assertEquals($snapshot, $advertisement);
        }
    }

    /** @return list<array{bool, bool, int|null, int, int}> */
    public static function invalidChanges(): array
    {
        return [[false, false, 1, 1, 1], [false, true, 1, 1, 1], [true, false, null, 1, 1],
            [true, false, 2, 1, 1], [true, false, 1, 2, 1], [true, false, 1, 1, 2]];
    }

    public function testNewMaterialAndPendingRequestDoNotChangeEarlierSnapshots(): void
    {
        $advertisement = $this->advertisement(AdvertisementStatus::ACTIVE);
        $oldCreative = $advertisement->creative();
        $request = Fixture::request($advertisement->advertisementIdentifier());
        self::assertSame(Fixture::id(), (string) $oldCreative->imageIdentifier());
        self::assertSame(Fixture::id(2), (string) $request->creative()->imageIdentifier());
        $request->reject(new PrincipalIdentifier(Fixture::id()), new DateTimeImmutable('2026-01-02'), new RejectionReason('Not approved'));
        self::assertSame($oldCreative, $advertisement->creative());
        self::assertSame('https://example.com/1', (string) $advertisement->creative()->destinationUrl());
    }

    private function advertisement(AdvertisementStatus $status): Advertisement
    {
        return new Advertisement(
            new AdvertisementIdentifier(Fixture::id()),
            new AccountIdentifier(Fixture::id()),
            new WikiIdentifier(Fixture::id()),
            Fixture::creative(),
            Fixture::terms(),
            $status,
        );
    }
}

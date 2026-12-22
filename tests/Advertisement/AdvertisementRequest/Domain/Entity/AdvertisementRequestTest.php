<?php

declare(strict_types=1);

namespace Tests\Advertisement\AdvertisementRequest\Domain\Entity;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\AdvertisementRequest\Domain\Exception\AdvertisementRequestNotPendingException;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\RejectionReason;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Tests\Advertisement\Support\AdvertisementFixture as Fixture;

class AdvertisementRequestTest extends TestCase
{
    public function testNewAndChangeRequestsPreserveSubmissionSnapshot(): void
    {
        $target = new AdvertisementIdentifier(Fixture::id());
        foreach ([null, $target] as $id) {
            $request = Fixture::request($id);
            self::assertSame(Fixture::id(), (string) $request->requestIdentifier());
            self::assertSame(Fixture::id(), (string) $request->accountIdentifier());
            self::assertSame(Fixture::id(), (string) $request->applicantIdentifier());
            self::assertSame(Fixture::id(), (string) $request->wikiIdentifier());
            self::assertSame($id, $request->advertisementIdentifier());
            self::assertSame($id === null, $request->isNewAdvertisement());
            self::assertSame(AdvertisementRequestStatus::PENDING, $request->status());
            self::assertNull($request->reviewedAt());
            self::assertNull($request->reviewedBy());
            self::assertNull($request->rejectionReason());
            self::assertEquals(new DateTimeImmutable('2026-01-01'), $request->requestedAt());
            self::assertSame(30, $request->terms()->cpc()->amount());
            self::assertSame(Fixture::id(2), (string) $request->creative()->imageIdentifier());
        }
    }

    public function testApprovalRecordsReviewerAndPreservesSubmission(): void
    {
        $request = Fixture::request();
        $creative = $request->creative();
        $terms = $request->terms();
        $reviewer = new PrincipalIdentifier(Fixture::id(2));
        $time = new DateTimeImmutable('2026-01-02');
        $request->approve($reviewer, $time);
        self::assertSame(AdvertisementRequestStatus::APPROVED, $request->status());
        self::assertSame($reviewer, $request->reviewedBy());
        self::assertSame($time, $request->reviewedAt());
        self::assertNull($request->rejectionReason());
        self::assertSame($creative, $request->creative());
        self::assertSame($terms, $request->terms());
    }

    public function testRejectionRecordsReasonAndPreservesSubmission(): void
    {
        $request = Fixture::request();
        $creative = $request->creative();
        $terms = $request->terms();
        $reviewer = new PrincipalIdentifier(Fixture::id(2));
        $time = new DateTimeImmutable('2026-01-02');
        $reason = new RejectionReason('Misleading destination');
        $request->reject($reviewer, $time, $reason);
        self::assertSame(AdvertisementRequestStatus::REJECTED, $request->status());
        self::assertSame($reason, $request->rejectionReason());
        self::assertSame($reviewer, $request->reviewedBy());
        self::assertSame($time, $request->reviewedAt());
        self::assertSame($creative, $request->creative());
        self::assertSame($terms, $request->terms());
    }

    #[DataProvider('reviews')]
    public function testCannotReviewTwice(bool $approveFirst, bool $approveAgain): void
    {
        $request = Fixture::request();
        $reviewer = new PrincipalIdentifier(Fixture::id(2));
        $time = new DateTimeImmutable('2026-01-02');
        $reason = new RejectionReason('Invalid content');
        if ($approveFirst) {
            $request->approve($reviewer, $time);
        } else {
            $request->reject($reviewer, $time, $reason);
        }
        $snapshot = clone $request;

        try {
            if ($approveAgain) {
                $request->approve(new PrincipalIdentifier(Fixture::id(3)), new DateTimeImmutable('2026-01-03'));
            } else {
                $request->reject(new PrincipalIdentifier(Fixture::id(3)), new DateTimeImmutable('2026-01-03'), new RejectionReason('Another reason'));
            }
            self::fail('A completed review must be final.');
        } catch (AdvertisementRequestNotPendingException) {
            self::assertEquals($snapshot, $request);
        }
    }

    /** @return list<array{bool, bool}> */
    public static function reviews(): array
    {
        return [[true, true], [true, false], [false, true], [false, false]];
    }

    #[DataProvider('reviewActions')]
    public function testReviewCannotPrecedeSubmission(bool $approve): void
    {
        $request = Fixture::request();

        try {
            $reviewer = new PrincipalIdentifier(Fixture::id());
            $time = new DateTimeImmutable('2025-12-31');
            if ($approve) {
                $request->approve($reviewer, $time);
            } else {
                $request->reject($reviewer, $time, new RejectionReason('Invalid'));
            }
            self::fail('Review cannot precede submission.');
        } catch (InvalidArgumentException) {
            self::assertSame(AdvertisementRequestStatus::PENDING, $request->status());
            self::assertNull($request->reviewedBy());
            self::assertNull($request->reviewedAt());
        }
    }

    /** @return list<array{bool}> */
    public static function reviewActions(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('invalidReviewStates')]
    public function testReconstitutionRejectsInconsistentReviewState(AdvertisementRequestStatus $status, bool $reviewer, bool $date, bool $reason): void
    {
        $base = Fixture::request();
        $this->expectException(InvalidArgumentException::class);
        new AdvertisementRequest(
            $base->requestIdentifier(),
            $base->accountIdentifier(),
            $base->applicantIdentifier(),
            $base->wikiIdentifier(),
            $base->creative(),
            $base->terms(),
            $base->requestedAt(),
            null,
            $status,
            $reviewer ? new PrincipalIdentifier(Fixture::id()) : null,
            $date ? new DateTimeImmutable('2026-01-02') : null,
            $reason ? new RejectionReason('Invalid') : null
        );
    }

    /** @return list<array{AdvertisementRequestStatus, bool, bool, bool}> */
    public static function invalidReviewStates(): array
    {
        return [[AdvertisementRequestStatus::PENDING, true, false, false],
            [AdvertisementRequestStatus::PENDING, false, true, false],
            [AdvertisementRequestStatus::PENDING, false, false, true],
            [AdvertisementRequestStatus::APPROVED, false, true, false],
            [AdvertisementRequestStatus::APPROVED, true, false, false],
            [AdvertisementRequestStatus::APPROVED, true, true, true],
            [AdvertisementRequestStatus::REJECTED, true, true, false],
            [AdvertisementRequestStatus::REJECTED, false, true, true],
            [AdvertisementRequestStatus::REJECTED, true, false, true]];
    }

    #[DataProvider('completedStatuses')]
    public function testReconstitutesCompletedReview(AdvertisementRequestStatus $status): void
    {
        $base = Fixture::request();
        $reviewer = new PrincipalIdentifier(Fixture::id(2));
        $time = new DateTimeImmutable('2026-01-02');
        $reason = $status === AdvertisementRequestStatus::REJECTED ? new RejectionReason('Invalid') : null;
        $request = new AdvertisementRequest($base->requestIdentifier(), $base->accountIdentifier(), $base->applicantIdentifier(), $base->wikiIdentifier(), $base->creative(), $base->terms(), $base->requestedAt(), null, $status, $reviewer, $time, $reason);
        self::assertSame($status, $request->status());
        self::assertSame($reviewer, $request->reviewedBy());
        self::assertSame($time, $request->reviewedAt());
        self::assertSame($reason, $request->rejectionReason());
    }

    /** @return list<array{AdvertisementRequestStatus}> */
    public static function completedStatuses(): array
    {
        return [[AdvertisementRequestStatus::APPROVED], [AdvertisementRequestStatus::REJECTED]];
    }
}

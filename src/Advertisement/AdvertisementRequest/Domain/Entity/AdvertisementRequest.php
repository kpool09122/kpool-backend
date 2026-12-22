<?php

declare(strict_types=1);

namespace Source\Advertisement\AdvertisementRequest\Domain\Entity;

use DateTimeImmutable;
use InvalidArgumentException;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\AdvertisementRequest\Domain\Exception\AdvertisementRequestNotPendingException;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestIdentifier;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\RejectionReason;
use Source\Advertisement\Principal\Domain\ValueObject\PrincipalIdentifier;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

class AdvertisementRequest
{
    public function __construct(
        private readonly AdvertisementRequestIdentifier $requestIdentifier,
        private readonly AccountIdentifier $accountIdentifier,
        private readonly PrincipalIdentifier $applicantIdentifier,
        private readonly WikiIdentifier $wikiIdentifier,
        private readonly Creative $creative,
        private readonly AdvertisementTerms $terms,
        private readonly DateTimeImmutable $requestedAt,
        private readonly ?AdvertisementIdentifier $advertisementIdentifier,
        private AdvertisementRequestStatus $status,
        private ?PrincipalIdentifier $reviewedBy,
        private ?DateTimeImmutable $reviewedAt,
        private ?RejectionReason $rejectionReason,
    ) {
        $valid = match ($status) {
            AdvertisementRequestStatus::PENDING => $reviewedBy === null && $reviewedAt === null && $rejectionReason === null,
            AdvertisementRequestStatus::APPROVED => $reviewedBy !== null && $reviewedAt !== null && $rejectionReason === null,
            AdvertisementRequestStatus::REJECTED => $reviewedBy !== null && $reviewedAt !== null && $rejectionReason !== null,
        };
        if (! $valid || ($reviewedAt !== null && $reviewedAt < $requestedAt)) {
            throw new InvalidArgumentException('Inconsistent advertisement review state.');
        }
    }

    public function requestIdentifier(): AdvertisementRequestIdentifier
    {
        return $this->requestIdentifier;
    }

    public function accountIdentifier(): AccountIdentifier
    {
        return $this->accountIdentifier;
    }

    public function applicantIdentifier(): PrincipalIdentifier
    {
        return $this->applicantIdentifier;
    }

    public function wikiIdentifier(): WikiIdentifier
    {
        return $this->wikiIdentifier;
    }

    public function creative(): Creative
    {
        return $this->creative;
    }

    public function terms(): AdvertisementTerms
    {
        return $this->terms;
    }

    public function requestedAt(): DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function advertisementIdentifier(): ?AdvertisementIdentifier
    {
        return $this->advertisementIdentifier;
    }

    public function status(): AdvertisementRequestStatus
    {
        return $this->status;
    }

    public function reviewedBy(): ?PrincipalIdentifier
    {
        return $this->reviewedBy;
    }

    public function reviewedAt(): ?DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function rejectionReason(): ?RejectionReason
    {
        return $this->rejectionReason;
    }

    public function isNewAdvertisement(): bool
    {
        return $this->advertisementIdentifier === null;
    }

    /** @throws AdvertisementRequestNotPendingException */
    public function approve(PrincipalIdentifier $reviewer, DateTimeImmutable $reviewedAt): void
    {
        $this->assertReviewable($reviewedAt);
        $this->status = AdvertisementRequestStatus::APPROVED;
        $this->reviewedBy = $reviewer;
        $this->reviewedAt = $reviewedAt;
    }

    /** @throws AdvertisementRequestNotPendingException */
    public function reject(PrincipalIdentifier $reviewer, DateTimeImmutable $reviewedAt, RejectionReason $reason): void
    {
        $this->assertReviewable($reviewedAt);
        $this->status = AdvertisementRequestStatus::REJECTED;
        $this->reviewedBy = $reviewer;
        $this->reviewedAt = $reviewedAt;
        $this->rejectionReason = $reason;
    }

    /** @throws AdvertisementRequestNotPendingException */
    private function assertReviewable(DateTimeImmutable $reviewedAt): void
    {
        if ($this->status !== AdvertisementRequestStatus::PENDING) {
            throw new AdvertisementRequestNotPendingException();
        }
        if ($reviewedAt < $this->requestedAt) {
            throw new InvalidArgumentException('Review cannot precede submission.');
        }
    }
}

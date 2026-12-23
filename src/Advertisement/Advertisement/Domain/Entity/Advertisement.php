<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Entity;

use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementDeliveryControlUnavailableException;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementUpdateUnavailableException;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementChangeRequestException;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\AdvertisementRequest\Domain\Entity\AdvertisementRequest;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Shared\Domain\ValueObject\AccountIdentifier;
use Source\Shared\Domain\ValueObject\WikiIdentifier;

class Advertisement
{
    public function __construct(
        private readonly AdvertisementIdentifier $advertisementIdentifier,
        private readonly AccountIdentifier $accountIdentifier,
        private readonly WikiIdentifier $wikiIdentifier,
        private Creative $creative,
        private AdvertisementTerms $terms,
        private AdvertisementStatus $status,
    ) {
    }

    public function advertisementIdentifier(): AdvertisementIdentifier
    {
        return $this->advertisementIdentifier;
    }

    public function accountIdentifier(): AccountIdentifier
    {
        return $this->accountIdentifier;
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

    public function status(): AdvertisementStatus
    {
        return $this->status;
    }

    /** @throws AdvertisementUpdateUnavailableException */
    public function updateUnpublished(Creative $creative, AdvertisementTerms $terms): void
    {
        if ($this->status !== AdvertisementStatus::UNPUBLISHED) {
            throw new AdvertisementUpdateUnavailableException();
        }

        $this->creative = $creative;
        $this->terms = $terms;
    }

    /** @throws AdvertisementDeliveryControlUnavailableException */
    public function stop(): void
    {
        if ($this->status === AdvertisementStatus::UNPUBLISHED) {
            throw new AdvertisementDeliveryControlUnavailableException();
        }

        $this->status = AdvertisementStatus::STOPPED;
    }

    /** @throws AdvertisementDeliveryControlUnavailableException */
    public function resume(): void
    {
        if ($this->status === AdvertisementStatus::UNPUBLISHED) {
            throw new AdvertisementDeliveryControlUnavailableException();
        }

        $this->status = AdvertisementStatus::ACTIVE;
    }

    /** @throws InvalidAdvertisementChangeRequestException */
    public function applyApprovedRequest(AdvertisementRequest $request): void
    {
        if ($request->status() !== AdvertisementRequestStatus::APPROVED
            || (string) $request->advertisementIdentifier() !== (string) $this->advertisementIdentifier
            || (string) $request->accountIdentifier() !== (string) $this->accountIdentifier
            || (string) $request->wikiIdentifier() !== (string) $this->wikiIdentifier) {
            throw new InvalidAdvertisementChangeRequestException();
        }
        $this->creative = $request->creative();
        $this->terms = $request->terms();
    }
}

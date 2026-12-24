<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement;

use DateTimeImmutable;
use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementUpdateUnavailableException;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\AdvertisementRequest\Domain\Repository\AdvertisementRequestRepositoryInterface;
use Source\Advertisement\AdvertisementRequest\Domain\ValueObject\AdvertisementRequestStatus;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

readonly class UpdateAdvertisement implements UpdateAdvertisementInterface
{
    public function __construct(
        private AdvertisementRepositoryInterface $advertisementRepository,
        private AdvertisementRequestRepositoryInterface $advertisementRequestRepository,
        private ImageRepositoryInterface $imageRepository,
        private PrincipalRepositoryInterface $principalRepository,
        private PolicyEvaluatorInterface $policyEvaluator,
        private AccountMembershipServiceInterface $accountMembershipService,
    ) {
    }

    /**
     * @throws UnauthorizedException
     * @throws AdvertisementNotFoundException
     * @throws AdvertisementUpdateUnavailableException
     * @throws InvalidAdvertisementInputException
     * @throws ImageNotFoundException
     */
    public function process(UpdateAdvertisementInputPort $input, UpdateAdvertisementOutputPort $output): void
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if ($principal === null || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier()) || ! $this->policyEvaluator->evaluate($principal, Action::ADVERTISEMENT_UPDATE, new Resource(ResourceType::ADVERTISEMENT, $input->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $advertisement = $this->advertisementRepository->findById($input->advertisementIdentifier());
        if ($advertisement === null || (string) $advertisement->accountIdentifier() !== (string) $input->accountIdentifier()) {
            throw new AdvertisementNotFoundException();
        }
        if ($advertisement->status() !== AdvertisementStatus::UNPUBLISHED) {
            throw new AdvertisementUpdateUnavailableException();
        }
        foreach ($this->advertisementRequestRepository->findByAdvertisement($advertisement->advertisementIdentifier()) as $request) {
            if ($request->status() === AdvertisementRequestStatus::PENDING) {
                throw new AdvertisementUpdateUnavailableException();
            }
        }
        $creative = $input->creative();
        $imageIdentifiers = [$creative->imageIdentifier(), $creative->mobileImageIdentifier()];
        $imagesById = $this->imageRepository->findByIds($imageIdentifiers);
        foreach ($imageIdentifiers as $imageIdentifier) {
            $image = $imagesById[strtolower((string) $imageIdentifier)] ?? null;
            if ($image === null || (string) $image->accountIdentifier() !== (string) $input->accountIdentifier()) {
                throw new ImageNotFoundException();
            }
        }
        $period = $input->terms()->period();
        if ($period->startsAt() != $advertisement->terms()->period()->startsAt()) {
            $period->ensureStartIsNotInPast(new DateTimeImmutable());
        }
        $advertisement->updateUnpublished($creative, $input->terms());
        $this->advertisementRepository->save($advertisement);
        $output->setAdvertisement($advertisement);
    }
}

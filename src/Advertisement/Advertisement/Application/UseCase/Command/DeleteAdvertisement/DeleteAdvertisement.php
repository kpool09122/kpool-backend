<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement;

use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementDeletionUnavailableException;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementStatus;
use Source\Advertisement\AdvertisementRequest\Domain\Repository\AdvertisementRequestRepositoryInterface;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

readonly class DeleteAdvertisement implements DeleteAdvertisementInterface
{
    public function __construct(
        private AdvertisementRepositoryInterface $advertisementRepository,
        private AdvertisementRequestRepositoryInterface $advertisementRequestRepository,
        private PrincipalRepositoryInterface $principalRepository,
        private PolicyEvaluatorInterface $policyEvaluator,
        private AccountMembershipServiceInterface $accountMembershipService,
    ) {
    }

    /** @throws UnauthorizedException
     * @throws AdvertisementDeletionUnavailableException
     * @throws AdvertisementNotFoundException */
    public function process(DeleteAdvertisementInputPort $input): void
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if ($principal === null || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier()) || ! $this->policyEvaluator->evaluate($principal, Action::ADVERTISEMENT_DELETE, new Resource(ResourceType::ADVERTISEMENT, $input->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $advertisement = $this->advertisementRepository->findById($input->advertisementIdentifier());
        if ($advertisement === null || (string) $advertisement->accountIdentifier() !== (string) $input->accountIdentifier()) {
            throw new AdvertisementNotFoundException();
        }
        if ($advertisement->status() !== AdvertisementStatus::UNPUBLISHED
            || $this->advertisementRequestRepository->findByAdvertisement($advertisement->advertisementIdentifier()) !== []) {
            throw new AdvertisementDeletionUnavailableException();
        }
        $this->advertisementRepository->delete($advertisement);
    }
}

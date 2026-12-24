<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Application\UseCase\Command\CreateAdvertisement;

use DateTimeImmutable;
use Source\Advertisement\Advertisement\Application\Exception\WikiNotFoundException;
use Source\Advertisement\Advertisement\Application\Service\WikiExistenceServiceInterface;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;
use Source\Advertisement\Advertisement\Domain\Factory\AdvertisementFactoryInterface;
use Source\Advertisement\Advertisement\Domain\Repository\AdvertisementRepositoryInterface;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

readonly class CreateAdvertisement implements CreateAdvertisementInterface
{
    public function __construct(
        private AdvertisementFactoryInterface $advertisementFactory,
        private AdvertisementRepositoryInterface $advertisementRepository,
        private ImageRepositoryInterface $imageRepository,
        private WikiExistenceServiceInterface $wikiExistenceService,
        private PrincipalRepositoryInterface $principalRepository,
        private PolicyEvaluatorInterface $policyEvaluator,
        private AccountMembershipServiceInterface $accountMembershipService,
    ) {
    }

    /**
     * @throws UnauthorizedException
     * @throws InvalidAdvertisementInputException
     * @throws ImageNotFoundException
     * @throws WikiNotFoundException
     */
    public function process(CreateAdvertisementInputPort $input, CreateAdvertisementOutputPort $output): void
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if ($principal === null || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier()) || ! $this->policyEvaluator->evaluate($principal, Action::ADVERTISEMENT_CREATE, new Resource(ResourceType::ADVERTISEMENT, $input->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $desktopImageIdentifier = $input->creative()->imageIdentifier();
        $mobileImageIdentifier = $input->creative()->mobileImageIdentifier();
        foreach ([(string) $desktopImageIdentifier => $desktopImageIdentifier, (string) $mobileImageIdentifier => $mobileImageIdentifier] as $imageIdentifier) {
            $image = $this->imageRepository->findById($imageIdentifier);
            if ($image === null || (string) $image->accountIdentifier() !== (string) $input->accountIdentifier()) {
                throw new ImageNotFoundException();
            }
        }
        if (! $this->wikiExistenceService->exists($input->wikiIdentifier())) {
            throw new WikiNotFoundException();
        }
        $input->terms()->period()->ensureStartIsNotInPast(new DateTimeImmutable());
        $advertisement = $this->advertisementFactory->create($input->accountIdentifier(), $input->wikiIdentifier(), $input->creative(), $input->terms());
        $this->advertisementRepository->save($advertisement);
        $output->setAdvertisement($advertisement);
    }
}

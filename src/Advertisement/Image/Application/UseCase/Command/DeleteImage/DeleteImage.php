<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Command\DeleteImage;

use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Application\Service\ImageStorageServiceInterface;
use Source\Advertisement\Image\Domain\Exception\ImageInUseException;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

readonly class DeleteImage implements DeleteImageInterface
{
    public function __construct(
        private ImageRepositoryInterface $imageRepository,
        private ImageStorageServiceInterface $imageStorageService,
        private PrincipalRepositoryInterface $principalRepository,
        private PolicyEvaluatorInterface $policyEvaluator,
        private AccountMembershipServiceInterface $accountMembershipService,
    ) {
    }

    /**
     * @throws UnauthorizedException
     * @throws ImageNotFoundException
     * @throws ImageInUseException
     */
    public function process(DeleteImageInputPort $input): void
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if ($principal === null || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier()) || ! $this->policyEvaluator->evaluate($principal, Action::IMAGE_DELETE, new Resource(ResourceType::IMAGE, $input->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $image = $this->imageRepository->findById($input->imageIdentifier());
        if ($image === null || (string) $image->accountIdentifier() !== (string) $input->accountIdentifier()) {
            throw new ImageNotFoundException();
        }
        if ($this->imageRepository->isReferenced($image)) {
            throw new ImageInUseException();
        }
        $this->imageRepository->delete($image);
        $this->imageStorageService->delete($image->imagePath());
    }
}

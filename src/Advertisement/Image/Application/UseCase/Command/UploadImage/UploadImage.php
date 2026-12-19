<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Application\UseCase\Command\UploadImage;

use DateTimeImmutable;
use Source\Advertisement\Image\Application\Service\ImageStorageServiceInterface;
use Source\Advertisement\Image\Domain\Factory\ImageFactoryInterface;
use Source\Advertisement\Image\Domain\Repository\ImageRepositoryInterface;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Application\Exception\InvalidBase64ImageException;
use Throwable;

readonly class UploadImage implements UploadImageInterface
{
    public function __construct(
        private ImageStorageServiceInterface $imageStorageService,
        private ImageFactoryInterface $imageFactory,
        private ImageRepositoryInterface $imageRepository,
        private PrincipalRepositoryInterface $principalRepository,
        private PolicyEvaluatorInterface $policyEvaluator,
        private AccountMembershipServiceInterface $accountMembershipService,
    ) {
    }

    /** @throws UnauthorizedException
     * @throws InvalidBase64ImageException */
    public function process(UploadImageInputPort $input, UploadImageOutputPort $output): void
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if ($principal === null || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier()) || ! $this->policyEvaluator->evaluate($principal, Action::IMAGE_UPLOAD, new Resource(ResourceType::IMAGE, $input->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $path = $this->imageStorageService->upload($input->base64EncodedImage());

        try {
            $image = $this->imageFactory->create($input->accountIdentifier(), $path, $input->principalIdentifier(), new DateTimeImmutable());
            $this->imageRepository->save($image);
        } catch (Throwable $exception) {
            $this->imageStorageService->delete($path);

            throw $exception;
        }
        $output->setImage($image);
    }
}

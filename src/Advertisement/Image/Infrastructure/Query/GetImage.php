<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Infrastructure\Query;

use Application\Models\Advertisement\Image as ImageModel;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Application\Service\ImageStorageServiceInterface;
use Source\Advertisement\Image\Application\UseCase\Query\GetImage\GetImageInputPort;
use Source\Advertisement\Image\Application\UseCase\Query\GetImage\GetImageInterface;
use Source\Advertisement\Image\Application\UseCase\Query\ImageContentReadModel;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\ValueObject\ImagePath;

readonly class GetImage implements GetImageInterface
{
    public function __construct(
        private PrincipalRepositoryInterface $principalRepository,
        private PolicyEvaluatorInterface $policyEvaluator,
        private AccountMembershipServiceInterface $accountMembershipService,
        private ImageStorageServiceInterface $imageStorageService,
    ) {
    }

    /** @throws UnauthorizedException
     * @throws ImageNotFoundException */
    public function process(GetImageInputPort $input): ImageContentReadModel
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if ($principal === null || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier()) || ! $this->policyEvaluator->evaluate($principal, Action::IMAGE_READ, new Resource(ResourceType::IMAGE, $input->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        $image = ImageModel::query()->where('account_id', (string) $input->accountIdentifier())->find((string) $input->imageIdentifier());
        if ($image === null) {
            throw new ImageNotFoundException();
        }

        return new ImageContentReadModel($this->imageStorageService->read(new ImagePath($image->image_path)));
    }
}

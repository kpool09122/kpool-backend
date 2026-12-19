<?php

declare(strict_types=1);

namespace Source\Advertisement\Image\Infrastructure\Query;

use Application\Models\Advertisement\Image as ImageModel;
use InvalidArgumentException;
use Source\Advertisement\Image\Application\UseCase\Query\ImagePageReadModel;
use Source\Advertisement\Image\Application\UseCase\Query\ImageReadModel;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInputPort;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInterface;
use Source\Advertisement\Principal\Application\Service\AccountMembershipServiceInterface;
use Source\Advertisement\Principal\Domain\Repository\PrincipalRepositoryInterface;
use Source\Advertisement\Principal\Domain\Service\PolicyEvaluatorInterface;
use Source\Advertisement\Principal\Domain\ValueObject\Action;
use Source\Advertisement\Principal\Domain\ValueObject\Resource;
use Source\Advertisement\Principal\Domain\ValueObject\ResourceType;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;

readonly class ListImages implements ListImagesInterface
{
    public function __construct(
        private PrincipalRepositoryInterface $principalRepository,
        private PolicyEvaluatorInterface $policyEvaluator,
        private AccountMembershipServiceInterface $accountMembershipService,
    ) {
    }

    /** @throws UnauthorizedException */
    public function process(ListImagesInputPort $input): ImagePageReadModel
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if ($principal === null || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier()) || ! $this->policyEvaluator->evaluate($principal, Action::IMAGE_READ, new Resource(ResourceType::IMAGE, $input->accountIdentifier()))) {
            throw new UnauthorizedException();
        }
        if ($input->page() < 1 || $input->perPage() < 1 || $input->perPage() > 100) {
            throw new InvalidArgumentException('Invalid image pagination.');
        }
        $page = ImageModel::query()->where('account_id', (string) $input->accountIdentifier())
            ->orderByDesc('uploaded_at')->orderByDesc('id')->paginate($input->perPage(), ['id', 'uploaded_at'], 'page', $input->page());

        return new ImagePageReadModel(array_map(static fn (ImageModel $image): ImageReadModel => new ImageReadModel($image->id, $image->uploaded_at->format(DATE_ATOM)), $page->items()), $page->currentPage(), $page->lastPage(), $page->total(), $page->perPage());
    }
}

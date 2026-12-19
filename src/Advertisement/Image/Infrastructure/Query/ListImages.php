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

    /**
     * @throws UnauthorizedException
     * @throws InvalidArgumentException
     */
    public function process(ListImagesInputPort $input): ImagePageReadModel
    {
        $principal = $this->principalRepository->findById($input->principalIdentifier());
        if (
            $principal === null
            || ! $this->accountMembershipService->belongsToActiveAccount($principal->identityIdentifier(), $input->accountIdentifier())
            || ! $this->policyEvaluator->evaluate($principal, Action::IMAGE_READ, new Resource(ResourceType::IMAGE, $input->accountIdentifier()))
        ) {
            throw new UnauthorizedException();
        }

        if ($input->perPage() < 1 || $input->perPage() > 100) {
            throw new InvalidArgumentException('Invalid image page size.');
        }

        $page = ImageModel::query()
            ->where('account_id', (string) $input->accountIdentifier())
            ->orderByDesc('uploaded_at')
            ->orderByDesc('id')
            ->cursorPaginate(
                perPage: $input->perPage(),
                columns: ['id', 'uploaded_at'],
                cursor: $input->cursor(),
            );

        return new ImagePageReadModel(
            images: array_map(
                static fn (ImageModel $image): ImageReadModel => new ImageReadModel($image->id, $image->uploaded_at->format(DATE_ATOM)),
                array_values($page->items()),
            ),
            nextCursor: $page->nextCursor()?->encode(),
        );
    }
}

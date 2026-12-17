<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Principal\Query\ListMembers;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Illuminate\Http\JsonResponse;
use Psr\Log\LoggerInterface;
use Source\Advertisement\Principal\Application\UseCase\Query\ListMembers\ListMembersInput;
use Source\Advertisement\Principal\Application\UseCase\Query\ListMembers\ListMembersInterface;
use Source\Advertisement\Principal\Application\UseCase\Query\PrincipalGroupMemberReadModel;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class ListMembersAction
{
    public function __construct(
        private ListMembersInterface $listMembers,
        private AccountContext $accountContext,
        private AdvertisementContext $advertisementContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(): JsonResponse
    {
        try {
            try {
                $result = $this->listMembers->process(new ListMembersInput(
                    $this->accountContext->principal()->accountIdentifier(),
                    $this->advertisementContext->principalIdentifier,
                ));
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            }
        } catch (ForbiddenHttpException $e) {
            $this->logger->error((string) $e);

            return response()->json($e->toProblemDetails(), $e->getHttpStatus());
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }

        return response()->json(['members' => array_map(static fn (PrincipalGroupMemberReadModel $row): array => $row->toArray(), $result)], Response::HTTP_OK);
    }
}

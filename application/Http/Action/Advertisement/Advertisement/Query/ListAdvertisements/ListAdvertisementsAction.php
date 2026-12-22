<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Advertisement\Query\ListAdvertisements;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\UnprocessableEntityHttpException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInput;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Query\ListAdvertisements\ListAdvertisementsOutput;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Throwable;

readonly class ListAdvertisementsAction
{
    public function __construct(
        private ListAdvertisementsInterface $listAdvertisements,
        private AccountContext $accountContext,
        private AdvertisementContext $advertisementContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(ListAdvertisementsRequest $request): JsonResponse
    {
        try {
            try {
                $input = new ListAdvertisementsInput(
                    accountIdentifier: $this->accountContext->principal()->accountIdentifier(),
                    principalIdentifier: $this->advertisementContext->principalIdentifier,
                    cursor: $request->cursor(),
                    perPage: $request->perPage(),
                );
                $output = new ListAdvertisementsOutput();
                $this->listAdvertisements->process($input, $output);
            } catch (InvalidArgumentException $e) {
                throw new UnprocessableEntityHttpException(detail: error_message('invalid_advertisement_list_query', $this->actorContext->language->value), previous: $e);
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            }
        } catch (ForbiddenHttpException|UnprocessableEntityHttpException $e) {
            $this->logger->error((string) $e);

            return response()->json($e->toProblemDetails(), $e->getHttpStatus());
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }

        return response()->json($output->toArray());
    }
}

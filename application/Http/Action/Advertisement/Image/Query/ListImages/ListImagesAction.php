<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Image\Query\ListImages;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Illuminate\Http\JsonResponse;
use Psr\Log\LoggerInterface;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInput;
use Source\Advertisement\Image\Application\UseCase\Query\ListImages\ListImagesInterface;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Throwable;

readonly class ListImagesAction
{
    public function __construct(
        private ListImagesInterface $listImages,
        private AccountContext $accountContext,
        private AdvertisementContext $advertisementContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(ListImagesRequest $request): JsonResponse
    {
        try {
            try {
                $result = $this->listImages->process(new ListImagesInput($this->accountContext->principal()->accountIdentifier(), $this->advertisementContext->principalIdentifier, $request->pageNumber(), $request->perPage()));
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

        return response()->json($result->toArray());
    }
}

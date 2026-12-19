<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Image\Query\ListImages;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\UnprocessableEntityHttpException;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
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
                $result = $this->listImages->process(new ListImagesInput(
                    accountIdentifier: $this->accountContext->principal()->accountIdentifier(),
                    principalIdentifier: $this->advertisementContext->principalIdentifier,
                    cursor: $request->cursor(),
                    perPage: $request->perPage(),
                ));
            } catch (InvalidArgumentException $e) {
                throw new UnprocessableEntityHttpException(detail: error_message('invalid_advertisement_image_list_query', $this->actorContext->language->value), previous: $e);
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

        return response()->json($result->toArray());
    }
}

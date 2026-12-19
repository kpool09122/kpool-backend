<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Image\Query\GetImagePreview;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\NotFoundHttpException;
use Application\Http\Exceptions\UnprocessableEntityHttpException;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Application\UseCase\Query\GetImagePreview\GetImagePreviewInput;
use Source\Advertisement\Image\Application\UseCase\Query\GetImagePreview\GetImagePreviewInterface;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class GetImagePreviewAction
{
    public function __construct(
        private GetImagePreviewInterface $getImagePreview,
        private AccountContext $accountContext,
        private AdvertisementContext $advertisementContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(string $imageIdentifier): Response
    {
        try {
            try {
                $bytes = $this->getImagePreview->process(new GetImagePreviewInput($this->accountContext->principal()->accountIdentifier(), $this->advertisementContext->principalIdentifier, new ImageIdentifier($imageIdentifier)));
            } catch (ImageNotFoundException $e) {
                throw new NotFoundHttpException(detail: error_message('advertisement_image_not_found', $this->actorContext->language->value), previous: $e);
            } catch (InvalidArgumentException $e) {
                throw new UnprocessableEntityHttpException(detail: error_message('invalid_advertisement_image_identifier', $this->actorContext->language->value), previous: $e);
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            }
        } catch (ForbiddenHttpException|NotFoundHttpException|UnprocessableEntityHttpException $e) {
            $this->logger->error((string) $e);

            return response()->json($e->toProblemDetails(), $e->getHttpStatus());
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }

        return response($bytes->bytes, 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}

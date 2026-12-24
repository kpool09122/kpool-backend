<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Image\Command\DeleteImage;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Exceptions\ConflictHttpException;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\NotFoundHttpException;
use Application\Http\Exceptions\UnprocessableEntityHttpException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Application\UseCase\Command\DeleteImage\DeleteImageInput;
use Source\Advertisement\Image\Application\UseCase\Command\DeleteImage\DeleteImageInterface;
use Source\Advertisement\Image\Domain\Exception\ImageInUseException;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class DeleteImageAction
{
    public function __construct(
        private DeleteImageInterface $deleteImage,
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
                $input = new DeleteImageInput($this->accountContext->principal()->accountIdentifier(), $this->advertisementContext->principalIdentifier, new ImageIdentifier($imageIdentifier));
                DB::transaction(fn () => $this->deleteImage->process($input));
            } catch (ImageInUseException $e) {
                throw new ConflictHttpException(detail: error_message('advertisement_image_in_use', $this->actorContext->language->value), previous: $e);
            } catch (ImageNotFoundException $e) {
                throw new NotFoundHttpException(detail: error_message('advertisement_image_not_found', $this->actorContext->language->value), previous: $e);
            } catch (InvalidArgumentException $e) {
                throw new UnprocessableEntityHttpException(detail: error_message('invalid_advertisement_image_identifier', $this->actorContext->language->value), previous: $e);
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            }
        } catch (ConflictHttpException|ForbiddenHttpException|NotFoundHttpException|UnprocessableEntityHttpException $e) {
            $this->logger->error((string) $e);

            return response()->json($e->toProblemDetails(), $e->getHttpStatus());
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }

        return response()->noContent();
    }
}

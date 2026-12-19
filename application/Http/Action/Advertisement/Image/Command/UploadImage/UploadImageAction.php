<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Image\Command\UploadImage;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\UnprocessableEntityHttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;
use Source\Advertisement\Image\Application\Service\ImageStorageServiceInterface;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInput;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageInterface;
use Source\Advertisement\Image\Application\UseCase\Command\UploadImage\UploadImageOutput;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Application\Exception\InvalidBase64ImageException;
use Throwable;

readonly class UploadImageAction
{
    public function __construct(
        private UploadImageInterface $uploadImage,
        private AccountContext $accountContext,
        private AdvertisementContext $advertisementContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
        private ImageStorageServiceInterface $imageStorageService,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(UploadImageRequest $request): JsonResponse
    {
        try {
            try {
                $output = new UploadImageOutput();

                try {
                    DB::transaction(fn () => $this->uploadImage->process(new UploadImageInput($this->accountContext->principal()->accountIdentifier(), $this->advertisementContext->principalIdentifier, $request->base64EncodedImage()), $output));
                } catch (Throwable $exception) {
                    $image = $output->image();
                    if ($image !== null) {
                        $this->imageStorageService->delete($image->imagePath());
                    }

                    throw $exception;
                }
            } catch (InvalidBase64ImageException $e) {
                throw new UnprocessableEntityHttpException(detail: error_message('invalid_base64_image', $this->actorContext->language->value), previous: $e);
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

        return response()->json($output->toArray(), 201);
    }
}

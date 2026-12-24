<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Advertisement\Command\UpdateAdvertisement;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Exceptions\ConflictHttpException;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\NotFoundHttpException;
use Application\Http\Exceptions\UnprocessableEntityHttpException;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisementInput;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisementInterface;
use Source\Advertisement\Advertisement\Application\UseCase\Command\UpdateAdvertisement\UpdateAdvertisementOutput;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementUpdateUnavailableException;
use Source\Advertisement\Advertisement\Domain\Exception\InvalidAdvertisementInputException;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementTerms;
use Source\Advertisement\Advertisement\Domain\ValueObject\ContractPeriod;
use Source\Advertisement\Advertisement\Domain\ValueObject\Creative;
use Source\Advertisement\Advertisement\Domain\ValueObject\DestinationUrl;
use Source\Advertisement\Image\Application\Exception\ImageNotFoundException;
use Source\Advertisement\Image\Domain\ValueObject\ImageIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Source\Shared\Domain\ValueObject\Currency;
use Source\Shared\Domain\ValueObject\Money;
use Throwable;

readonly class UpdateAdvertisementAction
{
    public function __construct(
        private UpdateAdvertisementInterface $updateAdvertisement,
        private AccountContext $accountContext,
        private AdvertisementContext $advertisementContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(UpdateAdvertisementRequest $request): JsonResponse
    {
        try {
            try {
                $utc = new DateTimeZone('UTC');
                $input = new UpdateAdvertisementInput(
                    $this->accountContext->principal()->accountIdentifier(),
                    $this->advertisementContext->principalIdentifier,
                    new AdvertisementIdentifier($request->advertisementIdentifier()),
                    new Creative(
                        new ImageIdentifier($request->imageIdentifier()),
                        new DestinationUrl($request->destinationUrl()),
                        new ImageIdentifier($request->mobileImageIdentifier()),
                    ),
                    new AdvertisementTerms(
                        new Money($request->cpc(), Currency::USD),
                        new ContractPeriod((new DateTimeImmutable($request->startsAt()))->setTimezone($utc), (new DateTimeImmutable($request->endsAt()))->setTimezone($utc)),
                        new Money($request->budget(), Currency::USD),
                        $request->autoRenew(),
                    ),
                );
                $output = new UpdateAdvertisementOutput();
                DB::transaction(fn () => $this->updateAdvertisement->process($input, $output));
            } catch (AdvertisementNotFoundException $e) {
                throw new NotFoundHttpException(detail: error_message('advertisement_not_found', $this->actorContext->language->value), previous: $e);
            } catch (ImageNotFoundException $e) {
                throw new NotFoundHttpException(detail: error_message('advertisement_image_not_found', $this->actorContext->language->value), previous: $e);
            } catch (AdvertisementUpdateUnavailableException $e) {
                throw new ConflictHttpException(detail: error_message('advertisement_update_unavailable', $this->actorContext->language->value), previous: $e);
            } catch (InvalidAdvertisementInputException $e) {
                throw new UnprocessableEntityHttpException(detail: error_message('advertisement_input_' . $e->violation->value, $this->actorContext->language->value), previous: $e);
            } catch (InvalidArgumentException $e) {
                throw new UnprocessableEntityHttpException(detail: error_message('invalid_advertisement', $this->actorContext->language->value), previous: $e);
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            }
        } catch (ForbiddenHttpException|NotFoundHttpException|ConflictHttpException|UnprocessableEntityHttpException $e) {
            $this->logger->error((string) $e);

            return response()->json($e->toProblemDetails(), $e->getHttpStatus());
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }

        return response()->json($output->toArray());
    }
}

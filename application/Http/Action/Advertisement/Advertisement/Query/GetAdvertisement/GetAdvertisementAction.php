<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Advertisement\Query\GetAdvertisement;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Exceptions\ForbiddenHttpException;
use Application\Http\Exceptions\InternalServerErrorHttpException;
use Application\Http\Exceptions\NotFoundHttpException;
use Illuminate\Http\JsonResponse;
use Psr\Log\LoggerInterface;
use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement\GetAdvertisementInput;
use Source\Advertisement\Advertisement\Application\UseCase\Query\GetAdvertisement\GetAdvertisementInterface;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Throwable;

readonly class GetAdvertisementAction
{
    public function __construct(
        private GetAdvertisementInterface $getAdvertisement,
        private AccountContext $accountContext,
        private AdvertisementContext $advertisementContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(GetAdvertisementRequest $request): JsonResponse
    {
        try {
            try {
                $advertisement = $this->getAdvertisement->process(new GetAdvertisementInput(
                    $this->accountContext->principal()->accountIdentifier(),
                    $this->advertisementContext->principalIdentifier,
                    new AdvertisementIdentifier($request->advertisementIdentifier()),
                ));
            } catch (AdvertisementNotFoundException $e) {
                throw new NotFoundHttpException(detail: error_message('advertisement_not_found', $this->actorContext->language->value), previous: $e);
            } catch (UnauthorizedException $e) {
                throw new ForbiddenHttpException(detail: error_message('unauthorized', $this->actorContext->language->value), previous: $e);
            }
        } catch (ForbiddenHttpException|NotFoundHttpException $e) {
            $this->logger->error((string) $e);

            return response()->json($e->toProblemDetails(), $e->getHttpStatus());
        } catch (Throwable $e) {
            $this->logger->error((string) $e);

            throw new InternalServerErrorHttpException(previous: $e);
        }

        return response()->json($advertisement->toArray());
    }
}

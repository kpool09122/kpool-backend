<?php

declare(strict_types=1);

namespace Application\Http\Action\Advertisement\Advertisement\Command\DeleteAdvertisement;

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
use Source\Advertisement\Advertisement\Application\Exception\AdvertisementNotFoundException;
use Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement\DeleteAdvertisementInput;
use Source\Advertisement\Advertisement\Application\UseCase\Command\DeleteAdvertisement\DeleteAdvertisementInterface;
use Source\Advertisement\Advertisement\Domain\Exception\AdvertisementDeletionUnavailableException;
use Source\Advertisement\Advertisement\Domain\ValueObject\AdvertisementIdentifier;
use Source\Advertisement\Shared\Domain\Exception\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class DeleteAdvertisementAction
{
    public function __construct(
        private DeleteAdvertisementInterface $deleteAdvertisement,
        private AccountContext $accountContext,
        private AdvertisementContext $advertisementContext,
        private ActorContext $actorContext,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws InternalServerErrorHttpException */
    public function __invoke(DeleteAdvertisementRequest $request): Response
    {
        try {
            try {
                $input = new DeleteAdvertisementInput(
                    $this->accountContext->principal()->accountIdentifier(),
                    $this->advertisementContext->principalIdentifier,
                    new AdvertisementIdentifier($request->advertisementIdentifier()),
                );
                DB::transaction(fn () => $this->deleteAdvertisement->process($input));
            } catch (AdvertisementDeletionUnavailableException $e) {
                throw new ConflictHttpException(detail: error_message('advertisement_deletion_unavailable', $this->actorContext->language->value), previous: $e);
            } catch (AdvertisementNotFoundException $e) {
                throw new NotFoundHttpException(detail: error_message('advertisement_not_found', $this->actorContext->language->value), previous: $e);
            } catch (InvalidArgumentException $e) {
                throw new UnprocessableEntityHttpException(detail: error_message('invalid_advertisement_identifier', $this->actorContext->language->value), previous: $e);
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

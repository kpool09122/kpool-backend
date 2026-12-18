<?php

declare(strict_types=1);

namespace Application\Http\Middleware;

use Application\Http\Context\AccountContext;
use Application\Http\Context\ActorContext;
use Application\Http\Context\AdvertisementContext;
use Application\Http\Context\AdvertisementPrincipalResolver;
use Application\Http\Exceptions\NotFoundHttpException;
use Closure;
use Illuminate\Http\Request;
use Source\Advertisement\Shared\Domain\Exception\PrincipalNotFoundException;
use Symfony\Component\HttpFoundation\Response;

readonly class ResolveAdvertisementContext
{
    public function __construct(private AdvertisementPrincipalResolver $advertisementPrincipalResolver)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $context = new AdvertisementContext($this->advertisementPrincipalResolver->resolve(app(AccountContext::class)));
        } catch (PrincipalNotFoundException $e) {
            throw new NotFoundHttpException(detail: error_message('principal_not_found', app(ActorContext::class)->language->value), previous: $e);
        }
        app()->instance(AdvertisementContext::class, $context);

        return $next($request);
    }
}

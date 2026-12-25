<?php

declare(strict_types=1);

namespace Tests\Http\Middleware;

use Application\Http\Exceptions\UnauthorizedHttpException;
use Application\Http\Middleware\EnforceApiRateLimit;
use Application\Http\Middleware\EnsureAccountActive;
use Application\Http\Middleware\EnsureAuthenticated;
use Application\Http\Middleware\EnsurePrincipalActive;
use Application\Http\Middleware\PreventRequestForgery;
use Application\Http\Middleware\ResolveAccountContext;
use Application\Http\Middleware\ResolveActorContext;
use Application\Http\Middleware\ResolveAdvertisementContext;
use Application\Http\Middleware\ResolveAnalyzeContext;
use Application\Http\Middleware\ResolveWikiContext;
use Application\Http\Middleware\StartApplicationSession;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route as RouteFacade;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Source\Identity\Domain\Service\AuthServiceInterface;
use Tests\TestCase;

class AuthenticatedRouteProtectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $router = $this->app()['router'];
        $router->middlewareGroup('auth.api', [
            EnsureAuthenticated::class,
        ]);
        $router->aliasMiddleware('account.active', EnsureAccountActive::class);
        $router->aliasMiddleware('principal.active', EnsurePrincipalActive::class);
        $router->aliasMiddleware('resolve.actor', ResolveActorContext::class);
        $router->aliasMiddleware('resolve.analyze', ResolveAnalyzeContext::class);
        $router->aliasMiddleware('resolve.advertisement', ResolveAdvertisementContext::class);
        $router->aliasMiddleware('resolve.account', ResolveAccountContext::class);
        $router->aliasMiddleware('resolve.wiki', ResolveWikiContext::class);
        $router->aliasMiddleware('rate-limit', EnforceApiRateLimit::class);
        $router->middlewareGroup('session', [EncryptCookies::class, StartApplicationSession::class, PreventRequestForgery::class]);

        $routePath = static fn (string $file): string => __DIR__ . '/../../../routes/v1/' . $file;

        RouteFacade::middleware(['api', 'session'])
            ->prefix('api/v1/identity')
            ->group($routePath('identity_api.php'));
        RouteFacade::middleware(['api', 'session'])
            ->prefix('api/v1/monetization')
            ->group($routePath('monetization_api.php'));
        RouteFacade::middleware(['api', 'session'])
            ->prefix('api/v1/account')
            ->group($routePath('account_api.php'));
        RouteFacade::middleware(['api', 'session'])
            ->prefix('api/v1/site-management')
            ->group($routePath('site_management_api.php'));
        RouteFacade::middleware(['api', 'session'])
            ->prefix('api/v1/wiki')
            ->group($routePath('wiki_api.php'));
        RouteFacade::middleware(['api', 'session'])
            ->prefix('api/v1/site-management')
            ->group($routePath('site_management_api.php'));
        RouteFacade::middleware(['api', 'session'])->prefix('api/v1/analyze')->group($routePath('analyze_api.php'));
        RouteFacade::middleware(['api', 'session'])->prefix('api/v1/advertisement')->group($routePath('advertisement_api.php'));
        RouteFacade::prefix('webhook')
            ->group(__DIR__ . '/../../../routes/webhook.php');
    }

    public function testAdvertisementRoutesRequireAuthenticationAndActivationIsNotASnapshotGate(): void
    {
        $routes = array_values(array_filter(RouteFacade::getRoutes()->getRoutes(), static fn (Route $route): bool => str_starts_with($route->uri(), 'api/v1/advertisement/')));
        self::assertCount(14, $routes);
        foreach ($routes as $route) {
            foreach (['auth.api', 'resolve.actor', 'resolve.account'] as $middleware) {
                self::assertContains($middleware, $route->gatherMiddleware());
            }
        }
        foreach ([['DELETE', '/api/v1/advertisement/advertisements/00000000-0000-7000-8000-000000000001'], ['PATCH', '/api/v1/advertisement/advertisements/00000000-0000-7000-8000-000000000001'], ['GET', '/api/v1/advertisement/advertisements/00000000-0000-7000-8000-000000000001'], ['GET', '/api/v1/advertisement/advertisements'], ['POST', '/api/v1/advertisement/advertisements'], ['GET', '/api/v1/advertisement/principal-groups'], ['GET', '/api/v1/advertisement/members'], ['PATCH', '/api/v1/advertisement/principal-groups/members'], ['POST', '/api/v1/advertisement/images'], ['DELETE', '/api/v1/advertisement/images/00000000-0000-7000-8000-000000000001'], ['GET', '/api/v1/advertisement/images'], ['GET', '/api/v1/advertisement/images/00000000-0000-7000-8000-000000000001']] as [$method, $path]) {
            $route = $this->routeFor($method, $path);
            self::assertSame(['api', 'session', 'auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'resolve.advertisement', $method === 'GET' ? 'rate-limit:screen,query' : 'rate-limit:screen,command'], $route->gatherMiddleware());
            self::assertContains(ResolveAdvertisementContext::class, $this->app()->make('router')->gatherRouteMiddleware($route));
        }
        $snapshot = $this->routeFor('GET', '/api/v1/advertisement/principal/me');
        self::assertSame(['api', 'session', 'auth.api', 'resolve.actor', 'resolve.account', 'rate-limit:screen,query'], $snapshot->gatherMiddleware());
        $activation = $this->routeFor('POST', '/api/v1/advertisement/activation');
        self::assertSame(['api', 'session', 'auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'rate-limit:screen,command'], $activation->gatherMiddleware());
    }

    public function testAllSnapshotChangeRoutesHaveAuthenticationContextAndCorrectRateLimit(): void
    {
        $routes = array_values(array_filter(RouteFacade::getRoutes()->getRoutes(), static fn (Route $route): bool => str_starts_with($route->uri(), 'api/v1/account/') && str_contains($route->uri(), 'snapshot-change-requests')));
        self::assertCount(7, $routes);
        foreach ($routes as $route) {
            foreach (['auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', in_array('GET', $route->methods(), true) ? 'rate-limit:screen,query' : 'rate-limit:screen,command'] as $middleware) {
                self::assertContains($middleware, $route->gatherMiddleware());
            }
        }
    }

    public function testMonetizationAuthorizationCardAndBankRoutesAreProtectedAndOtherBusinessRoutesRemainDisabled(): void
    {
        $routes = array_values(array_filter(RouteFacade::getRoutes()->getRoutes(), static fn (Route $route): bool => str_starts_with($route->uri(), 'api/v1/monetization/')));
        self::assertCount(14, $routes);
        foreach ($routes as $route) {
            foreach (['auth.api', 'resolve.actor', 'resolve.account'] as $middleware) {
                self::assertContains($middleware, $route->gatherMiddleware());
            }
            if (str_starts_with($route->uri(), 'api/v1/monetization/payment-methods') || str_starts_with($route->uri(), 'api/v1/monetization/bank-accounts/') || in_array($route->uri(), ['api/v1/monetization/principal-groups', 'api/v1/monetization/members', 'api/v1/monetization/principal-groups/members', 'api/v1/monetization/bank-accounts', 'api/v1/monetization/prepaid-top-ups'], true)) {
                foreach (['account.active', 'principal.active', 'resolve.monetization', in_array('GET', $route->methods(), true) ? 'rate-limit:screen,query' : 'rate-limit:screen,command'] as $middleware) {
                    self::assertContains($middleware, $route->gatherMiddleware());
                }
            } else {
                self::assertNotContains('resolve.monetization', $route->gatherMiddleware());
            }
        }
        $topUp = $this->routeFor('POST', '/api/v1/monetization/prepaid-top-ups');
        self::assertSame(['POST'], $topUp->methods());
        self::assertSame(['api', 'session', 'auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'resolve.monetization', 'rate-limit:screen,command'], $topUp->gatherMiddleware());
        $banks = $this->routeFor('GET', '/api/v1/monetization/bank-accounts');
        self::assertSame(['GET', 'HEAD'], $banks->methods());
        self::assertSame(['api', 'session', 'auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'resolve.monetization', 'rate-limit:screen,query'], $banks->gatherMiddleware());
        $snapshot = $this->routeFor('GET', '/api/v1/monetization/principal/me');
        self::assertSame(['api', 'session', 'auth.api', 'resolve.actor', 'resolve.account', 'rate-limit:screen,query'], $snapshot->gatherMiddleware());
        $enrollment = $this->routeFor('POST', '/api/v1/monetization/activation');
        self::assertSame(['api', 'session', 'auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'rate-limit:screen,command'], $enrollment->gatherMiddleware());
    }

    public function testAnalyzeRoutesAreProtectedAndEnrollmentDoesNotRequirePriorActivation(): void
    {
        $routes = array_filter(RouteFacade::getRoutes()->getRoutes(), static fn (Route $route): bool => str_starts_with($route->uri(), 'api/v1/analyze/'));
        self::assertNotEmpty($routes);
        foreach ($routes as $route) {
            foreach (['auth.api', 'resolve.actor', 'resolve.account'] as $middleware) {
                self::assertContains($middleware, $route->gatherMiddleware());
            }
        }
        $snapshot = $this->routeFor('GET', '/api/v1/analyze/principal/me');
        self::assertSame(['api', 'session', 'auth.api', 'resolve.actor', 'resolve.account', 'rate-limit:screen,query'], $snapshot->gatherMiddleware());
        $enrollment = $this->routeFor('POST', '/api/v1/analyze/principals');
        self::assertContains('account.active', $enrollment->gatherMiddleware());
        self::assertContains('principal.active', $enrollment->gatherMiddleware());
        self::assertContains('rate-limit:screen,command', $enrollment->gatherMiddleware());
        self::assertNotContains('resolve.analyze', $enrollment->gatherMiddleware());
        foreach (['/api/v1/analyze/app/daily-summary', '/api/v1/analyze/wiki/daily-summary', '/api/v1/analyze/wiki/traffic'] as $path) {
            $report = $this->routeFor('GET', $path);
            self::assertSame(['api', 'session', 'auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account', 'resolve.analyze', 'rate-limit:screen,query'], $report->gatherMiddleware());
            self::assertContains(ResolveAnalyzeContext::class, $this->app()->make('router')->gatherRouteMiddleware($report));
        }
    }

    public function testOAuthConsentRoutesRequireAuthenticationAndActorContext(): void
    {
        $routes = array_values(array_filter(RouteFacade::getRoutes()->getRoutes(), static fn (Route $route): bool => str_starts_with($route->uri(), 'api/v1/identity/oauth/requests')));
        $this->assertCount(4, $routes);
        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('session', $middleware);
            $this->assertContains('auth.api', $middleware);
            $this->assertContains('resolve.actor', $middleware);
            $this->assertNotContains('account.active', $middleware);
            $this->assertNotContains('principal.active', $middleware);
            $this->assertNotContains('resolve.account', $middleware);
        }
    }

    public function testSessionApisShareCsrfProtection(): void
    {
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $this->assertContains(PreventRequestForgery::class, $this->app()->make('router')->gatherRouteMiddleware($route), $route->uri());
            $this->assertContains(EncryptCookies::class, $this->app()->make('router')->gatherRouteMiddleware($route), $route->uri());
        }
    }

    public function testAuthApiMiddlewareGroupOnlyChecksAuthentication(): void
    {
        $groups = $this->app()['router']->getMiddlewareGroups();

        $this->assertSame([
            EnsureAuthenticated::class,
        ], $groups['auth.api']);
    }

    public function testIdentityOperationsRequireAuthenticationWithoutAccountOrPrincipalStatusGates(): void
    {
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/identity/')
                || ! in_array('auth.api', $route->gatherMiddleware(), true)) {
                continue;
            }

            $middleware = $this->app()->make('router')->gatherRouteMiddleware($route);
            $this->assertContains(EnsureAuthenticated::class, $middleware, $route->uri());
            $this->assertContains(ResolveActorContext::class, $middleware, $route->uri());
            $this->assertNotContains(EnsureAccountActive::class, $middleware, $route->uri());
            $this->assertNotContains(EnsurePrincipalActive::class, $middleware, $route->uri());
        }
    }

    #[DataProvider('authenticatedRouteProvider')]
    public function testStatusChecksOnlyApplyToAccountDependentRoutes(string $method, string $uri): void
    {
        $middleware = $this->app()->make('router')->gatherRouteMiddleware($this->routeFor($method, $uri));
        $this->assertContains(EnsureAuthenticated::class, $middleware, $uri);
        if (str_starts_with($uri, '/api/v1/identity/') || $uri === '/api/v1/wiki/principal/me') {
            $this->assertNotContains(EnsureAccountActive::class, $middleware, $uri);
            $this->assertNotContains(EnsurePrincipalActive::class, $middleware, $uri);
        } elseif ($uri === '/api/v1/account/accounts/setup') {
            $this->assertNotContains(EnsureAccountActive::class, $middleware, $uri);
            $this->assertContains(EnsurePrincipalActive::class, $middleware, $uri);
        } else {
            $this->assertContains(EnsureAccountActive::class, $middleware, $uri);
            $this->assertContains(EnsurePrincipalActive::class, $middleware, $uri);
        }
    }

    public function testWikiStatusSnapshotRequiresAuthenticationWithoutStatusChecks(): void
    {
        $middleware = $this->app()->make('router')->gatherRouteMiddleware($this->routeFor('GET', '/api/v1/wiki/principal/me'));
        $this->assertContains(EnsureAuthenticated::class, $middleware);
        $this->assertContains(ResolveAccountContext::class, $middleware);
        $this->assertNotContains(EnsureAccountActive::class, $middleware);
        $this->assertNotContains(EnsurePrincipalActive::class, $middleware);
    }

    public function testAccountSetupChecksExistingPrincipalWithoutRequiringActiveAccount(): void
    {
        $middleware = $this->app()->make('router')->gatherRouteMiddleware($this->routeFor('POST', '/api/v1/account/accounts/setup'));
        $this->assertContains(EnsureAuthenticated::class, $middleware);
        $this->assertContains(EnsurePrincipalActive::class, $middleware);
        $this->assertNotContains(EnsureAccountActive::class, $middleware);
    }

    #[DataProvider('authenticatedRouteProvider')]
    public function testAuthenticatedRoutesIncludeAuthApiMiddleware(string $method, string $uri): void
    {
        $this->assertContains('auth.api', $this->routeFor($method, $uri)->gatherMiddleware());
    }

    /**
     * @param array<int, string> $expectedContextMiddleware
     */
    #[DataProvider('contextAwareAuthenticatedRouteProvider')]
    public function testContextAwareAuthenticatedRoutesIncludeRequiredContextMiddleware(
        string $method,
        string $uri,
        array $expectedContextMiddleware,
    ): void {
        $middleware = $this->routeFor($method, $uri)->gatherMiddleware();

        foreach ($expectedContextMiddleware as $expectedMiddleware) {
            $this->assertContains($expectedMiddleware, $middleware);
        }
    }

    #[DataProvider('publicRouteProvider')]
    public function testPublicExceptionRoutesDoNotIncludeAuthApiMiddleware(string $method, string $uri): void
    {
        $this->assertNotContains('auth.api', $this->routeFor($method, $uri)->gatherMiddleware());
    }

    #[DataProvider('disabledRouteProvider')]
    public function testUnusedRoutesAreNotRegistered(string $method, string $uri): void
    {
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $this->assertFalse(
                $route->uri() === $uri && in_array($method, $route->methods(), true),
                sprintf('%s %s must not be registered.', $method, $uri),
            );
        }
    }

    public function testEnsureAuthenticatedMiddlewareRejectsUnauthenticatedRequests(): void
    {
        Auth::shouldReceive('check')->andReturn(false);

        $request = Request::create('/api/v1/wiki/principal/me', 'GET');
        $request->headers->set('Accept-Language', 'en');
        /** @var AuthServiceInterface $authService */
        $authService = Mockery::mock(AuthServiceInterface::class);
        $middleware = new EnsureAuthenticated($authService);

        $this->expectException(UnauthorizedHttpException::class);

        $middleware->handle($request, fn () => response('ok'));
    }

    public function testSiteManagementContactsRoutesAreRegistered(): void
    {
        foreach (['api/v1/site-management/contacts', 'api/v1/site-management/my/contact'] as $expectedUri) {
            foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
                if ($route->uri() === $expectedUri && in_array('GET', $route->methods(), true)) {
                    $this->assertContains('auth.api', $route->gatherMiddleware());
                    $this->assertContains('resolve.actor', $route->gatherMiddleware());

                    continue 2;
                }
            }

            $this->fail(sprintf('Expected GET route [%s] was not registered.', $expectedUri));
        }
    }

    public function testIdentityRoutesWithoutAuthApiMiddlewareMatchPublicRouteWhitelist(): void
    {
        $actualPublicIdentityRouteUris = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/identity/')) {
                continue;
            }

            if (! in_array('auth.api', $route->gatherMiddleware(), true)) {
                $actualPublicIdentityRouteUris[] = $route->uri();
            }
        }

        $actualPublicIdentityRouteUris = array_values(array_unique($actualPublicIdentityRouteUris));
        sort($actualPublicIdentityRouteUris);

        $expected = [
            'api/v1/identity/auth/csrf-token',
            'api/v1/identity/auth/passkeys/registration',
            'api/v1/identity/auth/passkeys/authentication',
            'api/v1/identity/auth/passkeys/authentication/options',
            'api/v1/identity/auth/passkeys/registration/options',
            'api/v1/identity/auth/passkeys/recovery',
            'api/v1/identity/auth/passkeys/recovery/email',
            'api/v1/identity/auth/passkeys/recovery/email/verification',
            'api/v1/identity/auth/passkeys/recovery/options',
            'api/v1/identity/auth/passkeys/recovery/social/{provider}/redirect',
            'api/v1/identity/auth/send-auth-code',
            'api/v1/identity/auth/social/link',
            'api/v1/identity/auth/social/link/email',
            'api/v1/identity/auth/social/link/email/verification',
            'api/v1/identity/auth/social/{provider}/callback',
            'api/v1/identity/auth/social/{provider}/redirect',
            'api/v1/identity/auth/verify-email',
        ];
        sort($expected);

        $this->assertSame($expected, $actualPublicIdentityRouteUris);
    }

    public function testSitemapRouteIsReadOnlyAndUsesPublicQueryRateLimit(): void
    {
        $route = $this->routeFor('GET', '/api/v1/wiki/sitemap/wikis');
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertNotContains('auth.api', $route->gatherMiddleware());
        $this->assertContains('rate-limit:screen,query', $route->gatherMiddleware());
    }

    public function testWikiRoutesWithoutAuthApiMiddlewareMatchPublicRouteWhitelist(): void
    {
        $actualPublicWikiRouteUris = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/wiki/')) {
                continue;
            }

            if (! in_array('auth.api', $route->gatherMiddleware(), true)) {
                $actualPublicWikiRouteUris[] = $route->uri();
            }
        }

        $actualPublicWikiRouteUris = array_values(array_unique($actualPublicWikiRouteUris));
        sort($actualPublicWikiRouteUris);

        $expectedPublicWikiRouteUris = self::publicWikiRouteUris();
        sort($expectedPublicWikiRouteUris);

        $this->assertSame($expectedPublicWikiRouteUris, $actualPublicWikiRouteUris);
    }

    public function testEveryApiRouteHasExactlyOneExplicitRateLimitClassificationAfterAuthenticationContext(): void
    {
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $rateLimits = array_values(array_filter(
                $middleware,
                static fn (mixed $name): bool => is_string($name) && str_starts_with($name, 'rate-limit:'),
            ));
            $this->assertCount(1, $rateLimits, $route->uri());

            $action = $route->getActionName();
            $operation = str_contains($action, '\\Query\\') ? 'query' : 'command';
            $this->assertSame('rate-limit:screen,' . $operation, $rateLimits[0], $route->uri());

            $rateLimitIndex = array_search($rateLimits[0], $middleware, true);
            foreach (['auth.api', 'account.active', 'principal.active', 'resolve.actor', 'resolve.account'] as $prerequisite) {
                $prerequisiteIndex = array_search($prerequisite, $middleware, true);
                if ($prerequisiteIndex !== false) {
                    $this->assertLessThan($rateLimitIndex, $prerequisiteIndex, $route->uri());
                }
            }
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function authenticatedRouteProvider(): array
    {
        return [
            // Identity: 認証開始系以外の操作は認証必須
            'identity: me' => ['GET', '/api/v1/identity/auth/me'],
            'identity: list passkeys' => ['GET', '/api/v1/identity/auth/passkeys'],
            'identity: logout' => ['POST', '/api/v1/identity/auth/logout'],
            'identity: add passkey options' => ['POST', '/api/v1/identity/auth/passkeys/addition/options'],
            'identity: add passkey' => ['POST', '/api/v1/identity/auth/passkeys/addition'],
            'identity: update passkey' => ['PATCH', '/api/v1/identity/auth/passkeys/00000000-0000-0000-0000-000000000001'],
            'identity: delete passkey' => ['DELETE', '/api/v1/identity/auth/passkeys/00000000-0000-0000-0000-000000000001'],
            'account: complete initial setup' => ['POST', '/api/v1/account/accounts/setup'],
            'account: switch account' => ['POST', '/api/v1/account/accounts/switch'],
            'identity: update me' => ['PATCH', '/api/v1/identity/identities/me'],

            // Account: signup 用の POST /accounts 以外は認証必須
            'account: get account' => ['GET', '/api/v1/account/accounts/00000000-0000-0000-0000-000000000001'],
            'account: update account' => ['PUT', '/api/v1/account/accounts/00000000-0000-0000-0000-000000000001'],
            'account: list my account documents' => ['GET', '/api/v1/account/my/documents'],
            'account: view request document snapshot' => ['GET', '/api/v1/account/account-category-change-requests/00000000-0000-4000-8000-000000000001/documents/business_registration'],
            'account: list account category change requests' => ['GET', '/api/v1/account/account-category-change-requests'],
            'account: request delegation' => ['POST', '/api/v1/account/delegations'],
            'account: create invitation' => ['POST', '/api/v1/account/invitations'],
            'account: list members' => ['GET', '/api/v1/account/members'],
            'account: list principal groups' => ['GET', '/api/v1/account/principal-groups'],
            'account: update principal group members' => ['PATCH', '/api/v1/account/principal-groups/members'],

            // Site management: 自身の問い合わせは認証必須
            'site management: list my contacts' => ['GET', '/api/v1/site-management/my/contact'],

            // Wiki command / review / draft / admin / auxiliary edit APIs
            'wiki: create playlist' => ['POST', '/api/v1/wiki/my/playlists'],
            'wiki: list my playlists' => ['GET', '/api/v1/wiki/my/playlists'],
            'wiki: create wiki' => ['POST', '/api/v1/wiki/wiki/create'],
            'wiki: master search' => ['GET', '/api/v1/wiki/wikis/ja/masters'],
            'wiki: version inconsistencies' => ['GET', '/api/v1/wiki/wikis/version-inconsistencies'],
            'wiki: agency draft' => ['GET', '/api/v1/wiki/wiki/agency/00000000-0000-0000-0000-000000000003/draft'],
            'wiki: group draft' => ['GET', '/api/v1/wiki/wiki/group/00000000-0000-0000-0000-000000000004/draft'],
            'wiki: song draft' => ['GET', '/api/v1/wiki/wiki/song/00000000-0000-0000-0000-000000000005/draft'],
            'wiki: talent draft' => ['GET', '/api/v1/wiki/wiki/talent/00000000-0000-0000-0000-000000000006/draft'],
            'wiki: my draft' => ['GET', '/api/v1/wiki/wiki/ja/group/group-slug/my/draft'],
            'wiki: my owned wikis' => ['GET', '/api/v1/wiki/my/owned-wikis'],
            'wiki: draft wikis' => ['GET', '/api/v1/wiki/draft-wikis'],
            'wiki: related wikis' => ['GET', '/api/v1/wiki/wiki/agency/00000000-0000-0000-0000-000000000014/related-wikis'],
            'wiki: draft images' => ['GET', '/api/v1/wiki/draft-images'],
            'wiki: image deletion requests' => ['GET', '/api/v1/wiki/image-deletion-requests'],
            'wiki: uploaded images' => ['GET', '/api/v1/wiki/images'],
            'wiki: image upload' => ['POST', '/api/v1/wiki/image/upload'],
            'wiki: free material search' => ['POST', '/api/v1/wiki/images/search-free-materials'],
            'wiki: current principal' => ['GET', '/api/v1/wiki/principal/me'],
            'wiki: create principal' => ['POST', '/api/v1/wiki/principal/create'],
            'wiki: official certifications list' => ['GET', '/api/v1/wiki/official-certifications'],
            'wiki: my official certifications list' => ['GET', '/api/v1/wiki/my/official-certifications'],
            'wiki: official certification request' => ['POST', '/api/v1/wiki/official-certification/request'],
            'wiki: official certification owned wikis sync' => ['PUT', '/api/v1/wiki/official-certification/owned-wikis'],
            'wiki: official certification approve' => ['POST', '/api/v1/wiki/official-certification/00000000-0000-0000-0000-000000000012/approve'],
            'wiki: official certification reject' => ['POST', '/api/v1/wiki/official-certification/00000000-0000-0000-0000-000000000013/reject'],
        ];
    }

    /**
     * @return array<string, array{string, string, array<int, string>}>
     */
    public static function contextAwareAuthenticatedRouteProvider(): array
    {
        return [
            'identity authenticated routes resolve actor for me' => ['GET', '/api/v1/identity/auth/me', ['resolve.actor']],
            'identity add passkey options resolves actor' => ['POST', '/api/v1/identity/auth/passkeys/addition/options', ['resolve.actor']],
            'identity add passkey resolves actor' => ['POST', '/api/v1/identity/auth/passkeys/addition', ['resolve.actor']],
            'identity update passkey resolves actor' => ['PATCH', '/api/v1/identity/auth/passkeys/00000000-0000-0000-0000-000000000001', ['resolve.actor']],
            'identity delete passkey resolves actor' => ['DELETE', '/api/v1/identity/auth/passkeys/00000000-0000-0000-0000-000000000001', ['resolve.actor']],
            'identity authenticated routes resolve actor for passkeys' => ['GET', '/api/v1/identity/auth/passkeys', ['resolve.actor']],
            'account initial setup resolves actor' => ['POST', '/api/v1/account/accounts/setup', ['resolve.actor']],
            'account authenticated routes resolve actor and account' => ['POST', '/api/v1/account/delegations', ['resolve.actor', 'resolve.account']],
            'account members resolve actor and account' => ['GET', '/api/v1/account/members', ['resolve.actor', 'resolve.account']],
            'account principal groups resolve actor and account' => ['GET', '/api/v1/account/principal-groups', ['resolve.actor', 'resolve.account']],
            'account update principal group members resolves actor and account' => ['PATCH', '/api/v1/account/principal-groups/members', ['resolve.actor', 'resolve.account']],
            'account get resolves actor and account' => ['GET', '/api/v1/account/accounts/00000000-0000-0000-0000-000000000001', ['resolve.actor', 'resolve.account']],
            'account list my documents resolves actor and account' => ['GET', '/api/v1/account/my/documents', ['resolve.actor', 'resolve.account']],
            'account view request document snapshot resolves actor and account' => ['GET', '/api/v1/account/account-category-change-requests/00000000-0000-4000-8000-000000000001/documents/business_registration', ['resolve.actor', 'resolve.account']],
            'account list account category change requests resolves actor and account' => ['GET', '/api/v1/account/account-category-change-requests', ['resolve.actor', 'resolve.account']],
            'account update resolves actor and account' => ['PUT', '/api/v1/account/accounts/00000000-0000-0000-0000-000000000001', ['resolve.actor', 'resolve.account']],
            'site management list my contacts resolves actor' => ['GET', '/api/v1/site-management/my/contact', ['resolve.actor']],
            'wiki create playlist resolves actor and wiki' => ['POST', '/api/v1/wiki/my/playlists', ['resolve.actor', 'resolve.wiki']],
            'wiki list my playlists resolves actor and wiki' => ['GET', '/api/v1/wiki/my/playlists', ['resolve.actor', 'resolve.wiki']],
            'wiki commands resolve actor and wiki' => ['POST', '/api/v1/wiki/wiki/create', ['resolve.actor', 'resolve.wiki']],
            'wiki agency draft resolves actor and wiki' => ['GET', '/api/v1/wiki/wiki/agency/00000000-0000-0000-0000-000000000003/draft', ['resolve.actor', 'resolve.wiki']],
            'wiki group draft resolves actor and wiki' => ['GET', '/api/v1/wiki/wiki/group/00000000-0000-0000-0000-000000000003/draft', ['resolve.actor', 'resolve.wiki']],
            'wiki song draft resolves actor and wiki' => ['GET', '/api/v1/wiki/wiki/song/00000000-0000-0000-0000-000000000003/draft', ['resolve.actor', 'resolve.wiki']],
            'wiki talent draft resolves actor and wiki' => ['GET', '/api/v1/wiki/wiki/talent/00000000-0000-0000-0000-000000000003/draft', ['resolve.actor', 'resolve.wiki']],
            'wiki my draft resolves actor and wiki' => ['GET', '/api/v1/wiki/wiki/ja/group/group-slug/my/draft', ['resolve.actor', 'resolve.wiki']],
            'wiki my owned wikis resolves actor and account' => ['GET', '/api/v1/wiki/my/owned-wikis', ['resolve.actor', 'resolve.account']],
            'wiki related wikis resolves actor, account and wiki' => ['GET', '/api/v1/wiki/wiki/agency/00000000-0000-0000-0000-000000000014/related-wikis', ['resolve.actor', 'resolve.account', 'resolve.wiki']],
            'wiki current principal resolves actor and account' => ['GET', '/api/v1/wiki/principal/me', ['resolve.actor', 'resolve.account']],
            'wiki update principal group members resolves actor, account and wiki' => ['PATCH', '/api/v1/wiki/principal-groups/members', ['resolve.actor', 'resolve.account', 'resolve.wiki']],
            'wiki image upload resolves actor and wiki' => ['POST', '/api/v1/wiki/image/upload', ['resolve.actor', 'resolve.wiki']],
            'wiki material search resolves actor and wiki' => ['POST', '/api/v1/wiki/images/search-free-materials', ['resolve.actor', 'resolve.wiki']],
            'wiki image deletion requests resolves actor and wiki' => ['GET', '/api/v1/wiki/image-deletion-requests', ['resolve.actor', 'resolve.wiki']],
            'wiki official certifications resolves actor and wiki' => ['GET', '/api/v1/wiki/official-certifications', ['resolve.actor', 'resolve.wiki']],
            'wiki my official certifications resolves actor, account and wiki' => ['GET', '/api/v1/wiki/my/official-certifications', ['resolve.actor', 'resolve.account', 'resolve.wiki']],
            'wiki official certification owned sync resolves actor, account and wiki' => ['PUT', '/api/v1/wiki/official-certification/owned-wikis', ['resolve.actor', 'resolve.account', 'resolve.wiki']],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function publicRouteProvider(): array
    {
        return [
            // Identity: 認証開始に必要な公開API
            'identity: send auth code' => ['POST', '/api/v1/identity/auth/send-auth-code'],
            'identity: verify email' => ['POST', '/api/v1/identity/auth/verify-email'],
            'identity: complete passkey registration' => ['POST', '/api/v1/identity/auth/passkeys/registration'],
            'identity: passkey authentication options' => ['POST', '/api/v1/identity/auth/passkeys/authentication/options'],
            'identity: passkey registration options' => ['POST', '/api/v1/identity/auth/passkeys/registration/options'],
            'identity: social redirect' => ['GET', '/api/v1/identity/auth/social/google/redirect'],
            'identity: social callback' => ['GET', '/api/v1/identity/auth/social/google/callback'],
            'identity: send passkey recovery email' => ['POST', '/api/v1/identity/auth/passkeys/recovery/email'],
            'identity: verify passkey recovery email' => ['POST', '/api/v1/identity/auth/passkeys/recovery/email/verification'],
            'identity: passkey recovery social redirect' => ['GET', '/api/v1/identity/auth/passkeys/recovery/social/google/redirect'],
            'identity: passkey recovery options' => ['POST', '/api/v1/identity/auth/passkeys/recovery/options'],
            'identity: recover passkey' => ['POST', '/api/v1/identity/auth/passkeys/recovery'],

            // SiteManagement: kpool-frontend の問い合わせフォームで利用する公開API
            'site management: submit contact' => ['POST', '/api/v1/site-management/contact/submit'],

            // Wiki: トップページ・Wiki一覧・Wiki詳細で必要な公開取得API
            'wiki: list wikis' => ['GET', '/api/v1/wiki/wikis/ja'],
            'wiki: related profiles' => ['GET', '/api/v1/wiki/wiki/ja/group-slug/related-profiles'],
            'wiki: agency detail' => ['GET', '/api/v1/wiki/wiki/ja/agency/agency-slug'],
            'wiki: group detail' => ['GET', '/api/v1/wiki/wiki/ja/group/group-slug'],
            'wiki: song detail' => ['GET', '/api/v1/wiki/wiki/ja/song/song-slug'],
            'wiki: talent detail' => ['GET', '/api/v1/wiki/wiki/ja/talent/talent-slug'],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function disabledRouteProvider(): array
    {
        return [
            'identity: removed register route' => ['POST', 'api/v1/identity/auth/register'],
            'identity: removed login route' => ['POST', 'api/v1/identity/auth/login'],
            'identity: get identity profile' => ['GET', 'api/v1/identity/auth/identities/{identityIdentifier}/profile'],
            'account: removed create account route' => ['POST', 'api/v1/account/accounts'],
            'account: delete account' => ['DELETE', 'api/v1/account/accounts/{accountId}'],
            'account: create delegation permission' => ['POST', 'api/v1/account/delegation-permissions'],
            'account: delete delegation permission' => ['DELETE', 'api/v1/account/delegation-permissions/{delegationPermissionId}'],
            'account: create principal group' => ['POST', 'api/v1/account/principal-groups'],
            'account: add principal group member' => ['POST', 'api/v1/account/principal-groups/{principalGroupId}/add-member'],
            'account: remove principal group member' => ['POST', 'api/v1/account/principal-groups/{principalGroupId}/remove-member'],
            'account: delete principal group' => ['DELETE', 'api/v1/account/principal-groups/{principalGroupId}'],
            'account: terminate affiliation' => ['POST', 'api/v1/account/affiliations/{affiliationId}/terminate'],
            'wiki: merge' => ['POST', 'api/v1/wiki/wiki/{wikiId}/merge'],
            'wiki: rollback' => ['POST', 'api/v1/wiki/wiki/{wikiId}/rollback'],
            'wiki: delete image' => ['DELETE', 'api/v1/wiki/image/{imageId}'],
            'wiki: unhide image' => ['POST', 'api/v1/wiki/image/{imageId}/unhide'],
            'wiki: create principal group' => ['POST', 'api/v1/wiki/principal-group/create'],
            'wiki: add principal group member' => ['POST', 'api/v1/wiki/principal-group/{principalGroupId}/add-member'],
            'wiki: remove principal group member' => ['POST', 'api/v1/wiki/principal-group/{principalGroupId}/remove-member'],
            'wiki: delete principal group' => ['DELETE', 'api/v1/wiki/principal-group/{principalGroupId}'],
            'wiki: attach role' => ['POST', 'api/v1/wiki/principal-group/{principalGroupId}/attach-role'],
            'wiki: detach role' => ['POST', 'api/v1/wiki/principal-group/{principalGroupId}/detach-role'],
            'wiki: create role' => ['POST', 'api/v1/wiki/role/create'],
            'wiki: delete role' => ['DELETE', 'api/v1/wiki/role/{roleId}'],
            'wiki: attach policy' => ['POST', 'api/v1/wiki/role/{roleId}/attach-policy'],
            'wiki: detach policy' => ['POST', 'api/v1/wiki/role/{roleId}/detach-policy'],
            'wiki: create policy' => ['POST', 'api/v1/wiki/policy/create'],
            'wiki: delete policy' => ['DELETE', 'api/v1/wiki/policy/{policyId}'],
            'wiki: save video link' => ['POST', 'api/v1/wiki/video-link/save'],
            'monetization: provision account' => ['POST', 'api/v1/monetization/accounts'],
            'monetization: onboard seller' => ['POST', 'api/v1/monetization/accounts/{monetizationAccountId}/onboard-seller'],
            'monetization: register payment method' => ['POST', 'api/v1/monetization/accounts/{monetizationAccountId}/register-payment-method'],
            'monetization: sync payout account' => ['POST', 'api/v1/monetization/accounts/sync-payout-account'],
            'monetization: authorize payment' => ['POST', 'api/v1/monetization/payments/authorize'],
            'monetization: capture payment' => ['POST', 'api/v1/monetization/payments/{paymentId}/capture'],
            'monetization: refund payment' => ['POST', 'api/v1/monetization/payments/{paymentId}/refund'],
            'monetization: create invoice' => ['POST', 'api/v1/monetization/invoices'],
            'monetization: record payment' => ['POST', 'api/v1/monetization/invoices/{invoiceId}/record-payment'],
            'monetization: execute transfer' => ['POST', 'api/v1/monetization/transfers/{transferId}/execute'],
            'monetization: settle revenue' => ['POST', 'api/v1/monetization/settlements/settle-revenue'],
            'webhook: stripe' => ['POST', 'webhook/stripe'],
        ];
    }

    /**
     * @return array<int, string>
     */
    private static function publicWikiRouteUris(): array
    {
        return [
            'api/v1/wiki/wiki/{language}/{resourceType}/{slug}/videos',
            'api/v1/wiki/wiki/{language}/{slug}/related-profiles',
            'api/v1/wiki/wiki/{language}/agency/{slug}',
            'api/v1/wiki/wiki/{language}/group/{slug}',
            'api/v1/wiki/wiki/{language}/song/{slug}',
            'api/v1/wiki/wiki/{language}/talent/{slug}',
            'api/v1/wiki/wikis/{language}',
            'api/v1/wiki/wikis/statistics',
            'api/v1/wiki/videos/popular',
            'api/v1/wiki/sitemap/wikis',
        ];
    }

    private function routeFor(string $method, string $uri): Route
    {
        $request = Request::create($uri, $method);

        return RouteFacade::getRoutes()->match($request);
    }
}

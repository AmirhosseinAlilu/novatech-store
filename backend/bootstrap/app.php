<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\EnsureUserHasPermission;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HttpCacheHeaders;
use App\Http\Middleware\NoStoreForPrivate;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestId::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(HttpCacheHeaders::class);

        // Guests attempting to access protected endpoints should receive 401 JSON,
        // never attempt a redirect to a non-existent web login route.
        $middleware->redirectGuestsTo(fn (Request $request) => null);

        // Sanctum SPA cookies: requests from the origins in
        // SANCTUM_STATEFUL_DOMAINS get the session/CSRF middleware, so the
        // first-party React app authenticates with a cookie, not a token.
        $middleware->statefulApi();

        // Rate limiting foundation. The "api" limiter itself is defined in
        // AppServiceProvider, together with the per-endpoint auth limiters
        // (login, register, password-reset).
        $middleware->throttleApi();

        // Feature middleware, opted into via route middleware. Aliasing here
        // rather than in a Kernel because Laravel 12 has none.
        //
        // One call only: this setter REPLACES the whole custom alias map, so a
        // later phase adding an alias must add it to this same call.
        //
        //   role:admin          -> only admins
        //   role:admin,support  -> admins or support agents
        //
        // Use it together with "auth:sanctum"; on its own it answers 401 to a
        // guest but does not say what the route needs.
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'permission' => EnsureUserHasPermission::class,
            'active' => EnsureUserIsActive::class,
            'no-store' => NoStoreForPrivate::class,
            'api-client' => \App\Http\Middleware\AuthenticateApiClient::class,
            'scope' => \App\Http\Middleware\RequireApiClientScope::class,
        ]);

        // Authorization must run before implicit model binding. Otherwise a
        // customer probing /admin/reviews/999 can receive a 404 from binding
        // and learn that the gate was never reached. Admin routes promise
        // guest=401 and customer=403 even for nonexistent ids.
        $middleware->priority([
            \Illuminate\Auth\Middleware\Authenticate::class,
            EnsureUserIsActive::class,
            EnsureUserHasPermission::class,
            EnsureUserHasRole::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // An API route must never answer with an HTML error page.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson(),
        );

        // One envelope for every API error. See App\Exceptions\ApiExceptionRenderer.
        $exceptions->render(new ApiExceptionRenderer);
    })->create();

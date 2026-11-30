<?php

use Illuminate\Support\Facades\Route;

it('ensures every api route is either on public allowlist or guarded by auth:sanctum', function () {
    $allowlistFile = base_path('security-audit-allowlist.json');
    $allowlistData = json_decode(file_get_contents($allowlistFile), true);
    $publicPaths = collect($allowlistData['public_routes'] ?? [])->pluck('path')->all();

    $routes = Route::getRoutes()->getRoutes();
    $unguardedRoutes = [];

    foreach ($routes as $route) {
        $uri = $route->uri();

        if (! str_starts_with($uri, 'api/')) {
            continue;
        }

        // Check if route is in public allowlist
        if (in_array($uri, $publicPaths, true)) {
            continue;
        }

        // Agent routes are guarded by api-client middleware
        if (str_starts_with($uri, 'api/v1/agent') || str_starts_with($uri, 'agent/')) {
            $hasApiClient = in_array('api-client', $route->gatherMiddleware(), true);
            if (! $hasApiClient) {
                $unguardedRoutes[] = [
                    'uri' => $uri,
                    'methods' => implode('|', $route->methods()),
                    'action' => $route->getActionName(),
                ];
            }
            continue;
        }

        $middleware = $route->gatherMiddleware();
        $hasAuth = in_array('auth:sanctum', $middleware, true);

        if (! $hasAuth) {
            $unguardedRoutes[] = [
                'uri' => $uri,
                'methods' => implode('|', $route->methods()),
                'action' => $route->getActionName(),
            ];
        }
    }

    expect($unguardedRoutes)->toBeEmpty(
        'The following API routes are neither in the public allow-list nor protected by auth:sanctum: '
        .json_encode($unguardedRoutes, JSON_PRETTY_PRINT)
    );
});

it('ensures every admin route requires auth:sanctum, active, and permission or role', function () {
    $routes = Route::getRoutes()->getRoutes();
    $insecureAdminRoutes = [];

    foreach ($routes as $route) {
        $uri = $route->uri();

        if (! str_starts_with($uri, 'api/v1/admin')) {
            continue;
        }

        $middleware = $route->gatherMiddleware();
        $hasAuth = in_array('auth:sanctum', $middleware, true);
        $hasActive = in_array('active', $middleware, true);
        $hasPermissionOrRole = collect($middleware)->some(
            fn ($m) => str_starts_with($m, 'permission:') || str_starts_with($m, 'role:')
        );

        if (! $hasAuth || ! $hasActive || ! $hasPermissionOrRole) {
            $insecureAdminRoutes[] = [
                'uri' => $uri,
                'methods' => implode('|', $route->methods()),
                'middleware' => $middleware,
            ];
        }
    }

    expect($insecureAdminRoutes)->toBeEmpty(
        'The following admin routes are missing required gates (auth:sanctum, active, permission): '
        .json_encode($insecureAdminRoutes, JSON_PRETTY_PRINT)
    );
});

<?php

use Illuminate\Support\Facades\Route;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/** @return array<string, list<string>> */
function adminRouteMiddlewares(): array
{
    $routes = [];
    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();
        if (! str_starts_with($uri, 'api/v1/admin')) {
            continue;
        }
        foreach ($route->methods() as $method) {
            if ($method !== 'HEAD') {
                $routes["{$method} {$uri}"] = $route->gatherMiddleware();
            }
        }
    }
    return $routes;
}

function adminRoutePath(string $uri): string
{
    return '/'.preg_replace('#\{[^}]+\}#', '1', $uri);
}

it('covers every admin route with auth, active, and an authorization gate', function (): void {
    $routes = adminRouteMiddlewares();
    expect($routes)->not->toBeEmpty('no /api/v1/admin routes were registered at all');

    foreach ($routes as $key => $middleware) {
        expect(in_array('auth:sanctum', $middleware, true))->toBeTrue("{$key} is missing auth:sanctum — got ".json_encode($middleware));
        expect(in_array('active', $middleware, true))->toBeTrue("{$key} is missing the active-user gate — got ".json_encode($middleware));
        expect(collect($middleware)->contains(
            fn (string $m) => str_starts_with($m, 'permission:') || str_starts_with($m, 'role:'),
        ))->toBeTrue("{$key} has no permission:* or role:* authorization gate — got ".json_encode($middleware));
    }
})->group('admin-guard');

it('returns 401 for a guest on every admin GET route', function (): void {
    foreach (adminRouteMiddlewares() as $key => $_) {
        [$method, $uri] = explode(' ', $key, 2);
        if ($method === 'GET') {
            $this->getJson(adminRoutePath($uri))->assertStatus(401);
        }
    }
})->group('admin-guard');

it('returns 403 for a customer on every admin GET route', function (): void {
    $this->actingAs(\App\Models\User::factory()->create(['is_active' => true]), 'web');
    foreach (adminRouteMiddlewares() as $key => $_) {
        [$method, $uri] = explode(' ', $key, 2);
        if ($method === 'GET') {
            $response = $this->getJson(adminRoutePath($uri));
            expect($response->status())->toBe(403, "{$key} answered {$response->status()} for a customer");
        }
    }
})->group('admin-guard');

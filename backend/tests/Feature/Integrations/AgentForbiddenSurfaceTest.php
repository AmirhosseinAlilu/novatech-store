<?php

use Illuminate\Support\Facades\Route;

it('enforces that all agent tool routes are strictly read-mostly or bounded drafts and carry api-client auth', function () {
    $routes = Route::getRoutes();

    $agentRoutes = [];

    foreach ($routes as $route) {
        $uri = $route->uri();
        if (str_starts_with($uri, 'api/v1/agent')) {
            $methods = array_diff($route->methods(), ['HEAD']);
            $middleware = $route->gatherMiddleware();

            $agentRoutes[] = [
                'uri' => $uri,
                'methods' => $methods,
                'name' => $route->getName(),
                'middleware' => $middleware,
            ];
        }
    }

    expect($agentRoutes)->not->toBeEmpty();

    foreach ($agentRoutes as $route) {
        // 1. Must carry api-client middleware
        expect(in_array('api-client', $route['middleware'], true))
            ->toBeTrue("Agent route [{$route['uri']}] lacks api-client middleware!");

        // 2. Methods must be ONLY GET or POST (never PUT, PATCH, DELETE)
        foreach ($route['methods'] as $method) {
            expect(in_array($method, ['GET', 'POST'], true))
                ->toBeTrue("Agent route [{$route['uri']}] exposes forbidden HTTP verb [{$method}]! Only GET and POST permitted.");
        }

        // 3. Forbid any routes touching coupons, stock directly, user roles, refunds, or order status changes
        $uri = strtolower($route['uri']);
        expect($uri)->not->toContain('refund')
            ->and($uri)->not->toContain('cancel')
            ->and($uri)->not->toContain('roles')
            ->and($uri)->not->toContain('permissions')
            ->and($uri)->not->toContain('checkout')
            ->and($uri)->not->toContain('coupon');
    }

    // 4. Exact snapshot of permitted agent tool endpoints
    $permittedEndpoints = collect($agentRoutes)->pluck('uri')->sort()->values()->all();

    $expectedEndpoints = [
        'api/v1/agent/categories',
        'api/v1/agent/drafts',
        'api/v1/agent/inventory/low-stock',
        'api/v1/agent/orders/lookup',
        'api/v1/agent/orders/{order}/notes',
        'api/v1/agent/ping',
        'api/v1/agent/products/search',
        'api/v1/agent/products/{id_or_slug}',
        'api/v1/agent/questions/unanswered',
        'api/v1/agent/reports/daily',
        'api/v1/agent/reviews/pending',
        'api/v1/agent/test-scope',
        'api/v1/agent/tools',
    ];

    sort($expectedEndpoints);

    expect($permittedEndpoints)->toBe($expectedEndpoints);
});

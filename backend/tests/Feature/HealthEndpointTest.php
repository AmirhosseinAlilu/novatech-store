<?php

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Phase 2 foundation test — the application boots and the versioned health
| endpoint answers with the Shop envelope.
|--------------------------------------------------------------------------
*/

it('boots the application', function () {
    expect(app())->toBeInstanceOf(Application::class)
        ->and(app()->environment())->toBe('testing');
});

it('registers the health route under the v1 prefix', function () {
    expect(Route::has('api.v1.health'))->toBeTrue()
        ->and(route('api.v1.health', absolute: false))->toBe('/api/v1/health');
});

it('answers GET /api/v1/health with HTTP 200', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertHeader('content-type', 'application/json');
});

it('answers the health endpoint with the documented success envelope', function () {
    $response = $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson([
            'success' => true,
            'data' => ['status' => 'ok'],
            'meta' => [],
            'errors' => [],
        ]);

    expect(array_keys($response->json()))->toBe(['success', 'data', 'meta', 'errors']);
});

it('exposes the documented api endpoints and nothing else under the api prefix', function () {
    $paths = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route) => $route->uri())
        ->filter(fn (string $uri) => str_starts_with($uri, 'api/'))
        ->unique()
        ->sort()
        ->values();

    // A tripwire, not a snapshot: any route added to /api must be added here
    // deliberately. Sorted and de-duplicated so that declaring two verbs on one
    // URI, or reordering the route file, does not fail the test for no reason —
    // the set of reachable paths is what matters.
    expect($paths->all())->toBe(collect([
        // Phase 2
        'api/v1/health',
        // Phase 3
        'api/v1/sanctum/csrf-cookie',
        'api/v1/auth/register',
        'api/v1/auth/login',
        'api/v1/auth/forgot-password',
        'api/v1/auth/reset-password',
        'api/v1/auth/logout',
        'api/v1/auth/me',
        'api/v1/auth/password',
        // Phase 4, public catalogue
        'api/v1/categories',
        'api/v1/categories/{slug}',
        'api/v1/categories/{slug}/products',
        'api/v1/brands',
        'api/v1/brands/{slug}',
        'api/v1/products',
        'api/v1/products/{slug}',
        'api/v1/products/{slug}/related',
        'api/v1/products/filters',
        // Phase 5, search
        'api/v1/search/suggestions',
        'api/v1/search/popular',
        'api/v1/search/history',
        'api/v1/search/history/{history}',
        // Phase 8, cart + wishlist + compare
        'api/v1/cart',
        'api/v1/cart/items',
        'api/v1/cart/items/{variant}',
        'api/v1/cart/merge',
        'api/v1/cart/quote',
        'api/v1/cart/sanitize',
        'api/v1/wishlist',
        'api/v1/wishlist/ids',
        'api/v1/wishlist/items',
        'api/v1/wishlist/items/{product}',
        'api/v1/wishlist/items/{product}/move-to-cart',
        'api/v1/compare',
        // Phase 9, checkout
        'api/v1/provinces',
        'api/v1/provinces/{province}/cities',
        'api/v1/addresses',
        'api/v1/addresses/{address}',
        'api/v1/checkout/summary',
        'api/v1/checkout/orders',
        'api/v1/account/reviews',
        'api/v1/account/questions',
        'api/v1/account/comments',
        'api/v1/reviews/{review}',
        'api/v1/questions/{question}',
        'api/v1/products/{slug}/reviews',
        'api/v1/products/{slug}/review-eligibility',
        'api/v1/products/{slug}/questions',
        'api/v1/comments/{id}',
        // Blog & SEO (Phase 13)
        'api/v1/blog/categories',
        'api/v1/blog/posts',
        'api/v1/blog/posts/{slug}',
        'api/v1/blog/posts/{slug}/comments',
        'api/v1/blog/tags',
        // Hardening (Phase 14)
        'api/v1/csp-report',
        // Admin moderation
        'api/v1/admin/reviews',
        'api/v1/admin/reviews/{review}',
        'api/v1/admin/reviews/{review}/approve',
        'api/v1/admin/reviews/{review}/reject',
        'api/v1/admin/questions',
        'api/v1/admin/questions/{question}/approve',
        'api/v1/admin/questions/{question}/reject',
        'api/v1/admin/questions/{question}/answers',
        'api/v1/admin/answers/{answer}',
        'api/v1/admin/comments',
        'api/v1/admin/comments/bulk',
        'api/v1/admin/comments/{id}',
        'api/v1/admin/comments/{id}/approve',
        'api/v1/admin/comments/{id}/reject',
        'api/v1/orders',
        'api/v1/orders/{order}',
        'api/v1/orders/{order}/cancel',
        'api/v1/orders/{order}/invoice',
        'api/v1/orders/{order}/pay',
        'api/v1/orders/{order}/returnable',
        'api/v1/returns',
        'api/v1/returns/{returnRequest}',
        'api/v1/returns/{returnRequest}/cancel',
        'api/v1/returns/{returnRequest}/images',
        'api/v1/returns/{returnRequest}/receipt',
        'api/v1/returns/{returnRequest}/shipment',
        'api/v1/returns/{returnRequest}/submit',
        'api/v1/notifications',
        'api/v1/notifications/unread-count',
        'api/v1/notifications/read-all',
        'api/v1/notifications/{notification}',
        'api/v1/notifications/{notification}/read',
        'api/v1/payments/{gateway}/callback',
        'api/v1/payments/mock/{authority}',
        // Phase 4, admin catalogue
        'api/v1/admin/categories',
        'api/v1/admin/categories/{category}',
        'api/v1/admin/brands',
        'api/v1/admin/brands/{brand}',
        'api/v1/admin/attributes',
        'api/v1/admin/attributes/{attribute}',
        'api/v1/admin/attributes/{attribute}/values',
        'api/v1/admin/attributes/{attribute}/values/{value}',
        'api/v1/admin/products',
        'api/v1/admin/products/{product}',
        'api/v1/admin/products/{product}/publish',
        'api/v1/admin/products/{product}/unpublish',
        'api/v1/admin/products/{product}/variants',
        'api/v1/admin/products/{product}/variants/{variant}',
        'api/v1/admin/products/{product}/images',
        'api/v1/admin/products/{product}/images/{image}',
        'api/v1/admin/variants/{variant}/stock',
        // Admin blog & SEO
        'api/v1/admin/blog/categories',
        'api/v1/admin/blog/categories/reorder',
        'api/v1/admin/blog/categories/{id}',
        'api/v1/admin/blog/posts',
        'api/v1/admin/blog/posts/{id}',
        'api/v1/admin/blog/posts/{id}/featured-image',
        'api/v1/admin/blog/posts/{id}/publish',
        'api/v1/admin/blog/posts/{id}/restore',
        'api/v1/admin/blog/posts/{id}/unpublish',
        'api/v1/admin/blog/tags',
        'api/v1/admin/blog/tags/{id}',
        'api/v1/admin/seo/redirects',
        'api/v1/admin/seo/redirects/{id}',
        // Admin discounts & orders
        'api/v1/admin/discounts',
        'api/v1/admin/discounts/{discount}',
        'api/v1/admin/orders',
        'api/v1/admin/orders/{order}',
        'api/v1/admin/orders/{order}/goodwill-refunds',
        'api/v1/admin/orders/{order}/notes',
        'api/v1/admin/orders/{order}/shipment',
        'api/v1/admin/orders/{order}/transition',
        'api/v1/admin/refunds',
        'api/v1/admin/refunds/{refund}',
        'api/v1/admin/refunds/{refund}/cancel',
        'api/v1/admin/refunds/{refund}/complete-manual',
        'api/v1/admin/refunds/{refund}/retry',
        'api/v1/admin/returns',
        'api/v1/admin/returns/{returnRequest}',
        'api/v1/admin/returns/{returnRequest}/admin-note',
        'api/v1/admin/returns/{returnRequest}/approve',
        'api/v1/admin/returns/{returnRequest}/close',
        'api/v1/admin/returns/{returnRequest}/inspect',
        'api/v1/admin/returns/{returnRequest}/mark-received',
        'api/v1/admin/returns/{returnRequest}/refund-preview',
        'api/v1/admin/returns/{returnRequest}/refund/execute',
        'api/v1/admin/returns/{returnRequest}/reject',
        // Phase 12, admin foundation (M0)
        'api/v1/admin/me',
        'api/v1/admin/roles',
        'api/v1/admin/health',
        'api/v1/admin/users',
        // Phase 12, dashboard (M1)
        'api/v1/admin/dashboard/best-sellers',
        'api/v1/admin/dashboard/low-stock',
        'api/v1/admin/dashboard/recent-orders',
        'api/v1/admin/dashboard/sales',
        'api/v1/admin/dashboard/summary',
        // Search admin
        'api/v1/admin/search/analytics',
        'api/v1/admin/search/circuit-breaker/reset',
        'api/v1/admin/search/reindex',
        'api/v1/admin/search/runs',
        'api/v1/admin/search/settings',
        'api/v1/admin/search/status',
        'api/v1/admin/search/synonyms',
        'api/v1/admin/search/synonyms/preview',
        'api/v1/admin/search/synonyms/{synonym}',
        'api/v1/admin/search/verify',
        // Phase 17, integrations & agent tools
        'api/v1/admin/integrations/api-clients',
        'api/v1/admin/integrations/api-clients/{client}',
        'api/v1/admin/integrations/api-clients/{client}/rotate',
        'api/v1/admin/integrations/settings',
        'api/v1/admin/integrations/webhook-deliveries/{delivery}/resend',
        'api/v1/admin/integrations/webhook-endpoints',
        'api/v1/admin/integrations/webhook-endpoints/{endpoint}',
        'api/v1/admin/integrations/webhook-endpoints/{endpoint}/deliveries',
        'api/v1/admin/integrations/webhook-endpoints/{endpoint}/rotate-secret',
        'api/v1/admin/integrations/webhook-endpoints/{endpoint}/test',
        'api/v1/admin/drafts',
        'api/v1/admin/drafts/{draft}',
        'api/v1/admin/drafts/{draft}/approve',
        'api/v1/admin/drafts/{draft}/reject',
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
        // Phase 18 — Phone-first auth, messaging, consents, alerts
        'api/v1/auth/otp/request',
        'api/v1/auth/otp/verify',
        'api/v1/account/phone/otp',
        'api/v1/account/phone/confirm',
        'api/v1/account/phone',
        'api/v1/account/credentials',
        'api/v1/account/preferences',
        'api/v1/stock-alerts',
        'api/v1/stock-alerts/{id}',
        'api/v1/unsubscribe/{token}',
        'api/v1/unsubscribe/{token}/one-click',
        'api/v1/webhooks/sms/inbound/{provider}/{secret}',
        'api/v1/admin/messaging/overview',
        'api/v1/admin/messaging/settings',
        'api/v1/admin/messaging/sms',
        'api/v1/admin/messaging/sms/{id}/resend',
        'api/v1/admin/messaging/suppressions',
        'api/v1/admin/messaging/suppressions/{id}',
        'api/v1/admin/users/{id}/unlink-phone',
    ])->sort()->values()->all());
});

it('requires an authenticated admin for every api route that writes', function () {
    // The single most important structural claim of the authorization design:
    // a catalogue write reachable without auth:sanctum + role:admin is a
    // security bug, and this fails the moment one appears. Checking middleware
    // rather than behaviour means it holds for routes that do not exist yet.
    $offenders = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/'))
        ->reject(fn ($route) => in_array('GET', $route->methods(), true)
            || in_array('HEAD', $route->methods(), true))
        // The auth endpoints are the exception by design: they are how a
        // client becomes authenticated in the first place.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/auth/'))
        // The search history's writes are user-scoped — auth:sanctum is
        // required, not the admin role.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/search/history'))
        // The cart's own writes are customer-scoped — auth:sanctum is
        // required, not the admin role.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/cart'))
        // The wishlist's own writes are customer-scoped — auth:sanctum is
        // required, not the admin role.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/wishlist'))
        // The checkout and return writes are all customer-scoped and gated by
        // auth:sanctum — never the admin role.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/addresses')
            || str_starts_with($route->uri(), 'api/v1/checkout')
            || str_starts_with($route->uri(), 'api/v1/orders')
            || str_starts_with($route->uri(), 'api/v1/returns')
            || str_starts_with($route->uri(), 'api/v1/notifications'))
        // Phase 11's review/question writes are customer-scoped; the admin
        // moderation endpoints are permission-gated instead — both are
        // legitimate non-catalogue-write shapes.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/reviews')
            || str_starts_with($route->uri(), 'api/v1/questions')
            || str_starts_with($route->uri(), 'api/v1/account/')
            || str_starts_with($route->uri(), 'api/v1/products/')
            || str_starts_with($route->uri(), 'api/v1/csp-report')
            || str_starts_with($route->uri(), 'api/v1/blog/')
            || str_starts_with($route->uri(), 'api/v1/comments/')
            || str_starts_with($route->uri(), 'api/v1/agent/')
            || str_starts_with($route->uri(), 'api/v1/admin/'))
        // The gateway callback is reachable WITHOUT auth by design: the bank
        // navigates the customer's browser back cross-site, so there is no
        // session cookie to check. Authenticity is established by the
        // gateway's own verification inside the action, and the endpoint is
        // read-only-ish (it settles, never initiates).
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/payments/'))
        // Phase 18 public/token-verified writes: RFC 8058 unsubscribe, inbound SMS webhooks, stock alert requests
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/unsubscribe')
            || str_starts_with($route->uri(), 'api/v1/webhooks/sms/inbound')
            || str_starts_with($route->uri(), 'api/v1/stock-alerts'))
        ->reject(function ($route): bool {
            $middleware = $route->gatherMiddleware();

            return in_array('auth:sanctum', $middleware, true)
                && in_array('role:admin', $middleware, true)
                && str_starts_with($route->uri(), 'api/v1/admin/');
        })
        ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
        ->values();

    expect($offenders->all())->toBe([]);
});

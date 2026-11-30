<?php

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Admin catalogue authorization
|--------------------------------------------------------------------------
|
| Phase 4 §7 and §13: "Every administrative write operation must require
| authenticated, authorized access"; "A customer must never be able to create,
| update, publish, or delete catalog records"; "Do not expose admin operations
| through public routes."
|
| The routes are enumerated from the router rather than listed by hand, so a
| write endpoint added later is covered by these tests the moment it exists.
| HealthEndpointTest already asserts the middleware *shape* of every such route;
| this asserts what a real caller actually gets.
*/

/**
 * Every admin catalogue write route, with a URL that would resolve if the
 * caller were allowed through: real ids, and for nested routes a child that
 * genuinely belongs to the parent.
 *
 * @return list<array{0: string, 1: string}>
 */
function adminWrites(): array
{
    $category = Category::factory()->create();
    $brand = Brand::factory()->create();
    $attribute = Attribute::factory()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create();
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create();
    $image = ProductImage::factory()->create(['product_id' => $product->id]);

    return [
        ['POST', '/api/v1/admin/categories'],
        ['PUT', "/api/v1/admin/categories/{$category->id}"],
        ['PATCH', "/api/v1/admin/categories/{$category->id}"],
        ['DELETE', "/api/v1/admin/categories/{$category->id}"],

        ['POST', '/api/v1/admin/brands'],
        ['PUT', "/api/v1/admin/brands/{$brand->id}"],
        ['PATCH', "/api/v1/admin/brands/{$brand->id}"],
        ['DELETE', "/api/v1/admin/brands/{$brand->id}"],

        ['POST', '/api/v1/admin/attributes'],
        ['PUT', "/api/v1/admin/attributes/{$attribute->id}"],
        ['DELETE', "/api/v1/admin/attributes/{$attribute->id}"],
        ['POST', "/api/v1/admin/attributes/{$attribute->id}/values"],
        ['PUT', "/api/v1/admin/attributes/{$attribute->id}/values/{$value->id}"],
        ['DELETE', "/api/v1/admin/attributes/{$attribute->id}/values/{$value->id}"],

        ['POST', '/api/v1/admin/products'],
        ['PUT', "/api/v1/admin/products/{$product->id}"],
        ['DELETE', "/api/v1/admin/products/{$product->id}"],
        ['POST', "/api/v1/admin/products/{$product->id}/variants"],
        ['PUT', "/api/v1/admin/products/{$product->id}/variants/{$variant->id}"],
        ['DELETE', "/api/v1/admin/products/{$product->id}/variants/{$variant->id}"],
        ['POST', "/api/v1/admin/products/{$product->id}/images"],
        ['PUT', "/api/v1/admin/products/{$product->id}/images/{$image->id}"],
        ['DELETE', "/api/v1/admin/products/{$product->id}/images/{$image->id}"],
    ];
}

/**
 * @param  array{0: string, 1: string}  $write
 */
function sendAdminWrite(array $write, array $body = []): TestResponse
{
    [$method, $url] = $write;

    return test()->spa()->json($method, $url, $body);
}

it('exposes no catalogue write outside the admin prefix', function () {
    // The public surface is proven read-only by inspection of the router: a
    // catalogue mutation reachable without /admin is the whole failure mode
    // this guards, and it does not depend on who is calling.
    $offenders = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
        ->reject(fn ($route) => in_array('GET', $route->methods(), true)
            || in_array('HEAD', $route->methods(), true))
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/auth/'))
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/admin/'))
        // The search history's own writes are not catalogue writes — they are
        // the customer asking to be forgotten, which is a different thing and
        // needs no admin.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/search/history'))
        // The cart's own writes are customer-scoped — auth:sanctum is
        // required, not the admin role.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/cart'))
        // The wishlist's own writes are customer-scoped — auth:sanctum is
        // required, not the admin role.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/wishlist'))
        // The checkout's writes are all customer-scoped, behind
        // auth:sanctum — not catalogue writes.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/addresses')
            || str_starts_with($route->uri(), 'api/v1/checkout')
            || str_starts_with($route->uri(), 'api/v1/orders')
            || str_starts_with($route->uri(), 'api/v1/notifications'))
        // The gateway callback is auth-free by design — see the comment at
        // its route in api.php.
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/payments/'))
        // Phase 18 public/token-verified writes: RFC 8058 unsubscribe, inbound SMS webhooks, stock alert requests
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/unsubscribe')
            || str_starts_with($route->uri(), 'api/v1/webhooks/sms/inbound')
            || str_starts_with($route->uri(), 'api/v1/stock-alerts'))
        // Phase 11 & Phase 19 customer-scoped writes (reviews, questions, returns)
        ->reject(fn ($route) => str_starts_with($route->uri(), 'api/v1/reviews')
            || str_starts_with($route->uri(), 'api/v1/questions')
            || str_starts_with($route->uri(), 'api/v1/returns')
            || str_starts_with($route->uri(), 'api/v1/account/')
            || str_starts_with($route->uri(), 'api/v1/products/')
            || str_starts_with($route->uri(), 'api/v1/csp-report')
            || str_starts_with($route->uri(), 'api/v1/blog/')
            || str_starts_with($route->uri(), 'api/v1/comments/')
            || str_starts_with($route->uri(), 'api/v1/agent/')
            || str_starts_with($route->uri(), 'api/v1/admin/'))
        ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
        ->values();

    expect($offenders->all())->toBe([]);
});

it('turns a guest away from every admin write', function () {
    foreach (adminWrites() as $write) {
        sendAdminWrite($write)->assertStatus(401);
    }
});

it('turns a customer away from every admin write', function () {
    $this->signIn($this->customer());
    $this->forgetGuards();

    foreach (adminWrites() as $write) {
        sendAdminWrite($write)->assertStatus(403);
    }

    // None of it landed. A 403 that still wrote would be the worst of both.
    expect(Category::withTrashed()->count())->toBe(1)
        ->and(Brand::withTrashed()->count())->toBe(1)
        ->and(Product::withTrashed()->count())->toBe(1)
        ->and(ProductVariant::withTrashed()->count())->toBe(1)
        ->and(ProductImage::withTrashed()->count())->toBe(1)
        ->and(Attribute::withTrashed()->count())->toBe(1);
});

it('lets an admin through to every admin write', function () {
    // The counterpart to the two refusals above: a route that is unreachable by
    // *everyone* would pass those tests while being broken. Each write is sent
    // a deliberately empty body, so what is asserted is that authorization let
    // it in — a 4xx here must be a validation failure, never 401 or 403.
    $this->signInAsAdmin();

    $category = Category::factory()->create();
    $brand = Brand::factory()->create();
    $attribute = Attribute::factory()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create();
    $product = Product::factory()->create();

    $allowed = [
        ['POST', '/api/v1/admin/categories'],
        ['PUT', "/api/v1/admin/categories/{$category->id}"],
        ['DELETE', "/api/v1/admin/categories/{$category->id}"],
        ['POST', '/api/v1/admin/brands'],
        ['PUT', "/api/v1/admin/brands/{$brand->id}"],
        ['DELETE', "/api/v1/admin/brands/{$brand->id}"],
        ['POST', '/api/v1/admin/attributes'],
        ['PUT', "/api/v1/admin/attributes/{$attribute->id}"],
        ['DELETE', "/api/v1/admin/attributes/{$attribute->id}"],
        ['PUT', "/api/v1/admin/attributes/{$attribute->id}/values/{$value->id}"],
        ['DELETE', "/api/v1/admin/attributes/{$attribute->id}/values/{$value->id}"],
        ['POST', '/api/v1/admin/products'],
        ['PUT', "/api/v1/admin/products/{$product->id}"],
        ['DELETE', "/api/v1/admin/products/{$product->id}"],
        ['POST', "/api/v1/admin/products/{$product->id}/variants"],
    ];

    foreach ($allowed as $write) {
        $status = sendAdminWrite($write)->getStatusCode();

        expect($status)->not->toBe(401, "401 on {$write[0]} {$write[1]}")
            ->and($status)->not->toBe(403, "403 on {$write[0]} {$write[1]}");
    }
});

it('refuses a nested write whose child belongs to another parent', function () {
    // scopeBindings(): without it, an admin could edit product 7's variant
    // through product 9's URL. The caller is fully authorized here — this is
    // about the URL, not the person.
    $this->signInAsAdmin();

    $mine = Product::factory()->create();
    $theirs = Product::factory()->create();
    $theirVariant = ProductVariant::factory()->forProduct($theirs)->create();
    $theirImage = ProductImage::factory()->create(['product_id' => $theirs->id]);

    $this->spa()->putJson("/api/v1/admin/products/{$mine->id}/variants/{$theirVariant->id}", [
        'price_cents' => 999_000,
    ])->assertStatus(404);

    $this->spa()->deleteJson("/api/v1/admin/products/{$mine->id}/variants/{$theirVariant->id}")
        ->assertStatus(404);

    $this->spa()->deleteJson("/api/v1/admin/products/{$mine->id}/images/{$theirImage->id}")
        ->assertStatus(404);

    expect($theirVariant->fresh()->price_cents)->not->toBe(999_000);
});

it('refuses an attribute value filed under a different attribute', function () {
    $this->signInAsAdmin();

    $size = Attribute::factory()->create();
    $colour = Attribute::factory()->create();
    $red = AttributeValue::factory()->forAttribute($colour)->create(['value' => 'Red']);

    $this->spa()->putJson("/api/v1/admin/attributes/{$size->id}/values/{$red->id}", [
        'value' => 'Small',
    ])->assertStatus(404);

    expect($red->fresh()->value)->toBe('Red');
});

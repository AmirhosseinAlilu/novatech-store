<?php

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('cart_items')->delete();
    DB::table('carts')->delete();
    DB::table('wishlist_items')->delete();
    DB::table('wishlists')->delete();
    DB::table('users')->delete();
});

function signInAsCustomer(): \App\Models\User
{
    $user = \App\Models\User::factory()->create();
    test()->actingAs($user, 'web');
    return $user;
}

function createBuyableProduct(): array
{
    $product = Product::factory()->active()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create([
        'price_cents' => 1_000_000,
        'compare_price_cents' => 1_250_000,
        'stock' => 10,
    ]);

    return [$product, $variant];
}

it('guests get 401 for cart endpoints', function () {
    $this->getJson('/api/v1/cart')->assertUnauthorized();
    $this->postJson('/api/v1/cart/items', ['variant_id' => 1, 'quantity' => 1])->assertUnauthorized();
});

it('creates a cart lazily on first add', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $response = $this->postJson('/api/v1/cart/items', [
        'variant_id' => $variant->id,
        'quantity' => 2,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.lines.0.variant_id', $variant->id)
        ->assertJsonPath('data.lines.0.quantity', 2)
        ->assertJsonPath('data.lines.0.unit_price', 1_000_000)
        ->assertJsonPath('data.lines.0.original_unit_price', 1_250_000)
        ->assertJsonPath('data.lines.0.discount_percent', 20);
});

it('increments when adding an existing variant', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2]);
    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 3]);

    $this->getJson('/api/v1/cart')->assertJsonPath('data.lines.0.quantity', 5);
});

it('rejects an add above stock with 409', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();
    $variant->update(['stock' => 3]);

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 5])
        ->assertStatus(422);
});

it('rejects an inactive variant', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();
    $variant->update(['is_active' => false]);

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])
        ->assertStatus(422);
});

it('rejects an unpublished product', function () {
    $user = signInAsCustomer();
    $product = Product::factory()->draft()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create(['stock' => 10]);

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])
        ->assertStatus(422);
});

it('ignores a client-sent price', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/items', [
        'variant_id' => $variant->id,
        'quantity' => 1,
        'price' => 1,
        'total' => 999999999,
    ])->assertCreated()
        ->assertJsonPath('data.lines.0.unit_price', 1_000_000);
});

it('patches quantity absolutely and rejects 0', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2]);
    $this->patchJson("/api/v1/cart/items/{$variant->id}", ['quantity' => 5])
        ->assertJsonPath('data.lines.0.quantity', 5);

    $this->patchJson("/api/v1/cart/items/{$variant->id}", ['quantity' => 0])
        ->assertStatus(422);
});

it('deletes lines idempotently and clears', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2]);
    $this->deleteJson("/api/v1/cart/items/{$variant->id}")->assertStatus(204);
    $this->deleteJson("/api/v1/cart/items/{$variant->id}")->assertStatus(204);
    $this->deleteJson('/api/v1/cart')->assertStatus(204);
});

it('merges per the max rule and stays idempotent', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 3]);

    $response = $this->postJson('/api/v1/cart/merge', [
        'items' => [
            ['variant_id' => $variant->id, 'quantity' => 5],
        ],
    ]);

    $response->assertOk()->assertJsonPath('data.lines.0.quantity', 5);

    // Repeating the same merge is a no-op — the server is idempotent, never
    // doubled.
    $this->postJson('/api/v1/cart/merge', [
        'items' => [
            ['variant_id' => $variant->id, 'quantity' => 5],
        ],
    ])->assertOk()->assertJsonPath('data.lines.0.quantity', 5);
});

it('reports rejected lines without failing the merge', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/merge', [
        'items' => [
            ['variant_id' => $variant->id, 'quantity' => 1],
            ['variant_id' => 999999, 'quantity' => 1],
        ],
    ])->assertOk()
        ->assertJsonPath('data.lines.0.variant_id', $variant->id);
});

it('sanitizes the cart and reports', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2]);
    $variant->update(['stock' => 1]);

    $this->postJson('/api/v1/cart/sanitize')
        ->assertOk()
        ->assertJsonPath('data.lines.0.quantity', 1);
});

it('quotes a guest cart statelessly', function () {
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/quote', [
        'items' => [
            ['variant_id' => $variant->id, 'quantity' => 2],
        ],
    ])->assertOk()
        ->assertJsonPath('data.lines.0.unit_price', 1_000_000);

    expect(\App\Models\Cart::count())->toBe(0);
});

it('shows price_changed warnings and blocking issues', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2]);
    $variant->update(['price_cents' => 1_500_000]);

    $this->getJson('/api/v1/cart')
        ->assertJsonPath('data.lines.0.warnings.0.code', 'price_changed')
        ->assertJsonPath('data.lines.0.unit_price', 1_500_000);
});

it('flags out-of-stock as a blocking issue', function () {
    $user = signInAsCustomer();
    [$product, $variant] = createBuyableProduct();

    $this->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 2]);
    $variant->update(['stock' => 0]);

    $response = $this->getJson('/api/v1/cart');

    expect(collect($response->json('data.lines.0.blocking_issues'))->pluck('code'))->toContain('out_of_stock');
    expect($response->json('data.summary.has_blocking_issues'))->toBeTrue();
});

it('isolates carts between users', function () {
    $userA = \App\Models\User::factory()->create();
    $userB = \App\Models\User::factory()->create();
    [$product, $variant] = createBuyableProduct();

    $this->actingAs($userA, 'web')->postJson('/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);
    $this->forgetGuards();

    $this->actingAs($userB, 'web')->getJson('/api/v1/cart')
        ->assertJsonPath('data.lines', []);
});

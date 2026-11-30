<?php

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    DB::table('wishlist_items')->delete();
    DB::table('wishlists')->delete();
    DB::table('users')->delete();
});

function signInAsCustomerForWishlist(): \App\Models\User
{
    $user = \App\Models\User::factory()->create();
    test()->actingAs($user, 'web');
    return $user;
}

it('guests get 401 for wishlist endpoints', function () {
    $this->getJson('/api/v1/wishlist')->assertUnauthorized();
    $this->postJson('/api/v1/wishlist/items', ['product_id' => 1])->assertUnauthorized();
});

it('adds a product to the wishlist', function () {
    signInAsCustomerForWishlist();
    $product = Product::factory()->active()->create();

    $this->postJson('/api/v1/wishlist/items', ['product_id' => $product->id])
        ->assertCreated()
        ->assertJsonPath('data.product_ids', [$product->id]);
});

it('is idempotent on add', function () {
    signInAsCustomerForWishlist();
    $product = Product::factory()->active()->create();

    $this->postJson('/api/v1/wishlist/items', ['product_id' => $product->id]);
    $this->postJson('/api/v1/wishlist/items', ['product_id' => $product->id])->assertCreated();

    expect(\App\Models\WishlistItem::count())->toBe(1);
});

it('hides unpublished products from the list', function () {
    $user = signInAsCustomerForWishlist();
    $product = Product::factory()->active()->create();
    $draft = Product::factory()->draft()->create();

    $user->wishlist()->firstOrCreate(['user_id' => $user->id])->items()->create(['product_id' => $product->id]);
    $user->wishlist->items()->create(['product_id' => $draft->id]);

    $this->getJson('/api/v1/wishlist')
        ->assertJsonCount(1, 'data');
});

it('exposes just the ids', function () {
    $user = signInAsCustomerForWishlist();
    $product = Product::factory()->active()->create();

    $user->wishlist()->firstOrCreate(['user_id' => $user->id])->items()->create(['product_id' => $product->id]);

    $this->getJson('/api/v1/wishlist/ids')
        ->assertJsonPath('data.product_ids', [$product->id]);
});

it('removes a product idempotently', function () {
    $user = signInAsCustomerForWishlist();
    $product = Product::factory()->active()->create();

    $user->wishlist()->firstOrCreate(['user_id' => $user->id])->items()->create(['product_id' => $product->id]);

    $this->deleteJson("/api/v1/wishlist/items/{$product->id}")->assertStatus(204);
    $this->deleteJson("/api/v1/wishlist/items/{$product->id}")->assertStatus(204);
});

it('moves to cart automatically for a single-variant product', function () {
    $user = signInAsCustomerForWishlist();
    $product = Product::factory()->active()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create(['stock' => 5]);

    $user->wishlist()->firstOrCreate(['user_id' => $user->id])->items()->create(['product_id' => $product->id]);

    $this->postJson("/api/v1/wishlist/items/{$product->id}/move-to-cart")->assertStatus(204);

    expect($user->cart()->first()->items()->where('variant_id', $variant->id)->exists())->toBeTrue();
});

it('requires a variant for a multi-variant product', function () {
    $user = signInAsCustomerForWishlist();
    $product = Product::factory()->active()->create();
    ProductVariant::factory()->forProduct($product)->create(['stock' => 5]);
    ProductVariant::factory()->forProduct($product)->notDefault()->create(['stock' => 5]);

    $user->wishlist()->firstOrCreate(['user_id' => $user->id])->items()->create(['product_id' => $product->id]);

    $this->postJson("/api/v1/wishlist/items/{$product->id}/move-to-cart")
        ->assertStatus(422)
        ->assertJsonPath('errors.0.code', 'variant_required');
});

it('rejects a move for a nonexistent product', function () {
    signInAsCustomerForWishlist();

    $this->postJson('/api/v1/wishlist/items/999999/move-to-cart')->assertNotFound();
});

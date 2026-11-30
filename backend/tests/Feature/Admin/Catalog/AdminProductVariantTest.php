<?php

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Admin product variants
|--------------------------------------------------------------------------
|
| Phase 4 §4 ("The sellable unit is the variant"; unique SKU; active/inactive;
| "prepare the model for future variant-specific prices ... but do not
| implement inventory operations"), §6 (integer rial prices, never trusted from
| the client) and §13 ("SKUs unique; relationships valid; invalid attribute
| combinations rejected; customers cannot modify").
*/

beforeEach(function () {
    $this->signInAsAdmin();
});

/**
 * A product that varies by Size, with M and L available.
 *
 * @return array{0: Product, 1: AttributeValue, 2: AttributeValue}
 */
function sizeVaryingProduct(): array
{
    $size = Attribute::factory()->variant()->create();
    $m = AttributeValue::factory()->forAttribute($size)->create(['value' => 'M']);
    $l = AttributeValue::factory()->forAttribute($size)->create(['value' => 'L']);

    $product = Product::factory()->create();
    $product->attributes()->sync([$size->id]);

    return [$product, $m, $l];
}

it('adds a variant to an existing product', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->forProduct($product)->create(['is_default' => true]);

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'GS24-256',
        'price_cents' => 52_000_000,
        'compare_price_cents' => 55_000_000,
    ])->assertStatus(201)
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.sku', 'GS24-256')
        ->assertJsonPath('data.price_cents', 52_000_000)
        ->assertJsonPath('data.product_id', $product->id)
        ->assertJsonPath('data.is_active', true)
        // The existing default keeps the flag: a new variant does not silently
        // become what a bare "add to cart" picks.
        ->assertJsonPath('data.is_default', false)
        ->assertJsonPath('errors', []);

    expect($product->variants()->count())->toBe(2);
});

it('promotes the first variant of a product that has no default', function () {
    // The invariant is "exactly one default per product". A product that lost
    // its default — however it got that way — is repaired by the next write
    // rather than left unbuyable.
    $product = Product::factory()->create();
    ProductVariant::factory()->forProduct($product)->create(['is_default' => false]);

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'ONLY-2',
        'price_cents' => 1_000,
    ])->assertStatus(201)
        ->assertJsonPath('data.is_default', true);
});

it('moves the default when a new variant claims it', function () {
    $product = Product::factory()->create();
    $oldDefault = ProductVariant::factory()->forProduct($product)->create(['is_default' => true]);

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'NEW-DEFAULT',
        'price_cents' => 1_000,
        'is_default' => true,
    ])->assertStatus(201)
        ->assertJsonPath('data.is_default', true);

    expect($oldDefault->fresh()->is_default)->toBeFalse()
        ->and($product->variants()->where('is_default', true)->count())->toBe(1);
});

it('refuses a duplicate sku', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->create(['sku' => 'TAKEN-1']);

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'TAKEN-1',
        'price_cents' => 1_000,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'sku');
});

it('refuses a sku held by a soft-deleted variant', function () {
    // A deleted variant's SKU stays reserved: a historical order line may still
    // name it, and MySQL's index holds it regardless.
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->create(['sku' => 'GONE-1']);
    $variant->delete();

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'GONE-1',
        'price_cents' => 1_000,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'sku');
});

it('refuses a duplicate barcode', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->create(['barcode' => '6260000000001']);

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'FRESH-1',
        'price_cents' => 1_000,
        'barcode' => '6260000000001',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'barcode');
});

it('attaches one value per declared axis', function () {
    [$product, $m] = sizeVaryingProduct();

    $response = $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'SHIRT-M',
        'price_cents' => 1_000,
        'attribute_value_ids' => [$m->id],
    ])->assertStatus(201);

    expect($response->json('data.attribute_values.0.value'))->toBe('M');
});

it('refuses a value of an attribute the product does not vary along', function () {
    // Otherwise the variant carries a Colour the product never declared, and
    // the storefront's filter has nothing to match it against.
    $declared = Attribute::factory()->variant()->create();
    $other = Attribute::factory()->variant()->create();
    $blue = AttributeValue::factory()->forAttribute($other)->create(['value' => 'Blue']);

    $product = Product::factory()->create();
    $product->attributes()->sync([$declared->id]);

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'X-1',
        'price_cents' => 1_000,
        'attribute_value_ids' => [$blue->id],
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'attribute_value_ids');
});

it('refuses two values of one attribute on one variant', function () {
    [$product, $m, $l] = sizeVaryingProduct();

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'X-2',
        'price_cents' => 1_000,
        'attribute_value_ids' => [$m->id, $l->id],
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'attribute_value_ids');
});

it('refuses a descriptive value on a variant', function () {
    $material = Attribute::factory()->descriptive()->create();
    $cotton = AttributeValue::factory()->forAttribute($material)->create(['value' => 'Cotton']);

    $product = Product::factory()->create();
    $product->attributes()->sync([$material->id]);

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'X-3',
        'price_cents' => 1_000,
        'attribute_value_ids' => [$cotton->id],
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'attribute_value_ids');
});

it('refuses an attribute value that does not exist', function () {
    [$product] = sizeVaryingProduct();

    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'X-4',
        'price_cents' => 1_000,
        'attribute_value_ids' => [999_999],
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'attribute_value_ids');
});

it('refuses a price that is not a non-negative integer', function () {
    $product = Product::factory()->create();

    foreach (['1.5', -1, 1.5] as $price) {
        $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
            'sku' => 'P-'.$price,
            'price_cents' => $price,
        ])->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'price_cents');
    }
});

it('updates a price and a sku', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create([
        'sku' => 'OLD-1',
        'price_cents' => 10_000,
    ]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}", [
        'sku' => 'NEW-1',
        'price_cents' => 9_500,
    ])->assertOk()
        ->assertJsonPath('data.sku', 'NEW-1')
        ->assertJsonPath('data.price_cents', 9_500)
        // An omitted flag is left alone, not defaulted to false.
        ->assertJsonPath('data.is_active', true);
});

it('refuses a compare price below the price it already has', function () {
    // The request does not change the price, so the comparison has to be made
    // against the stored one — otherwise a "was" price could be set below what
    // the variant actually costs, and the storefront would advertise a rise as
    // a discount.
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create(['price_cents' => 10_000]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}", [
        'compare_price_cents' => 9_000,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'compare_price_cents');

    expect($variant->fresh()->compare_price_cents)->toBeNull();
});

it('accepts a compare price above the stored price', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create(['price_cents' => 10_000]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}", [
        'compare_price_cents' => 12_000,
    ])->assertOk()
        ->assertJsonPath('data.compare_price_cents', 12_000);
});

it('clears a compare price when sent null', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create([
        'price_cents' => 10_000,
        'compare_price_cents' => 12_000,
    ]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}", [
        'compare_price_cents' => null,
    ])->assertOk()
        ->assertJsonPath('data.compare_price_cents', null);
});

it('moves the default when a variant claims it', function () {
    $product = Product::factory()->create();
    $first = ProductVariant::factory()->forProduct($product)->create(['is_default' => true]);
    $second = ProductVariant::factory()->forProduct($product)->create(['is_default' => false]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$second->id}", [
        'is_default' => true,
    ])->assertOk()
        ->assertJsonPath('data.is_default', true);

    expect($first->fresh()->is_default)->toBeFalse()
        ->and($second->fresh()->is_default)->toBeTrue()
        ->and($product->variants()->where('is_default', true)->count())->toBe(1);
});

it('does not clear the default when a variant sends is_default false', function () {
    // Demoting outright would leave the product with no default at all.
    // Demoting is done by promoting another variant, not by unsetting this one.
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create(['is_default' => true]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}", [
        'is_default' => false,
    ])->assertOk()
        ->assertJsonPath('data.is_default', true);

    expect($variant->fresh()->is_default)->toBeTrue();
});

it('replaces a variant value set only when one is sent', function () {
    [$product, $m, $l] = sizeVaryingProduct();
    $variant = ProductVariant::factory()->forProduct($product)->create();
    $variant->attributeValues()->sync([$m->id]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}", [
        'attribute_value_ids' => [$l->id],
    ])->assertOk();

    expect($variant->fresh()->attributeValues->pluck('value')->all())->toBe(['L']);

    // Not sent: the value set is untouched, not emptied.
    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}", [
        'price_cents' => 2_000,
    ])->assertOk();

    expect($variant->fresh()->attributeValues->pluck('value')->all())->toBe(['L']);
});

it('honours a string "false" for is_active', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create(['is_active' => true]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}", [
        'is_active' => 'false',
    ])->assertOk();

    expect($variant->fresh()->is_active)->toBeFalse();
});

it('drops a deactivated variant out of the advertised price range', function () {
    // §6: an inactive variant is not buyable, so it must not set a product's
    // price. This is the read-side half of the flag the admin just set.
    $product = Product::factory()->active()->create(['slug' => 'shirt']);
    $cheap = ProductVariant::factory()->forProduct($product)->create(['price_cents' => 5_000]);
    ProductVariant::factory()->forProduct($product)->create(['price_cents' => 50_000]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$cheap->id}", [
        'is_active' => false,
    ])->assertOk();

    $this->forgetGuards();
    $this->getJson('/api/v1/products/shirt')
        ->assertOk()
        ->assertJsonPath('data.min_price_cents', 50_000);
});

it('refuses a duplicate sku on update', function () {
    $product = Product::factory()->create();
    ProductVariant::factory()->create(['sku' => 'TAKEN-1']);
    $mine = ProductVariant::factory()->forProduct($product)->create(['sku' => 'MINE-1']);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$mine->id}", [
        'sku' => 'TAKEN-1',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'sku');

    expect($mine->fresh()->sku)->toBe('MINE-1');
});

it('lets a variant keep its own sku on update', function () {
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create(['sku' => 'MINE-1']);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}", [
        'sku' => 'MINE-1',
        'price_cents' => 3_000,
    ])->assertOk();
});

it('404s an unknown variant', function () {
    $product = Product::factory()->create();

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}/variants/999999", [
        'price_cents' => 1_000,
    ])->assertStatus(404);
});

it('refuses to delete the only variant', function () {
    // §4: the variant is the sellable unit. A product with none is a product
    // nobody can buy, so the admin is told to archive the product instead.
    $product = Product::factory()->create();
    $variant = ProductVariant::factory()->forProduct($product)->create();

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/variants/{$variant->id}")
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('errors.0.field', 'id');

    expect($variant->fresh()->deleted_at)->toBeNull();
});

it('soft-deletes a variant and keeps its sku reserved', function () {
    $product = Product::factory()->create();
    $keep = ProductVariant::factory()->forProduct($product)->create(['is_default' => false]);
    $doomed = ProductVariant::factory()->forProduct($product)->create(['sku' => 'DOOMED-1']);

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/variants/{$doomed->id}")
        ->assertOk()
        ->assertJsonPath('data', null);

    $this->assertSoftDeleted('product_variants', ['id' => $doomed->id]);

    // The SKU is history: still taken, and the surviving variant is unaffected.
    $this->spa()->postJson("/api/v1/admin/products/{$product->id}/variants", [
        'sku' => 'DOOMED-1',
        'price_cents' => 1_000,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'sku');

    expect($keep->fresh()->trashed())->toBeFalse();
});

it('promotes a sibling when the default variant is deleted', function () {
    $product = Product::factory()->create();
    $default = ProductVariant::factory()->forProduct($product)->create(['is_default' => true]);
    $sibling = ProductVariant::factory()->forProduct($product)->create(['is_default' => false]);

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/variants/{$default->id}")
        ->assertOk();

    expect($sibling->fresh()->is_default)->toBeTrue()
        ->and($product->variants()->where('is_default', true)->count())->toBe(1);
});

it('prefers an active sibling when promoting after a delete', function () {
    $product = Product::factory()->create();
    $default = ProductVariant::factory()->forProduct($product)->create(['is_default' => true]);
    $inactive = ProductVariant::factory()->forProduct($product)->inactive()->create(['is_default' => false]);
    $active = ProductVariant::factory()->forProduct($product)->create(['is_default' => false]);

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/variants/{$default->id}")
        ->assertOk();

    expect($active->fresh()->is_default)->toBeTrue()
        ->and($inactive->fresh()->is_default)->toBeFalse();
});

it('leaves a deleted variant\'s images in place', function () {
    // The image rows point at a variant that is now hidden, so they read as
    // product images rather than disappearing. Deleting media as a side effect
    // of a variant edit would destroy files nobody asked to remove.
    $product = Product::factory()->create();
    $keep = ProductVariant::factory()->forProduct($product)->create();
    $doomed = ProductVariant::factory()->forProduct($product)->create();
    $image = ProductImage::factory()->forVariant($doomed)->create();

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/variants/{$doomed->id}")
        ->assertOk();

    expect(ProductImage::query()->whereKey($image->id)->exists())->toBeTrue()
        ->and($image->fresh()->variant)->toBeNull();
});

it('hides a deleted variant from the public product detail', function () {
    $product = Product::factory()->active()->create(['slug' => 'shirt']);
    $keep = ProductVariant::factory()->forProduct($product)->create();
    $doomed = ProductVariant::factory()->forProduct($product)->create();

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}/variants/{$doomed->id}")
        ->assertOk();

    $this->forgetGuards();

    $response = $this->getJson('/api/v1/products/shirt')->assertOk()->assertJsonCount(1, 'data.variants');

    expect($response->json('data.variants.0.id'))->toBe($keep->id);
});

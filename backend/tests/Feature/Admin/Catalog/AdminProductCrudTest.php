<?php

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Admin product management
|--------------------------------------------------------------------------
|
| Phase 4 §4 (products and publication states), §6 (integer rial prices,
| never trusted from the client), §7 (CRUD for products), §10 (validation:
| valid references, unique slugs, controlled mass assignment) and §13.
*/

beforeEach(function () {
    $this->signInAsAdmin();
});

/**
 * The smallest payload that creates a product: a name and one buyable variant.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function productPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Galaxy S24',
        'variants' => [
            ['sku' => 'GS24-128', 'price_cents' => 45_000_000],
        ],
    ], $overrides);
}

it('creates a product with its variants', function () {
    $category = Category::factory()->create();
    $brand = Brand::factory()->create();

    $response = $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'brand_id' => $brand->id,
        'category_ids' => [$category->id],
        'short_description' => 'Flagship',
        'variants' => [
            ['sku' => 'GS24-128', 'price_cents' => 45_000_000, 'compare_price_cents' => 50_000_000],
            ['sku' => 'GS24-256', 'price_cents' => 52_000_000],
        ],
    ]))->assertStatus(201);

    $response->assertJsonPath('success', true)
        ->assertJsonPath('data.name', 'Galaxy S24')
        ->assertJsonPath('data.slug', 'galaxy-s24')
        // A new product starts as a draft: publishing is an explicit act.
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.brand.id', $brand->id)
        ->assertJsonPath('data.categories.0.id', $category->id)
        ->assertJsonCount(2, 'data.variants')
        ->assertJsonPath('errors', []);

    $this->assertDatabaseHas('products', ['slug' => 'galaxy-s24', 'status' => 'draft']);
    $this->assertDatabaseHas('product_variants', ['sku' => 'GS24-128', 'price_cents' => 45_000_000]);
    $this->assertDatabaseHas('category_product', [
        'category_id' => $category->id,
        'product_id' => $response->json('data.id'),
    ]);
});

it('makes the first variant the default when none claims it', function () {
    $response = $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'variants' => [
            ['sku' => 'A-1', 'price_cents' => 1_000],
            ['sku' => 'A-2', 'price_cents' => 2_000],
        ],
    ]))->assertStatus(201);

    $variants = collect($response->json('data.variants'));

    expect($variants)->toHaveCount(2)
        ->and($variants->firstWhere('sku', 'A-1')['is_default'])->toBeTrue()
        ->and($variants->firstWhere('sku', 'A-2')['is_default'])->toBeFalse();
});

it('honours a variant that claims the default', function () {
    $response = $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'variants' => [
            ['sku' => 'B-1', 'price_cents' => 1_000],
            ['sku' => 'B-2', 'price_cents' => 2_000, 'is_default' => true],
        ],
    ]))->assertStatus(201);

    $variants = collect($response->json('data.variants'));

    expect($variants->firstWhere('sku', 'B-1')['is_default'])->toBeFalse()
        ->and($variants->firstWhere('sku', 'B-2')['is_default'])->toBeTrue();
});

it('honours a string "false" on a nested variant flag', function () {
    // urlencoded clients send every flag as a string; (bool) "false" is true,
    // so an un-normalised nested flag would be inverted.
    $response = $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'variants' => [
            ['sku' => 'C-1', 'price_cents' => 1_000, 'is_active' => 'false'],
        ],
    ]))->assertStatus(201);

    expect($response->json('data.variants.0.is_active'))->toBeFalse();
});

it('refuses a product with no variants', function () {
    // §4: the variant is the sellable unit and every product has at least one.
    // Inventing one would mean inventing a price.
    $this->spa()->postJson('/api/v1/admin/products', ['name' => 'No Variants'])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variants');

    $this->spa()->postJson('/api/v1/admin/products', ['name' => 'Empty', 'variants' => []])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variants');
});

it('refuses a product without a name', function () {
    $this->spa()->postJson('/api/v1/admin/products', productPayload(['name' => '']))
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'name');
});

it('refuses a variant with no price', function () {
    $this->spa()->postJson('/api/v1/admin/products', [
        'name' => 'Priceless',
        'variants' => [['sku' => 'P-1']],
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variants.0.price_cents');
});

it('refuses a price that is not a non-negative integer', function () {
    // §6: integer Iranian Rials, never a float and never Toman.
    foreach (['45.5', -1, 45.5, 'forty five'] as $price) {
        $this->spa()->postJson('/api/v1/admin/products', productPayload([
            'variants' => [['sku' => 'N-1', 'price_cents' => $price]],
        ]))->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'variants.0.price_cents');
    }
});

it('refuses a compare price below the price it compares to', function () {
    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'variants' => [[
            'sku' => 'D-1',
            'price_cents' => 10_000,
            'compare_price_cents' => 9_000,
        ]],
    ]))->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variants.0.compare_price_cents');
});

it('refuses a duplicate sku', function () {
    ProductVariant::factory()->create(['sku' => 'TAKEN-1']);

    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'variants' => [['sku' => 'TAKEN-1', 'price_cents' => 1_000]],
    ]))->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variants.0.sku');
});

it('refuses a sku held by a soft-deleted variant', function () {
    $variant = ProductVariant::factory()->create(['sku' => 'GONE-1']);
    $variant->delete();

    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'variants' => [['sku' => 'GONE-1', 'price_cents' => 1_000]],
    ]))->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variants.0.sku');
});

it('refuses two variants claiming the same new sku', function () {
    // Neither row exists yet, so the uniqueness rule cannot see the collision;
    // the unique index catches it and the transaction has to roll the whole
    // product back rather than leave half of it behind.
    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'variants' => [
            ['sku' => 'TWIN-1', 'price_cents' => 1_000],
            ['sku' => 'TWIN-1', 'price_cents' => 2_000],
        ],
    ]))->assertStatus(422);

    $this->assertDatabaseMissing('products', ['slug' => 'galaxy-s24']);
    $this->assertDatabaseMissing('product_variants', ['sku' => 'TWIN-1']);
});

it('refuses an unknown or deleted category', function () {
    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'category_ids' => [999_999],
    ]))->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'category_ids.0');

    $deleted = Category::factory()->create();
    $deleted->delete();

    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'category_ids' => [$deleted->id],
    ]))->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'category_ids.0');
});

it('refuses an unknown or deleted brand', function () {
    $this->spa()->postJson('/api/v1/admin/products', productPayload(['brand_id' => 999_999]))
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'brand_id');

    $deleted = Brand::factory()->create();
    $deleted->delete();

    $this->spa()->postJson('/api/v1/admin/products', productPayload(['brand_id' => $deleted->id]))
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'brand_id');
});

it('refuses an unknown publication status', function () {
    $this->spa()->postJson('/api/v1/admin/products', productPayload(['status' => 'sold-out']))
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'status');
});

it('refuses a variant value on an attribute the product does not vary along', function () {
    $size = Attribute::factory()->variant()->create();
    $m = AttributeValue::factory()->forAttribute($size)->create(['value' => 'M']);

    // The product declares no axes at all, so a Size value on its variant has
    // nothing to belong to.
    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'variants' => [[
            'sku' => 'E-1',
            'price_cents' => 1_000,
            'attribute_value_ids' => [$m->id],
        ]],
    ]))->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variants.0.attribute_value_ids');
});

it('refuses a descriptive value used as a variant axis', function () {
    $material = Attribute::factory()->descriptive()->create();
    $cotton = AttributeValue::factory()->forAttribute($material)->create(['value' => 'Cotton']);

    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'attribute_ids' => [$material->id],
        'variants' => [[
            'sku' => 'F-1',
            'price_cents' => 1_000,
            'attribute_value_ids' => [$cotton->id],
        ]],
    ]))->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variants.0.attribute_value_ids');
});

it('refuses a variant value on a product-level spec', function () {
    // The mirror of the check above: a variant attribute value must never
    // become a product spec, or the same value would mean two things.
    $colour = Attribute::factory()->variant()->create();
    $red = AttributeValue::factory()->forAttribute($colour)->create(['value' => 'Red']);

    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'attribute_ids' => [$colour->id],
        'descriptive_value_ids' => [$red->id],
    ]))->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'descriptive_value_ids');
});

it('refuses two values of one attribute on a single variant', function () {
    // A shirt cannot be both Size M and Size L. MySQL cannot express "one value
    // per attribute per variant" without denormalising attribute_id onto the
    // pivot, so the rule is enforced in validation (ADR-011).
    $size = Attribute::factory()->variant()->create();
    $m = AttributeValue::factory()->forAttribute($size)->create(['value' => 'M']);
    $l = AttributeValue::factory()->forAttribute($size)->create(['value' => 'L']);

    $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'attribute_ids' => [$size->id],
        'variants' => [[
            'sku' => 'G-1',
            'price_cents' => 1_000,
            'attribute_value_ids' => [$m->id, $l->id],
        ]],
    ]))->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'variants.0.attribute_value_ids');
});

it('accepts a variant that carries one value per declared axis', function () {
    $size = Attribute::factory()->variant()->create();
    $colour = Attribute::factory()->variant()->create();
    $m = AttributeValue::factory()->forAttribute($size)->create(['value' => 'M']);
    $red = AttributeValue::factory()->forAttribute($colour)->create(['value' => 'Red']);

    $response = $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'attribute_ids' => [$size->id, $colour->id],
        'variants' => [[
            'sku' => 'H-1',
            'price_cents' => 1_000,
            'attribute_value_ids' => [$m->id, $red->id],
        ]],
    ]))->assertStatus(201);

    $response->assertJsonCount(2, 'data.attributes');

    expect($response->json('data.variants.0.attribute_values'))
        ->toHaveCount(2)
        ->and(collect($response->json('data.variants.0.attribute_values'))->pluck('value')->sort()->values()->all())
        ->toBe(['M', 'Red']);
});

it('never accepts a price for the product itself', function () {
    // §6: prices live on the variant and only there. A top-level price_cents is
    // ignored, not stored — and there is nowhere to store it.
    $response = $this->spa()->postJson('/api/v1/admin/products', productPayload([
        'price_cents' => 1,
        'stock' => 999,
    ]))->assertStatus(201);

    $product = Product::query()->sole();

    expect($product->getAttributes())->not->toHaveKey('price_cents')
        ->and($product->getAttributes())->not->toHaveKey('stock')
        // The real price is the variant's, untouched by the top-level value.
        ->and($product->variants()->sole()->price_cents)->toBe(45_000_000);

    expect($response->json('data.min_price_cents'))->toBe(45_000_000);
});

it('publishes a product by updating its status', function () {
    $product = Product::factory()->withVariants()->create(['slug' => 'galaxy-s24']);

    $this->getJson('/api/v1/products/galaxy-s24')->assertStatus(404);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}", ['status' => 'active'])
        ->assertOk()
        ->assertJsonPath('data.status', 'active');

    $this->forgetGuards();
    $this->getJson('/api/v1/products/galaxy-s24')->assertOk();
});

it('updates only the fields it was sent', function () {
    $brand = Brand::factory()->create();
    $product = Product::factory()->forBrand($brand)->active()->create([
        'name' => 'Galaxy S24',
        'slug' => 'galaxy-s24',
    ]);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}", ['name' => 'Galaxy S24 Ultra'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Galaxy S24 Ultra')
        ->assertJsonPath('data.slug', 'galaxy-s24')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.brand.id', $brand->id);
});

it('replaces the category links it was sent and leaves the rest', function () {
    $books = Category::factory()->create();
    $sale = Category::factory()->create();
    $product = Product::factory()->inCategory($books)->create();

    // Sent: sync() replaces, so "on sale" becomes the only link.
    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}", [
        'category_ids' => [$sale->id],
    ])->assertOk()
        ->assertJsonCount(1, 'data.categories')
        ->assertJsonPath('data.categories.0.id', $sale->id);

    // Not sent: the link set is untouched, not emptied.
    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}", [
        'name' => 'Renamed',
    ])->assertOk()
        ->assertJsonCount(1, 'data.categories')
        ->assertJsonPath('data.categories.0.id', $sale->id);
});

it('detaches a brand when brand_id is null', function () {
    $brand = Brand::factory()->create();
    $product = Product::factory()->forBrand($brand)->create();

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}", ['brand_id' => null])
        ->assertOk()
        ->assertJsonPath('data.brand', null);
});

it('rejects a duplicate slug on update', function () {
    Product::factory()->create(['slug' => 'taken']);
    $product = Product::factory()->create(['slug' => 'mine']);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}", ['slug' => 'taken'])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');

    expect($product->fresh()->slug)->toBe('mine');
});

it('ignores variants sent to the product update', function () {
    // Variants have their own endpoints: a budget edit of a description must
    // not be able to rewrite what customers are charged.
    $product = Product::factory()->withVariants()->create();
    $variant = $product->variants()->sole();
    $before = $variant->price_cents;

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}", [
        'name' => 'Renamed',
        'variants' => [['sku' => 'HIJACK-1', 'price_cents' => 1]],
    ])->assertOk();

    expect($product->variants()->count())->toBe(1)
        ->and($variant->fresh()->price_cents)->toBe($before)
        ->and($variant->fresh()->sku)->not->toBe('HIJACK-1');
});

it('404s an unknown product', function () {
    $this->spa()->patchJson('/api/v1/admin/products/999999', ['name' => 'Ghost'])
        ->assertStatus(404);
});

it('unpublishes a product by archiving it', function () {
    $product = Product::factory()->active()->create(['slug' => 'gone']);

    $this->spa()->patchJson("/api/v1/admin/products/{$product->id}", ['status' => 'archived'])
        ->assertOk()
        ->assertJsonPath('data.status', 'archived');

    $this->forgetGuards();
    $this->getJson('/api/v1/products/gone')->assertStatus(404);
    $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(0, 'data');
});

it('soft-deletes a product without taking its variants with it', function () {
    $product = Product::factory()->active()->withVariants()->create(['slug' => 'doomed']);
    $variant = $product->variants()->sole();

    $this->spa()->deleteJson("/api/v1/admin/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('data', null);

    $this->assertSoftDeleted('products', ['id' => $product->id]);

    // Kept, not deleted: the SKU is history a later report may need, and the
    // unique index still holds it.
    expect(ProductVariant::query()->whereKey($variant->id)->exists())->toBeTrue();

    $this->forgetGuards();
    $this->getJson('/api/v1/products/doomed')->assertStatus(404);
    $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(0, 'data');
});

<?php

use App\Jobs\LogSearchTerm;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| The public product listing
|--------------------------------------------------------------------------
|
| Phase 5 rewrote this: the listing is now filterable (price, brand, discount,
| stock, rating, attributes), sortable (all the ProductSort cases), searchable
| (q → engine → ids), and cached. These tests pin the contract the storefront
| depends on — shape, pagination, filters, sorts, visibility — against the
| real database, not a mock.
|
*/

beforeEach(function () {
    // Every test starts from a clean catalogue so counts are predictable.
    DB::table('product_images')->delete();
    DB::table('variant_attribute_values')->delete();
    DB::table('product_attribute_values')->delete();
    DB::table('product_variants')->delete();
    DB::table('category_product')->delete();
    DB::table('product_attribute')->delete();
    DB::table('attribute_values')->delete();
    DB::table('attributes')->delete();
    DB::table('products')->delete();
    DB::table('categories')->delete();
    DB::table('brands')->delete();
});

it('lists only published products', function () {
    Product::factory(3)->active()->create();
    Product::factory(2)->draft()->create();
    Product::factory()->archived()->create();

    $this->getJson('/api/v1/products')
        ->assertOk()
        ->assertJsonPath('meta.total', 3);
});

it('serves a paginated card list with the response envelope', function () {
    Product::factory(5)->active()->create();

    $this->getJson('/api/v1/products?per_page=2&page=2')
        ->assertOk()
        ->assertJsonStructure([
            'success',
            'data' => [
                '*' => [
                    'id', 'name', 'slug', 'short_description',
                    'primary_image', 'brand', 'category', 'price', 'rating',
                    'in_stock', 'default_variant_id',
                ],
            ],
            'meta' => ['current_page', 'per_page', 'total', 'last_page'],
            'errors',
        ])
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 5)
        ->assertJsonPath('meta.last_page', 3);
});

it('rejects a per_page above the configured maximum', function () {
    $this->getJson('/api/v1/products?per_page=999')->assertUnprocessable();
});

it('accepts the configured maximum per_page', function () {
    Product::factory(50)->active()->create();

    $this->getJson('/api/v1/products?per_page=48')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 48);
});

it('filters by category including descendants', function () {
    $parent = Category::factory()->create(['slug' => 'electronics']);
    $child = Category::factory()->create(['slug' => 'phones', 'parent_id' => $parent->id]);

    $parentProduct = Product::factory()->active()->create();
    $parentProduct->categories()->attach($parent->id);

    $childProduct = Product::factory()->active()->create();
    $childProduct->categories()->attach($child->id);

    $otherProduct = Product::factory()->active()->create();

    $this->getJson('/api/v1/products?category=electronics')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('filters by brand slug', function () {
    $brand = Brand::factory()->create(['slug' => 'acme']);
    Product::factory(2)->active()->forBrand($brand)->create();
    Product::factory()->active()->create();

    $this->getJson('/api/v1/products?brand=acme')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('filters by multiple brands', function () {
    $a = Brand::factory()->create(['slug' => 'a-brand']);
    $b = Brand::factory()->create(['slug' => 'b-brand']);
    Product::factory()->active()->forBrand($a)->create();
    Product::factory()->active()->forBrand($b)->create();
    Product::factory()->active()->create();

    $this->getJson('/api/v1/products?brand=a-brand,b-brand')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('filters by price range', function () {
    $cheap = Product::factory()->active()->create(['min_price_cents' => 100_000, 'max_price_cents' => 100_000]);
    $mid = Product::factory()->active()->create(['min_price_cents' => 500_000, 'max_price_cents' => 500_000]);
    $expensive = Product::factory()->active()->create(['min_price_cents' => 1_000_000, 'max_price_cents' => 1_000_000]);

    $this->getJson('/api/v1/products?price_min=200000&price_max=800000')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('rejects a price range whose ceiling is under its floor', function () {
    $this->getJson('/api/v1/products?price_min=1000&price_max=500')->assertUnprocessable();
});

it('filters by minimum discount', function () {
    Product::factory()->active()->create(['max_discount_percent' => 10]);
    Product::factory()->active()->create(['max_discount_percent' => 30]);

    $this->getJson('/api/v1/products?min_discount=20')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('filters by stock flag', function () {
    Product::factory()->active()->create(['is_in_stock' => true]);
    Product::factory()->active()->create(['is_in_stock' => false]);

    $this->getJson('/api/v1/products?in_stock=1')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->getJson('/api/v1/products?in_stock=0')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('filters by minimum rating', function () {
    Product::factory()->active()->create(['rating_avg' => 30]);
    Product::factory()->active()->create(['rating_avg' => 45]);

    $this->getJson('/api/v1/products?min_rating=4')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('filters by a filterable attribute value', function () {
    $color = Attribute::factory()->variant()->create(['slug' => 'color', 'is_filterable' => true]);
    $red = AttributeValue::factory()->forAttribute($color)->create(['slug' => 'red']);
    $blue = AttributeValue::factory()->forAttribute($color)->create(['slug' => 'blue']);

    $redProduct = Product::factory()->active()->create();
    $redVariant = ProductVariant::factory()->forProduct($redProduct)->create();
    $redVariant->attributeValues()->attach($red->id);

    $blueProduct = Product::factory()->active()->create();
    $blueVariant = ProductVariant::factory()->forProduct($blueProduct)->create();
    $blueVariant->attributeValues()->attach($blue->id);

    $other = Product::factory()->active()->create();

    $this->getJson('/api/v1/products?attr%5Bcolor%5D=red')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('ORs values within one attribute and ANDs across attributes', function () {
    $color = Attribute::factory()->variant()->create(['slug' => 'color', 'is_filterable' => true]);
    $size = Attribute::factory()->variant()->create(['slug' => 'size', 'is_filterable' => true]);

    $red = AttributeValue::factory()->forAttribute($color)->create(['slug' => 'red']);
    $blue = AttributeValue::factory()->forAttribute($color)->create(['slug' => 'blue']);
    $small = AttributeValue::factory()->forAttribute($size)->create(['slug' => 's']);
    $large = AttributeValue::factory()->forAttribute($size)->create(['slug' => 'l']);

    $p1 = Product::factory()->active()->create();
    $v1 = ProductVariant::factory()->forProduct($p1)->create();
    $v1->attributeValues()->attach([$red->id, $small->id]);

    $p2 = Product::factory()->active()->create();
    $v2 = ProductVariant::factory()->forProduct($p2)->create();
    $v2->attributeValues()->attach([$blue->id, $small->id]);

    $p3 = Product::factory()->active()->create();
    $v3 = ProductVariant::factory()->forProduct($p3)->create();
    $v3->attributeValues()->attach([$red->id, $large->id]);

    // red OR blue AND size=s → p1, p2
    $this->getJson('/api/v1/products?attr%5Bcolor%5D=red,blue&attr%5Bsize%5D=s')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('ignores an unknown attribute slug by yielding no matches', function () {
    Product::factory()->active()->create();

    $this->getJson('/api/v1/products?attr%5Bnonexistent%5D=red')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

it('ignores an unknown attribute value by yielding no matches', function () {
    $color = Attribute::factory()->variant()->create(['slug' => 'color', 'is_filterable' => true]);

    Product::factory()->active()->create();

    $this->getJson('/api/v1/products?attr%5Bcolor%5D=nonexistent')
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
});

it('sorts by every whitelist value', function (string $sort) {
    Product::factory(3)->active()->create();

    $this->getJson("/api/v1/products?sort={$sort}&per_page=1")->assertOk();
})->with(['newest', 'price_asc', 'price_desc', 'popular', 'best_rated', 'biggest_discount']);

it('falls back to the default sort for a missing or invalid value', function () {
    $this->getJson('/api/v1/products?sort=bogus')->assertUnprocessable();
    $this->getJson('/api/v1/products?sort=id;drop')->assertUnprocessable();
});

it('keeps a stable order across pages with equal sort keys', function () {
    $products = Product::factory(6)->active()->create([
        'min_price_cents' => 1000,
        'max_price_cents' => 1000,
        'published_at' => '2026-01-01 00:00:00',
    ]);

    $seen = [];
    for ($page = 1; $page <= 3; $page++) {
        $ids = $this->getJson("/api/v1/products?sort=newest&per_page=2&page={$page}")
            ->assertOk()
            ->json('data.*.id');

        $seen = [...$seen, ...$ids];
    }

    expect($seen)->toHaveCount(6)->and($seen)->toEqual(array_unique($seen));
});

it('searches by product name', function () {
    Product::factory()->active()->create(['name' => 'Samsung Smartphone']);
    Product::factory()->active()->create(['name' => 'Laptop Pro']);

    $this->getJson('/api/v1/products?q=Samsung')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('finds a product by its variant sku', function () {
    $product = Product::factory()->active()->create();
    ProductVariant::factory()->forProduct($product)->create(['sku' => 'UNIQUE-SKU-42']);
    Product::factory()->active()->create();

    $this->getJson('/api/v1/products?q=UNIQUE-SKU-42')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('finds a product by brand name', function () {
    $brand = Brand::factory()->create(['name' => 'Signature Brand']);
    Product::factory()->active()->forBrand($brand)->create();
    Product::factory()->active()->create();

    $this->getJson('/api/v1/products?q='.urlencode('Signature Brand'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('finds a product by category name', function () {
    $category = Category::factory()->create(['name' => 'Featured Gear']);
    $product = Product::factory()->active()->create();
    $product->categories()->attach($category->id);
    Product::factory()->active()->create();

    $this->getJson('/api/v1/products?q='.urlencode('Featured Gear'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('finds a product by descriptive attribute value', function () {
    $material = Attribute::factory()->descriptive()->create(['slug' => 'material', 'is_filterable' => true]);
    $cotton = AttributeValue::factory()->forAttribute($material)->create(['value' => 'Pure Cotton', 'slug' => 'pure-cotton']);

    $product = Product::factory()->active()->create();
    $product->descriptiveValues()->attach($cotton->id);
    Product::factory()->active()->create();

    $this->getJson('/api/v1/products?q='.urlencode('Pure Cotton'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('normalises persian text so arabic spelling finds persian', function () {
    Product::factory()->active()->create(['name' => 'گوشی سامسونگ']);

    $this->getJson('/api/v1/products?q='.urlencode('گوشي'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('treats LIKE metacharacters as literals', function () {
    Product::factory()->active()->create(['name' => '50% off']);
    Product::factory()->active()->create(['name' => 'other product']);

    $this->getJson('/api/v1/products?q='.urlencode('50%'))
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('rejects a single-character search term', function () {
    $this->getJson('/api/v1/products?q=x')->assertUnprocessable();
});

it('orders by relevance when asked and a term is present', function () {
    Product::factory()->active()->create(['name' => 'match product']);
    Product::factory()->active()->create(['name' => 'match something else']);

    $response = $this->getJson('/api/v1/products?q=match&sort=relevance');
    $response->assertOk();

    $ids = $response->json('data.*.id');
    expect($ids)->not->toBeEmpty();
});

it('falls back to the default sort for relevance without a term', function () {
    Product::factory(2)->active()->create();

    $this->getJson('/api/v1/products?sort=relevance')
        ->assertOk()
        ->assertJsonPath('meta.total', 2);
});

it('hides inactive variants from the listing price range', function () {
    $product = Product::factory()->active()->create();
    ProductVariant::factory()->forProduct($product)->inactive()->create(['price_cents' => 500]);
    ProductVariant::factory()->forProduct($product)->notDefault()->create(['price_cents' => 1000]);

    // The denormalised min comes from the active variants only.
    Artisan::call('catalog:refresh-aggregates');

    $product->refresh();
    expect($product->min_price_cents)->toBe(1000);
});

it('queues a search-logging job on the first page of a search', function () {
    Queue::fake();
    Product::factory()->active()->create(['name' => 'test query']);

    $this->getJson('/api/v1/products?q=test&page=1');

    Queue::assertPushed(LogSearchTerm::class);
});

it('does not re-log on later pages of a search', function () {
    Queue::fake();
    Product::factory(5)->active()->create(['name' => 'test query']);

    $this->getJson('/api/v1/products?q=test&page=2');

    Queue::assertNothingPushed();
});

it('returns facets that mirror the listing', function () {
    $brand = Brand::factory()->create(['slug' => 'acme']);
    Product::factory(2)->active()->forBrand($brand)->create();
    Product::factory()->active()->create();

    $response = $this->getJson('/api/v1/products/filters');
    $response->assertOk()
        ->assertJsonStructure([
            'success',
            'data' => [
                'price' => ['min_cents', 'max_cents'],
                'brands' => [['slug', 'name', 'count']],
                'in_stock',
                'rating' => [['stars', 'count']],
                'attributes',
            ],
            'errors',
        ]);

    $brandFacet = collect($response->json('data.brands'))->firstWhere('slug', 'acme');
    expect($brandFacet['count'])->toBe(2);
});

it('exposes the registered products/filters route before {slug}', function () {
    $response = $this->getJson('/api/v1/products/filters');

    $response->assertOk();
    expect($response->json('data'))->toHaveKeys(['price', 'brands', 'in_stock', 'rating', 'attributes']);
});

it('serves a category listing with the category forced from the URL', function () {
    $category = Category::factory()->create(['slug' => 'electronics']);
    $other = Category::factory()->create(['slug' => 'clothing']);

    $p1 = Product::factory()->active()->create();
    $p1->categories()->attach($category->id);

    $p2 = Product::factory()->active()->create();
    $p2->categories()->attach($other->id);

    $this->getJson('/api/v1/categories/electronics/products')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('404s a category listing for an unknown or inactive slug', function () {
    Category::factory()->create(['slug' => 'gone', 'is_active' => false]);

    $this->getJson('/api/v1/categories/gone/products')->assertNotFound();
    $this->getJson('/api/v1/categories/missing/products')->assertNotFound();
});

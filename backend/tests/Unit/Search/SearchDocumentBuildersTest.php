<?php

uses(Tests\TestCase::class);

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Search\BrandSearchDocumentBuilder;
use App\Services\Search\CategorySearchDocumentBuilder;
use App\Services\Search\ProductSearchDocumentBuilder;
use App\Services\Search\SearchSettingsBuilder;
use App\Services\Search\SynonymMapBuilder;

it('builds normalized product search documents with SKUs and ranking hints', function () {
    $product = new Product();
    $product->id = 101;
    $product->name = 'Samsung Galaxy S24 Flagship';
    $product->slug = 'samsung-galaxy-s24';
    $product->short_description = 'Flagship smartphone with a 120Hz AMOLED display';
    $product->is_in_stock = true;
    $product->sales_count = 85;
    $product->rating_avg = 47; // 4.7

    // Set relations
    $brand = new Brand(['name' => 'Samsung', 'slug' => 'samsung']);
    $brand->id = 5;
    $product->setRelation('brand', $brand);

    $cat = new Category(['name' => 'Smartphones', 'slug' => 'mobile']);
    $cat->id = 12;
    $product->setRelation('categories', collect([$cat]));

    $v1 = new ProductVariant(['sku' => 'SAM-S24-128', 'is_active' => true]);
    $v2 = new ProductVariant(['sku' => 'SAM-S24-256', 'is_active' => true]);
    $product->setRelation('variants', collect([$v1, $v2]));
    $product->setRelation('descriptiveValues', collect());

    $builder = new ProductSearchDocumentBuilder();
    $docs = $builder->build(collect([$product]));

    expect($docs)->toHaveCount(1);
    $doc = $docs[0];

    expect($doc['id'])->toBe(101)
        ->and($doc['name'])->toBe('samsung galaxy s24 flagship')
        ->and($doc['sku_list'])->toContain('sam-s24-128')
        ->and($doc['sku_list'])->toContain('sam-s24-256')
        ->and($doc['brand'])->toContain('samsung')
        ->and($doc['is_in_stock'])->toBe(1)
        ->and($doc['sales_count'])->toBe(85)
        ->and($doc['rating_avg_x100'])->toBe(470);
});

it('builds category and brand search documents', function () {
    $cat = new Category(['name' => 'Gaming Laptop', 'slug' => 'gaming-laptop']);
    $cat->id = 7;
    $cat->products_count = 45;

    $catBuilder = new CategorySearchDocumentBuilder();
    $catDocs = $catBuilder->build(collect([$cat]));
    expect($catDocs)->toHaveCount(1)
        ->and($catDocs[0]['id'])->toBe(7)
        ->and($catDocs[0]['name'])->toBe('gaming laptop');

    $brand = new Brand(['name' => 'ASUS', 'slug' => 'asus']);
    $brand->id = 9;
    $brand->products_count = 20;

    $brandBuilder = new BrandSearchDocumentBuilder();
    $brandDocs = $brandBuilder->build(collect([$brand]));
    expect($brandDocs)->toHaveCount(1)
        ->and($brandDocs[0]['id'])->toBe(9)
        ->and($brandDocs[0]['name'])->toBe('asus');
});

it('builds Meilisearch settings with searchable attributes and ranking rules', function () {
    $settings = SearchSettingsBuilder::build('products');

    expect($settings['searchableAttributes'])->toBe([
        'name',
        'sku_list',
        'brand',
        'category_path',
        'attributes',
        'short_description',
    ])
    ->and($settings['rankingRules'])->toContain('words')
    ->and($settings['rankingRules'])->toContain('typo')
    ->and($settings['rankingRules'])->toContain('is_in_stock:desc')
    ->and($settings['displayedAttributes'])->toBe(['id'])
    ->and($settings['typoTolerance']['disableOnAttributes'])->toContain('sku_list');
});

it('builds symmetric normalized synonym map from groups', function () {
    $groups = [
        ['terms' => ['mobile', 'smartphone', 'cell phone']],
        ['terms' => ['laptop', "note\u{200C}book"]],
    ];

    $map = SynonymMapBuilder::build($groups);

    expect($map['mobile'])->toContain('smartphone')
        ->and($map['mobile'])->toContain('cell phone')
        ->and($map['smartphone'])->toContain('mobile')
        ->and($map['smartphone'])->not->toContain('smartphone') // No self references
        ->and($map['laptop'])->toContain('note book'); // ZWNJ normalized
});

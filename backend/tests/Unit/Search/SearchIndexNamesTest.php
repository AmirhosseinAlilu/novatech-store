<?php

uses(Tests\TestCase::class);

use App\Services\Search\SearchIndexNames;
use Illuminate\Support\Facades\Config;

it('generates index names with prefix and environment', function () {
    Config::set('search.meili.index_prefix', 'shop');
    Config::set('app.env', 'testing');

    expect(SearchIndexNames::products())->toBe('shop_testing_products')
        ->and(SearchIndexNames::categories())->toBe('shop_testing_categories')
        ->and(SearchIndexNames::brands())->toBe('shop_testing_brands');
});

it('sanitizes index names for temporary swap indexes', function () {
    Config::set('search.meili.index_prefix', 'shop');
    Config::set('app.env', 'production');

    $tmp = SearchIndexNames::temporary('products', 1700000000);
    expect($tmp)->toBe('shop_production_products_tmp_1700000000');
});

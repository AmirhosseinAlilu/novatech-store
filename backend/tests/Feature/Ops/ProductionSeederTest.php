<?php

use App\Models\BlogPost;
use App\Models\City;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Province;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProductionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;

uses(RefreshDatabase::class);

it('runs production seeder idempotently without demo data or users', function () {
    User::query()->delete();
    Product::query()->delete();

    // 1st run
    $this->artisan('db:seed', ['--class' => ProductionSeeder::class])->assertExitCode(0);

    $userCount1 = User::count();
    $productCount1 = Product::count();
    $provinceCount1 = Province::count();
    $cityCount1 = City::count();
    $postCount1 = BlogPost::count();
    $permCount1 = Permission::count();

    expect($userCount1)->toBe(0)
        ->and($productCount1)->toBe(0)
        ->and($provinceCount1)->toBeGreaterThan(0)
        ->and($cityCount1)->toBeGreaterThan(0)
        ->and($postCount1)->toBe(5) // terms, privacy, returns, about, contact
        ->and($permCount1)->toBeGreaterThan(0);

    // Verify all 5 pages are unpublished draft stubs
    $stubs = BlogPost::whereIn('slug', ['terms', 'privacy', 'returns', 'about', 'contact'])->get();
    expect($stubs)->toHaveCount(5);
    foreach ($stubs as $stub) {
        expect($stub->status)->toBe('draft')
            ->and($stub->published_at)->toBeNull();
    }

    // 2nd run to verify idempotency
    $this->artisan('db:seed', ['--class' => ProductionSeeder::class])->assertExitCode(0);

    expect(User::count())->toBe($userCount1)
        ->and(Product::count())->toBe($productCount1)
        ->and(Province::count())->toBe($provinceCount1)
        ->and(City::count())->toBe($cityCount1)
        ->and(BlogPost::count())->toBe($postCount1)
        ->and(Permission::count())->toBe($permCount1);
});

it('refuses to run DatabaseSeeder demo data in production environment', function () {
    App::detectEnvironment(fn () => 'production');

    expect(fn () => (new DatabaseSeeder)->run())
        ->toThrow(RuntimeException::class, 'Production environment detected');
});

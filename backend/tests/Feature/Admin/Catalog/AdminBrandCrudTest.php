<?php

use App\Models\Brand;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Admin brand management
|--------------------------------------------------------------------------
|
| Phase 4 §7 (CRUD for brands) and §10 (unique slugs, controlled mass
| assignment, deletion that preserves referential integrity).
*/

beforeEach(function () {
    $this->signInAsAdmin();
});

it('creates a brand and derives its slug', function () {
    $this->spa()->postJson('/api/v1/admin/brands', [
        'name' => 'Samsung',
        'description' => 'Korean electronics',
        'website_url' => 'https://www.samsung.com',
    ])->assertStatus(201)
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.name', 'Samsung')
        ->assertJsonPath('data.slug', 'samsung')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('errors', []);

    $this->assertDatabaseHas('brands', ['slug' => 'samsung']);
});

it('rejects a brand without a name', function () {
    $this->spa()->postJson('/api/v1/admin/brands', ['description' => 'Nameless'])
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('errors.0.field', 'name');
});

it('rejects a duplicate slug', function () {
    Brand::factory()->create(['slug' => 'samsung']);

    $this->spa()->postJson('/api/v1/admin/brands', ['name' => 'Samsung', 'slug' => 'samsung'])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');
});

it('rejects a non-http website url', function () {
    // Stored as given and rendered into an href by the SPA, so "javascript:"
    // is a stored XSS payload with extra steps.
    foreach (['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'not a url'] as $url) {
        $this->spa()->postJson('/api/v1/admin/brands', [
            'name' => 'Suspicious '.$url,
            'website_url' => $url,
        ])->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'website_url');
    }
});

it('updates only the fields it was sent', function () {
    $brand = Brand::factory()->create([
        'name' => 'Samsung',
        'slug' => 'samsung',
        'website_url' => 'https://www.samsung.com',
    ]);

    $this->spa()->patchJson("/api/v1/admin/brands/{$brand->id}", ['name' => 'Samsung Electronics'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Samsung Electronics')
        ->assertJsonPath('data.slug', 'samsung')
        ->assertJsonPath('data.website_url', 'https://www.samsung.com');
});

it('never lets a client set logo_path', function () {
    // There is no logo upload in Phase 4, so a client-supplied logo path would
    // be a pointer to a file that does not exist — or worse, a path of the
    // client's choosing rendered as an image source.
    $brand = Brand::factory()->create(['logo_path' => null]);

    $this->spa()->patchJson("/api/v1/admin/brands/{$brand->id}", [
        'name' => 'Samsung',
        'logo_path' => '../../.env',
    ])->assertOk();

    expect($brand->fresh()->logo_path)->toBeNull();
});

it('hides an inactive brand from the public listing', function () {
    $brand = Brand::factory()->create();

    $this->spa()->patchJson("/api/v1/admin/brands/{$brand->id}", ['is_active' => 'false'])
        ->assertOk();

    expect($brand->fresh()->is_active)->toBeFalse();

    $this->forgetGuards();
    $this->getJson('/api/v1/brands')->assertOk()->assertJsonCount(0, 'data');
});

it('deletes a brand and leaves its products in place', function () {
    // §4: "define safe deletion." A brand is an attribution, not a container:
    // removing it must not take a catalogue with it.
    $brand = Brand::factory()->create();
    $product = Product::factory()->forBrand($brand)->active()->create();

    $this->spa()->deleteJson("/api/v1/admin/brands/{$brand->id}")
        ->assertOk()
        ->assertJsonPath('data', null);

    $this->assertSoftDeleted('brands', ['id' => $brand->id]);

    $survivor = $product->fresh();

    expect($survivor)->not->toBeNull()
        ->and($survivor->trashed())->toBeFalse()
        // ...and it reads as brandless: the relation excludes trashed rows even
        // though the column still points at one.
        ->and($survivor->brand)->toBeNull();
});

it('keeps serving a product whose brand was deleted', function () {
    $brand = Brand::factory()->create();
    $product = Product::factory()->forBrand($brand)->active()->create();

    $this->spa()->deleteJson("/api/v1/admin/brands/{$brand->id}")->assertOk();

    $this->forgetGuards();
    $this->getJson("/api/v1/products/{$product->slug}")
        ->assertOk()
        ->assertJsonPath('data.brand', null);
});

it('404s an unknown brand', function () {
    $this->spa()->patchJson('/api/v1/admin/brands/999999', ['name' => 'Ghost'])
        ->assertStatus(404);
});

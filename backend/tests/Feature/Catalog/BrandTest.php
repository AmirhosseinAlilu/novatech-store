<?php

use App\Models\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Public brand endpoints
|--------------------------------------------------------------------------
|
| Phase 4 §13: the public listing returns active brands only, duplicate slugs
| are rejected, and an unauthorized user cannot modify anything.
*/

it('lists only active brands', function () {
    Brand::factory()->create(['name' => 'Visible']);
    Brand::factory()->inactive()->create(['name' => 'Retired']);

    $this->getJson('/api/v1/brands')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Visible');
});

it('paginates the brand list and reports the page it served', function () {
    Brand::factory()->count(5)->create();

    $response = $this->getJson('/api/v1/brands?per_page=2')->assertOk();

    expect($response->json('data'))->toHaveCount(2)
        ->and($response->json('meta'))->toBe([
            'current_page' => 1,
            'per_page' => 2,
            'total' => 5,
            'last_page' => 3,
        ]);

    // The last page holds the remainder, and the page size is not silently
    // changed to make the numbers tidy.
    $this->getJson('/api/v1/brands?per_page=2&page=3')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.current_page', 3);
});

it('refuses a page size above the configured ceiling', function () {
    $this->getJson('/api/v1/brands?per_page='.(config('catalog.pagination.max_per_page') + 1))
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'per_page');
});

it('shows one active brand by slug', function () {
    $brand = Brand::factory()->create(['slug' => 'acme']);

    $this->getJson('/api/v1/brands/acme')
        ->assertOk()
        ->assertJsonPath('data.id', $brand->id)
        ->assertJsonPath('data.slug', 'acme');
});

it('answers 404 for an inactive brand rather than saying it exists', function () {
    Brand::factory()->inactive()->create(['slug' => 'retired']);

    $this->getJson('/api/v1/brands/retired')
        ->assertStatus(404)
        ->assertJsonPath('errors.0.code', 'NOT_FOUND');
});

it('refuses a duplicate brand slug', function () {
    Brand::factory()->create(['slug' => 'taken']);

    $this->signInAsAdmin();

    $this->spa()->postJson('/api/v1/admin/brands', ['name' => 'Another', 'slug' => 'taken'])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');
});

it('refuses a slug already held by a soft-deleted brand', function () {
    $brand = Brand::factory()->create(['slug' => 'gone']);
    $brand->delete();

    $this->signInAsAdmin();

    // MySQL's unique index does not know about deleted_at, so a rule that
    // ignored trashed rows would pass here and then fail the insert.
    $this->spa()->postJson('/api/v1/admin/brands', ['name' => 'Another', 'slug' => 'gone'])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');
});

it('derives a slug from the name when none is supplied', function () {
    $this->signInAsAdmin();

    $this->spa()->postJson('/api/v1/admin/brands', ['name' => 'Acme Corporation'])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'acme-corporation');
});

it('lets a customer read but not write brands', function () {
    $brand = Brand::factory()->create();

    $this->signIn($this->customer());
    $this->forgetGuards();

    $this->spa()->getJson('/api/v1/brands')->assertOk();
    $this->spa()->postJson('/api/v1/admin/brands', ['name' => 'Smuggled'])->assertStatus(403);
    $this->spa()->putJson("/api/v1/admin/brands/{$brand->id}", ['name' => 'Renamed'])->assertStatus(403);
    $this->spa()->deleteJson("/api/v1/admin/brands/{$brand->id}")->assertStatus(403);

    expect($brand->fresh()->name)->not->toBe('Renamed');
});

it('turns a guest away from every brand write', function () {
    $brand = Brand::factory()->create();

    $this->spa()->postJson('/api/v1/admin/brands', ['name' => 'Smuggled'])->assertStatus(401);
    $this->spa()->putJson("/api/v1/admin/brands/{$brand->id}", ['name' => 'Renamed'])->assertStatus(401);
    $this->spa()->deleteJson("/api/v1/admin/brands/{$brand->id}")->assertStatus(401);
});

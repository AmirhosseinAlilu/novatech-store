<?php

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Admin category management
|--------------------------------------------------------------------------
|
| Phase 4 §7 (CRUD for categories), §10 (validation and business rules) and
| §4 (prevent circular parents; define deletion behaviour explicitly).
*/

beforeEach(function () {
    $this->signInAsAdmin();
});

it('creates a category and derives its slug', function () {
    $response = $this->spa()->postJson('/api/v1/admin/categories', [
        'name' => 'Mobile Phones',
        'description' => 'Handsets and accessories',
    ])->assertStatus(201);

    $response->assertJsonPath('success', true)
        ->assertJsonPath('data.name', 'Mobile Phones')
        ->assertJsonPath('data.slug', 'mobile-phones')
        ->assertJsonPath('data.parent_id', null)
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('errors', []);

    $this->assertDatabaseHas('categories', [
        'slug' => 'mobile-phones',
        'name' => 'Mobile Phones',
    ]);
});

it('creates a category beneath a parent', function () {
    $parent = Category::factory()->create();

    $this->spa()->postJson('/api/v1/admin/categories', [
        'name' => 'Smartphones',
        'parent_id' => $parent->id,
    ])->assertStatus(201)
        ->assertJsonPath('data.parent_id', $parent->id);
});

it('accepts an explicit slug and keeps it', function () {
    $this->spa()->postJson('/api/v1/admin/categories', [
        'name' => 'Mobile Phones',
        'slug' => 'phones',
    ])->assertStatus(201)
        ->assertJsonPath('data.slug', 'phones');
});

it('falls back to a token slug when the name does not transliterate', function () {
    // The storefront is Persian-first, so "derive the slug from the name" has
    // to survive a name Str::slug() cannot reduce to ASCII. It must still be a
    // usable, non-empty, unique URL segment — not an empty string and not a
    // sequence of dashes.
    $this->spa()->postJson('/api/v1/admin/categories', ['name' => 'گوشی موبایل'])
        ->assertStatus(201);

    $slug = Category::query()->sole()->slug;

    expect($slug)->not->toBe('')
        ->and($slug)->toMatch('/^[a-z0-9-]+$/');
});

it('rejects a category without a name', function () {
    $this->spa()->postJson('/api/v1/admin/categories', ['description' => 'No name'])
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('data', null)
        ->assertJsonPath('errors.0.field', 'name');
});

it('rejects a duplicate slug on create', function () {
    Category::factory()->create(['slug' => 'phones']);

    $this->spa()->postJson('/api/v1/admin/categories', [
        'name' => 'Phones',
        'slug' => 'phones',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');
});

it('rejects a slug held by a soft-deleted category', function () {
    // The row is gone from the storefront but its slug is not free: MySQL's
    // unique index still holds it, and the API has to say 422 rather than let
    // the insert fail with a 500.
    $category = Category::factory()->create(['slug' => 'phones']);
    $category->delete();

    $this->spa()->postJson('/api/v1/admin/categories', [
        'name' => 'Phones',
        'slug' => 'phones',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');
});

it('rejects a parent that does not exist or is deleted', function () {
    $this->spa()->postJson('/api/v1/admin/categories', [
        'name' => 'Orphan',
        'parent_id' => 999_999,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'parent_id');

    $deleted = Category::factory()->create();
    $deleted->delete();

    $this->spa()->postJson('/api/v1/admin/categories', [
        'name' => 'Under a deleted parent',
        'parent_id' => $deleted->id,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'parent_id');
});

it('updates only the fields it was sent', function () {
    $parent = Category::factory()->create();
    $category = Category::factory()->childOf($parent)->create([
        'name' => 'Smartphones',
        'slug' => 'smartphones',
    ]);

    $this->spa()->patchJson("/api/v1/admin/categories/{$category->id}", [
        'name' => 'Mobile Phones',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Mobile Phones')
        // Nothing else moved: the slug is not re-derived from the new name, and
        // an omitted parent is not treated as "detach".
        ->assertJsonPath('data.slug', 'smartphones')
        ->assertJsonPath('data.parent_id', $parent->id);
});

it('moves a category to the root and back', function () {
    $parent = Category::factory()->create();
    $child = Category::factory()->childOf($parent)->create();

    $this->spa()->patchJson("/api/v1/admin/categories/{$child->id}", ['parent_id' => null])
        ->assertOk()
        ->assertJsonPath('data.parent_id', null);

    $this->spa()->patchJson("/api/v1/admin/categories/{$child->id}", ['parent_id' => $parent->id])
        ->assertOk()
        ->assertJsonPath('data.parent_id', $parent->id);
});

it('refuses to make a category its own parent', function () {
    $category = Category::factory()->create();

    $this->spa()->patchJson("/api/v1/admin/categories/{$category->id}", [
        'parent_id' => $category->id,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'parent_id');

    expect($category->fresh()->parent_id)->toBeNull();
});

it('refuses to build a cycle from a grandchild', function () {
    // Moving a category under one of its own descendants would detach the whole
    // subtree from the root and make the tree unrenderable.
    $root = Category::factory()->create();
    $child = Category::factory()->childOf($root)->create();
    $grandchild = Category::factory()->childOf($child)->create();

    $this->spa()->patchJson("/api/v1/admin/categories/{$root->id}", [
        'parent_id' => $grandchild->id,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'parent_id');

    expect($root->fresh()->parent_id)->toBeNull();
});

it('lets a category keep its own slug on update', function () {
    $category = Category::factory()->create(['slug' => 'phones']);

    $this->spa()->patchJson("/api/v1/admin/categories/{$category->id}", [
        'name' => 'Phones and Tablets',
        'slug' => 'phones',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'phones');
});

it('rejects a slug already used by another category', function () {
    Category::factory()->create(['slug' => 'phones']);
    $other = Category::factory()->create(['slug' => 'tablets']);

    $this->spa()->patchJson("/api/v1/admin/categories/{$other->id}", ['slug' => 'phones'])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');

    expect($other->fresh()->slug)->toBe('tablets');
});

it('404s an unknown category', function () {
    $this->spa()->patchJson('/api/v1/admin/categories/999999', ['name' => 'Ghost'])
        ->assertStatus(404);
});

it('honours a string "false" for is_active', function () {
    // A multipart or urlencoded client sends "false" as a string, and
    // (bool) "false" is true. Without normalisation this request would *enable*
    // the category while saying it wants it hidden.
    $category = Category::factory()->create(['is_active' => true]);

    $this->spa()->patchJson("/api/v1/admin/categories/{$category->id}", ['is_active' => 'false'])
        ->assertOk();

    expect($category->fresh()->is_active)->toBeFalse();
});

it('deletes a category and keeps its slug reserved', function () {
    $category = Category::factory()->create(['slug' => 'phones']);

    $this->spa()->deleteJson("/api/v1/admin/categories/{$category->id}")
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data', null);

    $this->assertSoftDeleted('categories', ['id' => $category->id]);
});

it('refuses to delete a category that still has children', function () {
    // §4: "Do not cascade-delete large product trees ... without a clear
    // reason." A category delete that took its subtree with it would do exactly
    // that, silently.
    $parent = Category::factory()->create();
    Category::factory()->childOf($parent)->create();

    $this->spa()->deleteJson("/api/v1/admin/categories/{$parent->id}")
        ->assertStatus(422)
        ->assertJsonPath('success', false)
        ->assertJsonPath('errors.0.field', 'id');

    expect($parent->fresh()->deleted_at)->toBeNull();
});

it('refuses to delete a category that still has products', function () {
    $category = Category::factory()->create();
    Product::factory()->inCategory($category)->create();

    $this->spa()->deleteJson("/api/v1/admin/categories/{$category->id}")
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'id');

    expect($category->fresh()->deleted_at)->toBeNull();
});

it('hides a deleted category from the public listing', function () {
    $category = Category::factory()->create();

    $this->spa()->deleteJson("/api/v1/admin/categories/{$category->id}")->assertOk();

    $this->forgetGuards();
    $this->getJson('/api/v1/categories')->assertOk()->assertJsonCount(0, 'data');
});

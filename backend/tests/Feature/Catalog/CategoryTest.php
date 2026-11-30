<?php

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Public category endpoints
|--------------------------------------------------------------------------
|
| Phase 4 §13: the public listing returns active categories only, the hierarchy
| is handled correctly, invalid parent relationships are rejected, and an
| unauthorized user cannot modify anything.
*/

it('lists only active categories', function () {
    Category::factory()->create(['name' => 'Visible']);
    Category::factory()->inactive()->create(['name' => 'Retired']);

    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Visible');
});

it('nests children under their parents', function () {
    $parent = Category::factory()->create(['name' => 'Phones']);
    $child = Category::factory()->childOf($parent)->create(['name' => 'Smartphones']);
    Category::factory()->childOf($child)->create(['name' => 'Android']);

    $response = $this->getJson('/api/v1/categories')->assertOk();

    // One root, one child, one grandchild — the tree is built from a single
    // query rather than by recursing through the relation.
    expect($response->json('data'))->toHaveCount(1)
        ->and($response->json('data.0.name'))->toBe('Phones')
        ->and($response->json('data.0.children'))->toHaveCount(1)
        ->and($response->json('data.0.children.0.name'))->toBe('Smartphones')
        ->and($response->json('data.0.children.0.children.0.name'))->toBe('Android');
});

it('orders siblings by sort order', function () {
    Category::factory()->atPosition(20)->create(['name' => 'Second']);
    Category::factory()->atPosition(10)->create(['name' => 'First']);

    $response = $this->getJson('/api/v1/categories')->assertOk();

    expect($response->json('data.*.name'))->toBe(['First', 'Second']);
});

it('hides an active child whose parent is inactive', function () {
    $parent = Category::factory()->inactive()->create();
    Category::factory()->childOf($parent)->create(['name' => 'Orphan']);

    // The child is active, but its parent is retired, so nothing links to it.
    // Serving it as a root would invent a menu entry nobody configured.
    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.total', 0);
});

it('does not leak the parent_id of a nested category incorrectly', function () {
    $parent = Category::factory()->create();
    $child = Category::factory()->childOf($parent)->create();

    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonPath('data.0.parent_id', null)
        ->assertJsonPath('data.0.children.0.parent_id', $parent->id)
        ->assertJsonPath('data.0.children.0.id', $child->id);
});

it('shows one active category with its active children', function () {
    $parent = Category::factory()->create(['slug' => 'laptops']);
    Category::factory()->childOf($parent)->create(['name' => 'Gaming']);
    Category::factory()->childOf($parent)->inactive()->create(['name' => 'Retired']);

    $this->getJson('/api/v1/categories/laptops')
        ->assertOk()
        ->assertJsonPath('data.slug', 'laptops')
        ->assertJsonCount(1, 'data.children')
        ->assertJsonPath('data.children.0.name', 'Gaming');
});

it('answers 404 for an inactive category rather than saying it exists', function () {
    Category::factory()->inactive()->create(['slug' => 'retired']);

    $this->getJson('/api/v1/categories/retired')
        ->assertStatus(404)
        ->assertJsonPath('success', false)
        ->assertJsonPath('errors.0.code', 'NOT_FOUND');
});

it('answers 404 for a category that does not exist', function () {
    $this->getJson('/api/v1/categories/nothing-here')->assertStatus(404);
});

it('refuses to make a category its own parent', function () {
    $category = Category::factory()->create();

    $this->signInAsAdmin();

    $this->spa()->putJson("/api/v1/admin/categories/{$category->id}", [
        'parent_id' => $category->id,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'parent_id');
});

it('refuses to move a category beneath its own descendant', function () {
    $parent = Category::factory()->create();
    $child = Category::factory()->childOf($parent)->create();
    $grandchild = Category::factory()->childOf($child)->create();

    $this->signInAsAdmin();

    // parent -> grandchild would close the loop parent -> child -> grandchild
    // -> parent, which the walk of the ancestor chain catches.
    $this->spa()->putJson("/api/v1/admin/categories/{$parent->id}", [
        'parent_id' => $grandchild->id,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'parent_id');
});

it('refuses a parent that does not exist', function () {
    $category = Category::factory()->create();

    $this->signInAsAdmin();

    $this->spa()->putJson("/api/v1/admin/categories/{$category->id}", [
        'parent_id' => 999999,
    ])->assertStatus(422);
});

it('refuses a soft-deleted category as a parent', function () {
    $deleted = Category::factory()->create();
    $deleted->delete();

    $this->signInAsAdmin();

    // A raw exists rule would accept this: it does not apply the soft-delete
    // scope, and MySQL still holds the row.
    $this->spa()->postJson('/api/v1/admin/categories', [
        'name' => 'Child',
        'parent_id' => $deleted->id,
    ])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'parent_id');
});

it('refuses to delete a category that still has subcategories', function () {
    $parent = Category::factory()->create();
    Category::factory()->childOf($parent)->create();

    $this->signInAsAdmin();

    $this->spa()->deleteJson("/api/v1/admin/categories/{$parent->id}")
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'id');
});

it('lets a customer read but not write categories', function () {
    $category = Category::factory()->create();

    $this->signIn($this->customer());
    $this->forgetGuards();

    $this->spa()->getJson('/api/v1/categories')->assertOk();
    $this->spa()->postJson('/api/v1/admin/categories', ['name' => 'Smuggled'])
        ->assertStatus(403)
        ->assertJsonPath('errors.0.code', 'FORBIDDEN');
    $this->spa()->putJson("/api/v1/admin/categories/{$category->id}", ['name' => 'Renamed'])
        ->assertStatus(403);
    $this->spa()->deleteJson("/api/v1/admin/categories/{$category->id}")->assertStatus(403);

    expect($category->fresh()->name)->not->toBe('Renamed');
});

it('turns a guest away from every category write', function () {
    $category = Category::factory()->create();

    $this->spa()->postJson('/api/v1/admin/categories', ['name' => 'Smuggled'])->assertStatus(401);
    $this->spa()->putJson("/api/v1/admin/categories/{$category->id}", ['name' => 'Renamed'])->assertStatus(401);
    $this->spa()->deleteJson("/api/v1/admin/categories/{$category->id}")->assertStatus(401);
});

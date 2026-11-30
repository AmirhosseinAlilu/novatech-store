<?php

use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Admin attributes and attribute values
|--------------------------------------------------------------------------
|
| Phase 4 §4 ("Attributes: reusable (Color, Size, Storage capacity, Material);
| distinguish variant-defining from descriptive; prevent duplicate
| definitions"; "Use normalized relationships rather than storing arbitrary
| structured product data in an uncontrolled JSON column") and §13.
|
| The dictionary is configuration rather than catalogue content, so it hangs
| off the same admin surface as the rest of the catalog and carries the two
| rules that make it safe to edit: a definition in use cannot change kind, and
| a definition whose values are assigned to a variant or a product cannot be
| deleted out from under them.
*/

beforeEach(function () {
    $this->signInAsAdmin();
});

it('creates an attribute with a derived slug', function () {
    $this->spa()->postJson('/api/v1/admin/attributes', [
        'name' => 'Storage capacity',
        'unit' => 'GB',
        'is_filterable' => true,
    ])->assertStatus(201)
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.name', 'Storage capacity')
        ->assertJsonPath('data.slug', 'storage-capacity')
        ->assertJsonPath('data.unit', 'GB')
        ->assertJsonPath('data.is_filterable', true)
        ->assertJsonPath('errors', []);

    $this->assertDatabaseHas('attributes', ['slug' => 'storage-capacity']);
});

it('defaults to a variant attribute', function () {
    // §4: the common case is an axis that splits a product into SKUs. A
    // descriptive attribute is the one that has to be asked for explicitly.
    $this->spa()->postJson('/api/v1/admin/attributes', ['name' => 'Colour'])
        ->assertStatus(201)
        ->assertJsonPath('data.type', 'variant')
        ->assertJsonPath('data.unit', null)
        ->assertJsonPath('data.is_filterable', false)
        ->assertJsonPath('data.values', []);
});

it('creates a descriptive attribute', function () {
    $this->spa()->postJson('/api/v1/admin/attributes', [
        'name' => 'Material',
        'type' => 'descriptive',
    ])->assertStatus(201)
        ->assertJsonPath('data.type', 'descriptive');
});

it('refuses an unknown type', function () {
    $this->spa()->postJson('/api/v1/admin/attributes', [
        'name' => 'Colour',
        'type' => 'colourful',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'type');

    expect(Attribute::query()->count())->toBe(0);
});

it('refuses a missing name', function () {
    $this->spa()->postJson('/api/v1/admin/attributes', ['unit' => 'GB'])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'name');
});

it('refuses a duplicate slug', function () {
    Attribute::factory()->create(['slug' => 'colour']);

    $this->spa()->postJson('/api/v1/admin/attributes', [
        'name' => 'Colour',
        'slug' => 'colour',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');
});

it('refuses a slug held by a soft-deleted attribute', function () {
    // The DB's unique index has no idea about deleted_at, so a released slug
    // would be a 1062 rather than a 422. The rule is deliberately not scoped to
    // live rows: the slug is taken until someone purges the row.
    $attribute = Attribute::factory()->create(['slug' => 'colour']);
    $attribute->delete();

    $this->spa()->postJson('/api/v1/admin/attributes', [
        'name' => 'Colour',
        'slug' => 'colour',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');
});

it('honours a string "false" for is_filterable', function () {
    // A multipart or urlencoded client sends "false", and (bool) "false" is
    // true — the trap the NormalisesBooleans trait exists to close.
    $this->spa()->postJson('/api/v1/admin/attributes', [
        'name' => 'Colour',
        'is_filterable' => 'false',
    ])->assertStatus(201)
        ->assertJsonPath('data.is_filterable', false);

    expect(Attribute::query()->sole()->is_filterable)->toBeFalse();
});

it('updates a name and unit and leaves the slug alone', function () {
    $attribute = Attribute::factory()->create(['name' => 'Colour', 'slug' => 'colour']);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}", [
        'name' => 'Colour name',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Colour name')
        // A rename does not silently move a URL people may have linked to.
        ->assertJsonPath('data.slug', 'colour');
});

it('sets an explicit slug on update', function () {
    $attribute = Attribute::factory()->create(['slug' => 'colour']);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}", [
        'slug' => 'rang',
    ])->assertOk()
        ->assertJsonPath('data.slug', 'rang');
});

it('lets an attribute keep its own slug on update', function () {
    $attribute = Attribute::factory()->create(['slug' => 'colour']);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}", [
        'name' => 'Colour',
        'slug' => 'colour',
    ])->assertOk();
});

it('refuses a duplicate slug on update', function () {
    Attribute::factory()->create(['slug' => 'colour']);
    $mine = Attribute::factory()->create(['slug' => 'size']);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$mine->id}", ['slug' => 'colour'])
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');

    expect($mine->fresh()->slug)->toBe('size');
});

it('404s an unknown attribute', function () {
    $this->spa()->patchJson('/api/v1/admin/attributes/999999', ['name' => 'Colour'])
        ->assertStatus(404);
});

it('refuses a type change while a product varies along the attribute', function () {
    $attribute = Attribute::factory()->variant()->create();
    $product = Product::factory()->create();
    $product->attributes()->sync([$attribute->id]);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}", [
        'type' => 'descriptive',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'type');

    expect($attribute->fresh()->type->value)->toBe('variant');
});

it('refuses to make a variant attribute descriptive while a variant uses its value', function () {
    // The product does not declare the axis — the value is attached to a
    // variant directly, which is the other half of the guard. Flipping the kind
    // would leave that pivot describing the wrong sort of thing.
    $attribute = Attribute::factory()->variant()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create();
    $variant = ProductVariant::factory()->create();
    $variant->attributeValues()->sync([$value->id]);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}", [
        'type' => 'descriptive',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'type');
});

it('refuses to make a descriptive attribute variant-defining while a product uses its value', function () {
    $attribute = Attribute::factory()->descriptive()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create();
    $product = Product::factory()->create();
    $product->descriptiveValues()->sync([$value->id]);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}", [
        'type' => 'variant',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'type');

    expect($attribute->fresh()->type->value)->toBe('descriptive');
});

it('allows a type change while nothing uses the attribute', function () {
    $attribute = Attribute::factory()->variant()->create();
    AttributeValue::factory()->forAttribute($attribute)->create();

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}", [
        'type' => 'descriptive',
    ])->assertOk()
        ->assertJsonPath('data.type', 'descriptive');

    expect($attribute->fresh()->type->value)->toBe('descriptive');
});

it('re-sending the same type is not a change', function () {
    $attribute = Attribute::factory()->variant()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create();
    $variant = ProductVariant::factory()->create();
    $variant->attributeValues()->sync([$value->id]);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}", [
        'name' => 'Size',
        'type' => 'variant',
    ])->assertOk()
        ->assertJsonPath('data.name', 'Size');
});

it('creates a value under an attribute with a derived slug', function () {
    $attribute = Attribute::factory()->create();

    $this->spa()->postJson("/api/v1/admin/attributes/{$attribute->id}/values", [
        'value' => 'Extra large',
    ])->assertStatus(201)
        ->assertJsonPath('data.value', 'Extra large')
        ->assertJsonPath('data.slug', 'extra-large')
        ->assertJsonPath('data.attribute_id', $attribute->id)
        ->assertJsonPath('errors', []);
});

it('refuses a value that already exists under the attribute', function () {
    $attribute = Attribute::factory()->create();
    AttributeValue::factory()->forAttribute($attribute)->create(['value' => 'Red']);

    $this->spa()->postJson("/api/v1/admin/attributes/{$attribute->id}/values", [
        'value' => 'Red',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'value');
});

it('allows the same value under a different attribute', function () {
    // §4: uniqueness is scoped to the attribute. "M" under Size and "M" under
    // Fit are two different definitions, not a collision.
    $size = Attribute::factory()->create();
    $fit = Attribute::factory()->create();
    AttributeValue::factory()->forAttribute($size)->create(['value' => 'M']);

    $this->spa()->postJson("/api/v1/admin/attributes/{$fit->id}/values", [
        'value' => 'M',
    ])->assertStatus(201);

    expect(AttributeValue::query()->where('value', 'M')->count())->toBe(2);
});

it('refuses a value slug already used under the attribute', function () {
    $attribute = Attribute::factory()->create();
    AttributeValue::factory()->forAttribute($attribute)->create(['slug' => 'red']);

    $this->spa()->postJson("/api/v1/admin/attributes/{$attribute->id}/values", [
        'value' => 'Crimson',
        'slug' => 'red',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');
});

it('refuses a value with no text', function () {
    $attribute = Attribute::factory()->create();

    $this->spa()->postJson("/api/v1/admin/attributes/{$attribute->id}/values", [
        'sort_order' => 1,
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'value');
});

it('renames a value and keeps its slug', function () {
    $attribute = Attribute::factory()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create([
        'value' => 'Red',
        'slug' => 'red',
    ]);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}/values/{$value->id}", [
        'value' => 'Crimson red',
    ])->assertOk()
        ->assertJsonPath('data.value', 'Crimson red')
        ->assertJsonPath('data.slug', 'red');
});

it('lets a value keep its own text on update', function () {
    $attribute = Attribute::factory()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create(['value' => 'Red']);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}/values/{$value->id}", [
        'value' => 'Red',
        'sort_order' => 5,
    ])->assertOk()
        ->assertJsonPath('data.sort_order', 5);
});

it('refuses a duplicate value text on update', function () {
    $attribute = Attribute::factory()->create();
    AttributeValue::factory()->forAttribute($attribute)->create(['value' => 'Red']);
    $mine = AttributeValue::factory()->forAttribute($attribute)->create(['value' => 'Blue']);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}/values/{$mine->id}", [
        'value' => 'Red',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'value');

    expect($mine->fresh()->value)->toBe('Blue');
});

it('404s a value filed under a different attribute', function () {
    // scopeBindings(): the value must actually belong to the attribute in the
    // URL, or an admin could rename another attribute's dictionary entry
    // through this one's path.
    $size = Attribute::factory()->create();
    $colour = Attribute::factory()->create();
    $red = AttributeValue::factory()->forAttribute($colour)->create(['value' => 'Red']);

    $this->spa()->patchJson("/api/v1/admin/attributes/{$size->id}/values/{$red->id}", [
        'value' => 'Hijacked',
    ])->assertStatus(404);

    $this->spa()->deleteJson("/api/v1/admin/attributes/{$size->id}/values/{$red->id}")
        ->assertStatus(404);

    expect($red->fresh()->value)->toBe('Red');
});

it('404s an unknown attribute value', function () {
    $attribute = Attribute::factory()->create();

    $this->spa()->patchJson("/api/v1/admin/attributes/{$attribute->id}/values/999999", [
        'value' => 'Red',
    ])->assertStatus(404);
});

it('refuses to delete an attribute a product varies along', function () {
    $attribute = Attribute::factory()->create();
    $product = Product::factory()->create();
    $product->attributes()->sync([$attribute->id]);

    $this->spa()->deleteJson("/api/v1/admin/attributes/{$attribute->id}")
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'id');

    expect($attribute->fresh()->trashed())->toBeFalse();
});

it('refuses to delete an attribute whose value is on a variant', function () {
    $attribute = Attribute::factory()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create();
    $variant = ProductVariant::factory()->create();
    $variant->attributeValues()->sync([$value->id]);

    $this->spa()->deleteJson("/api/v1/admin/attributes/{$attribute->id}")
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'id');

    expect(AttributeValue::query()->whereKey($value->id)->exists())->toBeTrue();
});

it('refuses to delete an attribute whose value is a product specification', function () {
    $attribute = Attribute::factory()->descriptive()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create();
    $product = Product::factory()->create();
    $product->descriptiveValues()->sync([$value->id]);

    $this->spa()->deleteJson("/api/v1/admin/attributes/{$attribute->id}")
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'id');
});

it('counts a soft-deleted variant as still using the value', function () {
    // The pivot rows outlive a variant's soft delete, and the guard reads the
    // pivot directly rather than through the model — so restoring a variant
    // cannot land on a value that was quietly removed in the meantime.
    $attribute = Attribute::factory()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create();
    $variant = ProductVariant::factory()->create();
    $variant->attributeValues()->sync([$value->id]);
    $variant->delete();

    $this->spa()->deleteJson("/api/v1/admin/attributes/{$attribute->id}")
        ->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'id');
});

it('deletes an unused attribute and its values', function () {
    $attribute = Attribute::factory()->create();
    $value = AttributeValue::factory()->forAttribute($attribute)->create();

    $this->spa()->deleteJson("/api/v1/admin/attributes/{$attribute->id}")
        ->assertOk()
        ->assertJsonPath('data', null);

    // §4: the dictionary is configuration, so the definition is soft-deleted
    // while its values — which nothing references — go for real.
    $this->assertSoftDeleted('attributes', ['id' => $attribute->id]);
    $this->assertDatabaseMissing('attribute_values', ['id' => $value->id]);
});

it('deletes an attribute that has no values at all', function () {
    $attribute = Attribute::factory()->create();

    $this->spa()->deleteJson("/api/v1/admin/attributes/{$attribute->id}")->assertOk();

    $this->assertSoftDeleted('attributes', ['id' => $attribute->id]);
});

it('keeps a deleted attribute\'s slug reserved', function () {
    $attribute = Attribute::factory()->create(['slug' => 'colour']);
    $this->spa()->deleteJson("/api/v1/admin/attributes/{$attribute->id}")->assertOk();

    $this->spa()->postJson('/api/v1/admin/attributes', [
        'name' => 'Colour',
        'slug' => 'colour',
    ])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'slug');
});

it('frees a deleted attribute\'s value text for a new definition', function () {
    // Value uniqueness is scoped to the attribute id, and the new attribute has
    // a new id — so the dictionary is not permanently poisoned by a delete.
    $attribute = Attribute::factory()->create();
    AttributeValue::factory()->forAttribute($attribute)->create(['value' => 'Red']);
    $this->spa()->deleteJson("/api/v1/admin/attributes/{$attribute->id}")->assertOk();

    $fresh = Attribute::factory()->create();

    $this->spa()->postJson("/api/v1/admin/attributes/{$fresh->id}/values", [
        'value' => 'Red',
    ])->assertStatus(201);
});

it('has an admin listing endpoint and no public listing endpoint', function () {
    Attribute::factory()->create();

    $this->spa()->getJson('/api/v1/admin/attributes')->assertOk();

    $this->forgetGuards();
    $this->getJson('/api/v1/attributes')->assertStatus(404);
});

<?php

use App\Models\Address;
use App\Models\City;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function provinceWithCities(int $cities = 2): array
{
    $province = Province::create([
        'name' => 'California',
        'slug' => 'california-'.fake()->unique()->numberBetween(1, 9999),
    ]);

    $cityModels = [];
    for ($i = 0; $i < $cities; $i++) {
        $cityModels[] = City::create(['province_id' => $province->id, 'name' => 'City '.$i]);
    }

    return [$province, $cityModels];
}

function addressPayload(Province $province, City $city, array $overrides = []): array
{
    return array_merge([
        'recipient_name' => 'Sample Recipient',
        'recipient_phone' => '+15553456789',
        'province_id' => $province->id,
        'city_id' => $city->id,
        'address_line' => '548 Market Street, Suite 123',
        'postal_code' => '94104',
    ], $overrides);
}

it('requires authentication', function () {
    $this->getJson('/api/v1/addresses')->assertUnauthorized();
    $this->postJson('/api/v1/addresses', [])->assertUnauthorized();
});

it('lists the provinces', function () {
    [$province] = provinceWithCities();

    $this->getJson('/api/v1/provinces')
        ->assertOk()
        ->assertJsonPath('data.0.id', $province->id)
        ->assertJsonPath('data.0.name', 'California');
});

it('lists a province’s cities', function () {
    [$province, $cities] = provinceWithCities(3);

    $response = $this->getJson("/api/v1/provinces/{$province->id}/cities");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(3);
});

it('creates an address', function () {
    $user = User::factory()->create();
    [$province, $cities] = provinceWithCities();

    $this->actingAs($user, 'web')
        ->postJson('/api/v1/addresses', addressPayload($province, $cities[0]))
        ->assertCreated()
        ->assertJsonPath('data.recipient_phone', '+15553456789')
        ->assertJsonPath('data.province.name', 'California');
});

it('moves the default flag when a second default arrives', function () {
    $user = User::factory()->create();
    [$province, $cities] = provinceWithCities();

    $this->actingAs($user, 'web');
    $first = Address::create([...addressPayload($province, $cities[0]), 'user_id' => $user->id, 'is_default' => true]);

    $this->postJson('/api/v1/addresses', addressPayload($province, $cities[0], ['is_default' => true]));

    expect($first->refresh()->is_default)->toBeFalse()
        ->and($user->addresses()->count())->toBe(2)
        ->and($user->addresses()->where('is_default', true)->count())->toBe(1);
});

it('edits an address', function () {
    $user = User::factory()->create();
    [$province, $cities] = provinceWithCities();
    $address = Address::create([...addressPayload($province, $cities[0]), 'user_id' => $user->id]);

    $this->actingAs($user, 'web')
        ->putJson("/api/v1/addresses/{$address->id}", addressPayload($province, $cities[0], ['recipient_name' => 'Updated Name']))
        ->assertOk()
        ->assertJsonPath('data.recipient_name', 'Updated Name');
});

it('cannot touch another user’s address', function () {
    $owner = User::factory()->create();
    $stranger = User::factory()->create();
    [$province, $cities] = provinceWithCities();
    $address = Address::create([...addressPayload($province, $cities[0]), 'user_id' => $owner->id]);

    $this->actingAs($stranger, 'web')
        ->putJson("/api/v1/addresses/{$address->id}", addressPayload($province, $cities[0]))
        ->assertNotFound();

    $this->actingAs($stranger, 'web')
        ->deleteJson("/api/v1/addresses/{$address->id}")
        ->assertNotFound();
});

it('deletes an address', function () {
    $user = User::factory()->create();
    [$province, $cities] = provinceWithCities();
    $address = Address::create([...addressPayload($province, $cities[0]), 'user_id' => $user->id]);

    $this->actingAs($user, 'web')
        ->deleteJson("/api/v1/addresses/{$address->id}")
        ->assertNoContent();

    expect(Address::withTrashed()->find($address->id)->trashed())->toBeTrue();
});

it('refuses a bad phone number', function () {
    $user = User::factory()->create();
    [$province, $cities] = provinceWithCities();

    $response = $this->actingAs($user, 'web')
        ->postJson('/api/v1/addresses', addressPayload($province, $cities[0], ['recipient_phone' => '1234']))
        ->assertUnprocessable();

    expect(collect($response->json('errors'))->pluck('field'))->toContain('recipient_phone');
});

it('refuses a bad postal code', function () {
    $user = User::factory()->create();
    [$province, $cities] = provinceWithCities();

    $response = $this->actingAs($user, 'web')
        ->postJson('/api/v1/addresses', addressPayload($province, $cities[0], ['postal_code' => '123']))
        ->assertUnprocessable();

    expect(collect($response->json('errors'))->pluck('field'))->toContain('postal_code');
});

it('caps addresses per user', function () {
    config(['shop.addresses.max_per_user' => 2]);
    $user = User::factory()->create();
    [$province, $cities] = provinceWithCities();

    Address::create([...addressPayload($province, $cities[0]), 'user_id' => $user->id]);
    Address::create([...addressPayload($province, $cities[0]), 'user_id' => $user->id]);

    $this->actingAs($user, 'web')
        ->postJson('/api/v1/addresses', addressPayload($province, $cities[0]))
        ->assertUnprocessable();
});

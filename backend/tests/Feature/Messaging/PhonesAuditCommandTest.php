<?php

use App\Models\Address;
use App\Models\City;
use App\Models\Province;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

it('audits and normalizes address recipient phone numbers without touching verified_phone', function () {
    $user = User::factory()->create([
        'verified_phone' => '+15551111111',
        'phone_verified_at' => now(),
    ]);

    $province = Province::firstOrCreate(
        ['slug' => 'california'],
        ['name' => 'California']
    );

    $city = City::firstOrCreate(
        ['name' => 'San Francisco', 'province_id' => $province->id]
    );

    $addr1 = Address::create([
        'user_id' => $user->id,
        'province_id' => $province->id,
        'city_id' => $city->id,
        'recipient_name' => 'Recipient One',
        'recipient_phone' => '5553456789', // unnormalized 10-digit US format (canonical is +15553456789)
        'postal_code' => '94104',
        'address_line' => '548 Market Street, Suite 1',
    ]);

    $addr2 = Address::create([
        'user_id' => $user->id,
        'province_id' => $province->id,
        'city_id' => $city->id,
        'recipient_name' => 'Recipient Two',
        'recipient_phone' => '+15559876543', // already canonical E.164
        'postal_code' => '94105',
        'address_line' => '548 Market Street, Suite 2',
    ]);

    // 1. Dry run
    Artisan::call('phones:audit');
    $output = Artisan::output();
    expect($output)->toContain('Unnormalized numbers: 1');

    $addr1->refresh();
    expect($addr1->recipient_phone)->toBe('5553456789'); // not changed in dry run

    // 2. Run with --fix
    Artisan::call('phones:audit', ['--fix' => true]);

    $addr1->refresh();
    expect($addr1->recipient_phone)->toBe('+15553456789'); // normalized to E.164 format

    // Users verified_phone must NEVER be modified
    $user->refresh();
    expect($user->verified_phone)->toBe('+15551111111');
});

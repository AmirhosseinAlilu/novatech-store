<?php

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns zero-filled daily buckets with no orders', function (): void {
    \App\Models\User::factory()->admin()->create();
    $this->actingAs(\App\Models\User::factory()->admin()->create(), 'web');

    $response = $this->getJson('/api/v1/admin/dashboard/sales?range=7d');

    $response->assertOk()
        ->assertJsonPath('success', true);

    // 7 distinct Tehran days, all present, all zero revenue
    $data = $response->json('data');
    expect(count($data))->toBe(7);
    collect($data)->each(function (array $bucket): void {
        expect($bucket['revenue'])->toBe(0)
            ->and($bucket['orders'])->toBe(0);
    });
});

it('groups sales by the Tehran calendar day', function (): void {
    \App\Models\User::factory()->admin()->create();
    $this->actingAs(\App\Models\User::factory()->admin()->create(), 'web');

    // Paid at 20:10 UTC — that is 23:40 Tehran, the same Tehran day, but in
    // a UTC group it would fall on a different date. The API must bucket it
    // by Tehran day, i.e. the fixed +03:30 offset.
    $tehranDay = \Illuminate\Support\Carbon::create(2026, 10, 5, 10, 0, 0, 'UTC')
        ->parse('2026-10-05 10:00:00');

    Order::factory()->create([
        'status' => OrderStatus::Paid,
        'placed_at' => $tehranDay,
        'paid_at' => $tehranDay,
        'grand_total' => 1_500_000,
    ]);

    $response = $this->getJson('/api/v1/admin/dashboard/sales?from=2026-10-05&to=2026-10-05&range=custom');

    $expectDate = \Illuminate\Support\Carbon::parse('2026-10-05 10:00:00', 'Asia/Tehran')->toDateString();
    $data = collect($response->json('data'));
    $bucket = $data->first();

    expect($bucket['date'])->toBe($expectDate)
        ->and($bucket['revenue'])->toBe(1_500_000)
        ->and($bucket['orders'])->toBe(1);
});

it('rejects a custom range longer than 366 days', function (): void {
    \App\Models\User::factory()->admin()->create();
    $this->actingAs(\App\Models\User::factory()->admin()->create(), 'web');

    $this->getJson('/api/v1/admin/dashboard/sales?range=custom&from=2026-01-01&to=2027-05-01')
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

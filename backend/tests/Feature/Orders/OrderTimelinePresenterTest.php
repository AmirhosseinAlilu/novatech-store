<?php

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use App\Support\Orders\OrderTimelinePresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function orderWithHistory(array $transitions): Order
{
    $order = Order::factory()->create();

    foreach ($transitions as $t) {
        \App\Models\Orders\OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => $t[0],
            'to_status' => $t[1],
            'actor_type' => 'system',
            'note' => $t[2] ?? null,
            'created_at' => now()->subDays(3 - count($transitions) + array_search($t, $transitions)),
        ]);
    }

    return $order;
}

it('always leads with placed', function () {
    $order = orderWithHistory([]);

    $timeline = OrderTimelinePresenter::for($order);
    expect($timeline[0]['code'])->toBe('placed')
        ->and($timeline[0])->toHaveKey('reached_at');
});

it('maps the happy path', function () {
    $order = orderWithHistory([
        ['pending', 'awaiting_payment'],
        ['awaiting_payment', 'paid'],
        ['paid', 'processing'],
        ['processing', 'packed'],
        ['packed', 'shipped'],
        ['shipped', 'delivered'],
    ]);

    $codes = collect(OrderTimelinePresenter::for($order))->pluck('code')->all();
    expect($codes)->toContain('awaiting_payment', 'paid', 'processing', 'packed', 'shipped', 'delivered');
});

it('exposes a cancellation reason as a code', function () {
    $order = orderWithHistory([
        ['pending', 'awaiting_payment'],
        ['awaiting_payment', 'cancelled', 'user_cancelled'],
    ]);

    $step = collect(OrderTimelinePresenter::for($order))->firstWhere('code', 'cancelled');
    expect($step['reason'])->toBe('user_cancelled');
});

it('keeps internal notes out of every step', function () {
    $order = orderWithHistory([
        ['pending', 'awaiting_payment'],
        ['awaiting_payment', 'cancelled', 'user_cancelled'],
    ]);

    foreach (OrderTimelinePresenter::for($order) as $step) {
        expect($step)->not->toHaveKey('actor_id')
            ->not->toHaveKey('actor_type')
            ->not->toHaveKey('meta')
            ->not->toHaveKey('note');
    }
});

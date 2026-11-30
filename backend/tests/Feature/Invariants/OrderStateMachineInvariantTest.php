<?php

namespace Tests\Feature\Invariants;

use App\Actions\Orders\TransitionOrderStatusAction;
use App\Enums\OrderStatus;
use App\Events\OrderDelivered;
use App\Events\OrderShipped;
use App\Models\Orders\Order;
use App\Models\Orders\OrderStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/**
 * CF-09: Order State Machine Invariant Tests
 *
 * Invariant: An order cannot transition into a state not permitted by OrderStatus::allowedTransitions().
 * Invariant: Every transition MUST be recorded in OrderStatusHistory inside the transaction.
 * Invariant: Specific events (OrderShipped, OrderDelivered) must be dispatched only upon entering those states.
 */
describe('CF-09: Order State Machine Invariants', function () {
    beforeEach(function () {
        $this->action = app(TransitionOrderStatusAction::class);
        $this->user = User::factory()->create();
    });

    it('verifies the full exhaustive transition matrix for all state pairs', function () {
        $allStatuses = OrderStatus::cases();

        foreach ($allStatuses as $from) {
            foreach ($allStatuses as $to) {
                // Same state transition is never permitted
                if ($from === $to) {
                    continue;
                }

                $order = Order::factory()->create([
                    'user_id' => $this->user->id,
                    'status' => $from,
                ]);

                $isAllowed = $from->canTransitionTo($to);

                if ($isAllowed) {
                    $updated = $this->action->execute($order, $to, 'matrix_test', 'system');
                    expect($updated->status)->toBe($to);

                    $history = OrderStatusHistory::where('order_id', $order->id)->latest('id')->first();
                    expect($history)->not->toBeNull()
                        ->and($history->from_status)->toBe($from->value)
                        ->and($history->to_status)->toBe($to->value);
                } else {
                    expect(fn () => $this->action->execute($order, $to, 'illegal_move', 'system'))
                        ->toThrow(ValidationException::class);
                }
            }
        }
    });

    it('follows the complete valid fulfillment lifecycle and dispatches appropriate domain events', function () {
        Event::fake([OrderShipped::class, OrderDelivered::class]);

        $order = Order::factory()->create([
            'user_id' => $this->user->id,
            'status' => OrderStatus::Pending,
        ]);

        // Pending -> AwaitingPayment
        $order = $this->action->execute($order, OrderStatus::AwaitingPayment, 'initiated', 'user', $this->user->id);
        expect($order->status)->toBe(OrderStatus::AwaitingPayment);

        // AwaitingPayment -> Paid
        $order = $this->action->execute($order, OrderStatus::Paid, 'paid', 'system');
        expect($order->status)->toBe(OrderStatus::Paid)
            ->and($order->paid_at)->not->toBeNull();

        // Paid -> Processing
        $order = $this->action->execute($order, OrderStatus::Processing, 'preparing', 'admin');
        expect($order->status)->toBe(OrderStatus::Processing);

        // Processing -> Packed
        $order = $this->action->execute($order, OrderStatus::Packed, 'packed', 'admin');
        expect($order->status)->toBe(OrderStatus::Packed);

        // Packed -> Shipped (should dispatch OrderShipped)
        $order = $this->action->execute($order, OrderStatus::Shipped, 'shipped via tipax', 'admin');
        expect($order->status)->toBe(OrderStatus::Shipped);
        Event::assertDispatched(OrderShipped::class, fn ($e) => $e->orderId === $order->id);

        // Shipped -> Delivered (should dispatch OrderDelivered)
        $order = $this->action->execute($order, OrderStatus::Delivered, 'delivered', 'admin');
        expect($order->status)->toBe(OrderStatus::Delivered);
        Event::assertDispatched(OrderDelivered::class, fn ($e) => $e->orderId === $order->id);

        // Total 6 history entries created
        expect(OrderStatusHistory::where('order_id', $order->id)->count())->toBe(6);
    });

    it('stamps cancelled_at and records cancellation reason when cancelled', function () {
        $order = Order::factory()->create([
            'user_id' => $this->user->id,
            'status' => OrderStatus::AwaitingPayment,
        ]);

        $order = $this->action->execute($order, OrderStatus::Cancelled, 'user_timeout', 'system');

        expect($order->status)->toBe(OrderStatus::Cancelled)
            ->and($order->cancelled_at)->not->toBeNull()
            ->and($order->cancellation_reason)->toBe('user_timeout');
    });

    it('strictly forbids transitions from terminal states', function () {
        // Delivered cannot go back to AwaitingPayment or Paid
        $delivered = Order::factory()->create(['user_id' => $this->user->id, 'status' => OrderStatus::Delivered]);
        expect(fn () => $this->action->execute($delivered, OrderStatus::AwaitingPayment))
            ->toThrow(ValidationException::class);
        expect(fn () => $this->action->execute($delivered, OrderStatus::Paid))
            ->toThrow(ValidationException::class);

        // Refunded cannot transition anywhere
        $refunded = Order::factory()->create(['user_id' => $this->user->id, 'status' => OrderStatus::Refunded]);
        expect(fn () => $this->action->execute($refunded, OrderStatus::Paid))
            ->toThrow(ValidationException::class);
        expect(fn () => $this->action->execute($refunded, OrderStatus::Processing))
            ->toThrow(ValidationException::class);
    });
});

<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Orders\Order;
use App\Models\Orders\OrderStatusHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one place an order's status changes.
 *
 * Every transition goes through here — never `$order->status = X` in a
 * controller — because the state machine's legality, the history row, and
 * the eventual domain events all live in the same place.
 *
 * `TransitionOrderStatusAction` validates against
 * `OrderStatus::allowedTransitions()` before writing, so an impossible move
 * (`paid → awaiting_payment`) is a 422, not a data inconsistency.
 *
 * The history row is written inside the same DB transaction as the status
 * update so a crash between them cannot leave an order that "just changed"
 * with no record of who did it.
 */
final class TransitionOrderStatusAction
{
    /**
     * Move the order to a new status.
     *
     * @param  OrderStatus  $to       the destination state
     * @param  string|null  $note     why the move happened (user_cancelled, expired, paid, late_payment, …)
     * @param  string       $actorType who did it — user | system | admin
     * @param  int|null     $actorId   the user id when it is a person
     * @param  array<string, mixed>  $meta any extra payload the history row carries
     *
     * @throws ValidationException when the move is not allowed from the
     *                             current state.
     */
    public function execute(
        Order $order,
        OrderStatus $to,
        ?string $note = null,
        string $actorType = 'system',
        ?int $actorId = null,
        array $meta = [],
    ): Order {
        $order = DB::transaction(function () use ($order, $to, $note, $actorType, $actorId, $meta): Order {
            $order->refresh();

            if (! $order->status->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot transition order status from '{$order->status->value}' to '{$to->value}'.",
                ]);
            }

            $from = $order->status;
            $order->status = $to;

            // Stamp the timestamps that make the state meaningful.
            if ($to === OrderStatus::Paid) {
                $order->paid_at = now();
            } elseif ($to === OrderStatus::Delivered) {
                $order->delivered_at = now();
            } elseif ($to === OrderStatus::Cancelled) {
                $order->cancelled_at = now();
                $order->cancellation_reason = $note;
            }

            $order->save();

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'note' => $note,
                'meta' => $meta,
                'created_at' => now(),
            ]);

            return $order;
        });

        // The customer-facing events — after commit so a listener sees the
        // committed state, not an in-flight write. One event per transition,
        // carrying only ids.
        match ($to) {
            OrderStatus::Shipped => \App\Events\OrderShipped::dispatch($order->id, $order->number, $order->user_id),
            OrderStatus::Delivered => \App\Events\OrderDelivered::dispatch($order->id, $order->number, $order->user_id),
            default => null,
        };

        return $order;
    }
}

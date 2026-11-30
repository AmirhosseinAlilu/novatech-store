<?php

namespace App\Actions\Checkout;

use App\Actions\Orders\TransitionOrderStatusAction;
use App\Enums\OrderStatus;
use App\Events\OrderCancelled;
use App\Models\CouponUsage;
use App\Models\Orders\Order;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancel an order the customer asked to stop.
 *
 * Only a `pending` or `awaiting_payment` order may be cancelled — a paid
 * order is a refund concern, not a cancellation. The release happens inside
 * a transaction with the order locked so a concurrent payment callback can
 * never cancel and pay at the same time.
 */
final class CancelOrderAction
{
    public function __construct(
        private readonly TransitionOrderStatusAction $transition,
        private readonly InventoryService $inventory,
    ) {}

    public function execute(Order $order, string $reason = 'user_cancelled'): void
    {
        if (! $order->isCancellable()) {
            throw ValidationException::withMessages([
                'status' => ['This order cannot be cancelled.'],
            ]);
        }

        DB::transaction(function () use ($order, $reason): void {
            $order->refresh();

            // Release what the order holds: stock back on the shelf, coupon
            // back to the pool, pending payments marked cancelled.
            foreach ($order->items as $item) {
                $variant = ProductVariant::query()->lockForUpdate()->find($item->variant_id);
                if ($variant !== null) {
                    $this->inventory->release($variant, $item->quantity, $item);
                }
            }

            CouponUsage::query()
                ->where('order_id', $order->id)
                ->whereNull('released_at')
                ->update(['released_at' => now()]);

            // Placeholder attempts (created at order time, never handed to
            // the gateway) are cancelled outright. An attempt that was
            // already initiated stays pending: the bank may still settle it,
            // and the callback's late-success recovery is what decides
            // whether the order is revived or flagged requires_refund.
            $order->payments()
                ->where('status', 'pending')
                ->whereNull('initiated_at')
                ->update(['status' => 'cancelled']);

            $this->transition->execute($order, OrderStatus::Cancelled, $reason, 'user', $order->user_id);
        });

        OrderCancelled::dispatch($order->id, $order->number, $order->user_id, $reason);
    }
}

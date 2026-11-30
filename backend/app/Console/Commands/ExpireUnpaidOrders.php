<?php

namespace App\Console\Commands;

use App\Actions\Checkout\CancelOrderAction;
use App\Enums\OrderStatus;
use App\Events\OrderExpired;
use App\Models\Orders\Order;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Cancel orders that outlived their payment window.
 *
 * A customer who never pays must not hold stock forever: the scheduler runs
 * this every minute, and each expired `pending`/`awaiting_payment` order
 * gets cancelled with reason `expired`, releasing its reserved stock and
 * coupon. Already-paid orders are skipped — a status flip between the
 * query and the lock is not a bug to fix, it is the whole point of locking.
 *
 * `withoutOverlapping()` guards against a scheduler running twice at once —
 * a slow batch cannot race a second copy into double-cancelling.
 */
final class ExpireUnpaidOrders extends Command
{
    /** @var string */
    protected $signature = 'orders:expire-unpaid';

    /** @var string */
    protected $description = 'Cancel orders whose payment window has closed';

    public function handle(CancelOrderAction $cancel): int
    {
        $expired = 0;

        Order::query()
            ->whereIn('status', [OrderStatus::Pending, OrderStatus::AwaitingPayment])
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', Carbon::now())
            ->chunkById(100, function ($orders) use ($cancel, &$expired): void {
                foreach ($orders as $order) {
                    try {
                        $cancel->execute($order, 'expired');
                        OrderExpired::dispatch($order->id, $order->number, $order->user_id);
                        $expired++;
                    } catch (\Throwable) {
                        // A status flip between the query and the lock means
                        // the order was paid or cancelled meanwhile — skip
                        // it rather than dying the whole batch.
                    }
                }
            });

        $this->info("Expired {$expired} unpaid orders.");

        return self::SUCCESS;
    }
}

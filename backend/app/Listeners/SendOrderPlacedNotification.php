<?php

namespace App\Listeners;

use App\Events\OrderPlaced;
use App\Models\Orders\Order;
use App\Notifications\OrderPlacedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Order-confirmation listener — fires the notification after the order
 * transaction commits, so it always sees a fully written order.
 *
 * It is queued itself, so a slow mailer never delays the checkout response.
 * Failures land in the shop log and failed_jobs, never bubble back into the
 * order pipeline.
 */
final class SendOrderPlacedNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public function handle(OrderPlaced $event): void
    {
        if (! config('shop.notifications.enabled')) {
            return;
        }

        $order = Order::with('user')->find($event->orderId);

        if ($order === null) {
            return;
        }

        try {
            $order->user->notify(new OrderPlacedNotification($order));
        } catch (\Throwable $e) {
            Log::channel('shop')->warning('OrderPlaced notification failed', [
                'order_id' => $order->id,
                'order_number' => $order->number,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

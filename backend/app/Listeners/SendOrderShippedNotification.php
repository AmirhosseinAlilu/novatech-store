<?php

namespace App\Listeners;

use App\Events\OrderShipped;
use App\Models\Orders\Order;
use App\Notifications\OrderShippedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Shipped listener.
 */
final class SendOrderShippedNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public function handle(OrderShipped $event): void
    {
        if (! config('shop.notifications.enabled')) {
            return;
        }

        $order = Order::with(['user', 'shipment'])->find($event->orderId);

        if ($order === null) {
            return;
        }

        try {
            $order->user->notify(new OrderShippedNotification($order));
        } catch (\Throwable $e) {
            Log::channel('shop')->warning('OrderShipped notification failed', [
                'order_id' => $order->id,
                'order_number' => $order->number,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

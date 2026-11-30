<?php

namespace App\Listeners;

use App\Events\OrderDelivered;
use App\Models\Orders\Order;
use App\Notifications\OrderDeliveredNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Delivered listener.
 */
final class SendOrderDeliveredNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public function handle(OrderDelivered $event): void
    {
        if (! config('shop.notifications.enabled')) {
            return;
        }

        $order = Order::with('user')->find($event->orderId);

        if ($order === null) {
            return;
        }

        try {
            $order->user->notify(new OrderDeliveredNotification($order));
        } catch (\Throwable $e) {
            Log::channel('shop')->warning('OrderDelivered notification failed', [
                'order_id' => $order->id,
                'order_number' => $order->number,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

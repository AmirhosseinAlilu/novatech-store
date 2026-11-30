<?php

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Models\Orders\Order;
use App\Notifications\OrderPaidNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Payment-confirmation listener.
 */
final class SendOrderPaidNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public function handle(OrderPaid $event): void
    {
        if (! config('shop.notifications.enabled')) {
            return;
        }

        $order = Order::with('user')->find($event->orderId);

        if ($order === null) {
            return;
        }

        try {
            $order->user->notify(new OrderPaidNotification($order));
        } catch (\Throwable $e) {
            Log::channel('shop')->warning('OrderPaid notification failed', [
                'order_id' => $order->id,
                'order_number' => $order->number,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

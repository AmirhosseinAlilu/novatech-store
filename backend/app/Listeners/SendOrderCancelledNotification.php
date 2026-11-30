<?php

namespace App\Listeners;

use App\Events\OrderCancelled;
use App\Events\OrderExpired;
use App\Models\Orders\Order;
use App\Notifications\OrderCancelledNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Order-cancelled listener — covers both user cancels and expiries, which
 * is why it registers on both events.
 */
final class SendOrderCancelledNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public function handle(OrderCancelled|OrderExpired $event): void
    {
        if (! config('shop.notifications.enabled')) {
            return;
        }

        $order = Order::with('user')->find($event->orderId);

        if ($order === null) {
            return;
        }

        $reason = $event instanceof OrderExpired ? 'expired' : ($event->reason ?? 'user_cancelled');

        try {
            $order->user->notify(new OrderCancelledNotification($order, $reason));
        } catch (\Throwable $e) {
            Log::channel('shop')->warning('OrderCancelled notification failed', [
                'order_id' => $order->id,
                'order_number' => $order->number,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

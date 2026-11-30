<?php

namespace App\Listeners;

use App\Events\PaymentFailed;
use App\Models\Orders\Order;
use App\Notifications\PaymentFailedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Payment-failure listener — tells the customer they can retry.
 */
final class SendPaymentFailedNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public function handle(PaymentFailed $event): void
    {
        if (! config('shop.notifications.enabled')) {
            return;
        }

        $order = Order::with('user')->find($event->orderId);

        if ($order === null) {
            return;
        }

        try {
            $order->user->notify(
                new PaymentFailedNotification($order, $event->status, $event->paymentId),
            );
        } catch (\Throwable $e) {
            Log::channel('shop')->warning('PaymentFailed notification failed', [
                'order_id' => $order->id,
                'order_number' => $order->number,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

<?php

namespace App\Notifications;

use App\Models\Orders\Order;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The order was cancelled — by the customer or by expiry.
 */
final class OrderCancelledNotification extends OrderNotification
{
    public function __construct(
        Order $order,
        private string $reason,
    ) {
        parent::__construct($order);
    }

    protected function dedupeKey(): string
    {
        return 'order.cancelled:'.$this->order->id;
    }

    protected function title(): string
    {
        return 'Order Cancelled';
    }

    protected function body(): string
    {
        return 'Order #' . $this->order->number . ' has been cancelled.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->title().' — '.$this->order->number)
            ->view('emails.order-cancelled', [
                'order' => $this->order,
                'url' => config('shop.frontend_url').'/orders/'.$this->order->number,
                'reason' => $this->reason,
            ]);
    }
}

<?php

namespace App\Notifications;

use App\Models\Orders\Order;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The order-confirmation mail + bell entry.
 *
 * Sent when the cart becomes an order — the customer committed but has not
 * paid yet, so the email says "we have your order, pay before the window
 * closes".
 */
final class OrderPlacedNotification extends OrderNotification
{
    protected function dedupeKey(): string
    {
        return 'order.placed:'.$this->order->id;
    }

    protected function title(): string
    {
        return 'Order Placed';
    }

    protected function body(): string
    {
        return 'Order #' . $this->order->number . ' has been placed and is awaiting payment.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->title().' — '.$this->order->number)
            ->view('emails.order-placed', [
                'order' => $this->order,
                'url' => config('shop.frontend_url').'/orders/'.$this->order->number,
                'expires_at' => $this->order->expires_at,
            ]);
    }
}

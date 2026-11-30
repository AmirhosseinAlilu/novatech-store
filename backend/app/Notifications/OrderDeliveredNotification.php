<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * The parcel was delivered — the order's happy end.
 */
final class OrderDeliveredNotification extends OrderNotification
{
    protected function dedupeKey(): string
    {
        return 'order.delivered:'.$this->order->id;
    }

    protected function title(): string
    {
        return 'Order Delivered';
    }

    protected function body(): string
    {
        return 'Order #' . $this->order->number . ' has been delivered.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->title().' — '.$this->order->number)
            ->view('emails.order-delivered', [
                'order' => $this->order,
                'url' => config('shop.frontend_url').'/orders/'.$this->order->number,
            ]);
    }
}

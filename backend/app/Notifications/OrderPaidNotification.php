<?php

namespace App\Notifications;

use App\Models\Orders\Order;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Payment confirmed — money is in and the sale is real.
 */
final class OrderPaidNotification extends OrderNotification
{
    protected function dedupeKey(): string
    {
        return 'order.paid:'.$this->order->id;
    }

    protected function title(): string
    {
        return 'Payment Confirmed';
    }

    protected function body(): string
    {
        return 'Payment for order #' . $this->order->number . ' has been confirmed.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->title().' — '.$this->order->number)
            ->view('emails.order-paid', [
                'order' => $this->order,
                'url' => config('shop.frontend_url').'/orders/'.$this->order->number,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSms(object $notifiable): array
    {
        $amountCents = (int) ($this->order->grand_total ?? 0);
        $amountFormatted = '$' . number_format($amountCents / 100, 2);

        return [
            'template' => 'order_paid',
            'params' => [
                'number' => $this->order->number,
                'order_number' => $this->order->number,
                'amount_formatted' => $amountFormatted,
            ],
            'dedupe_key' => 'sms:order.paid:'.$this->order->id,
            'purpose' => 'transactional',
        ];
    }
}

<?php

namespace App\Notifications;

use App\Models\Orders\Order;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Payment failed or cancelled at the gateway — the customer can retry
 * within the window.
 */
final class PaymentFailedNotification extends OrderNotification
{
    public function __construct(
        Order $order,
        private string $reason,
        private int $paymentId,
    ) {
        parent::__construct($order);
    }

    protected function dedupeKey(): string
    {
        return 'payment.failed:'.$this->paymentId;
    }

    protected function title(): string
    {
        return 'Payment Failed';
    }

    protected function body(): string
    {
        return 'Payment for order #' . $this->order->number . ' could not be completed. Please try again.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->title().' — '.$this->order->number)
            ->view('emails.payment-failed', [
                'order' => $this->order,
                'url' => config('shop.frontend_url').'/orders/'.$this->order->number,
                'reason' => $this->reason,
            ]);
    }
}

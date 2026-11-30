<?php

namespace App\Notifications;

use App\Models\Orders\Order;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The parcel left the warehouse — carrier and tracking code if present.
 */
final class OrderShippedNotification extends OrderNotification
{
    protected function dedupeKey(): string
    {
        return 'order.shipped:'.$this->order->id;
    }

    protected function title(): string
    {
        return 'Order Shipped';
    }

    protected function body(): string
    {
        return 'Order #' . $this->order->number . ' has been shipped.';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $shipment = $this->order->shipment;

        return (new MailMessage())
            ->subject($this->title().' — '.$this->order->number)
            ->view('emails.order-shipped', [
                'order' => $this->order,
                'url' => config('shop.frontend_url').'/orders/'.$this->order->number,
                'carrier' => $shipment?->carrier,
                'tracking_code' => $shipment?->tracking_code,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSms(object $notifiable): array
    {
        $shipment = $this->order->shipment;

        return [
            'template' => 'order_shipped',
            'params' => [
                'number' => $this->order->number,
                'order_number' => $this->order->number,
                'tracking' => $shipment?->tracking_code ?? 'N/A',
                'tracking_code' => $shipment?->tracking_code ?? 'N/A',
                'carrier' => $shipment?->carrier ?? 'Standard Express',
            ],
            'dedupe_key' => 'sms:order.shipped:'.$this->order->id,
            'purpose' => 'transactional',
        ];
    }
}

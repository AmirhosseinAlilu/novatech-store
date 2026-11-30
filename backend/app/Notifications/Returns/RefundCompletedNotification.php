<?php

namespace App\Notifications\Returns;

use App\Models\Returns\Refund;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class RefundCompletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(
        public Refund $refund,
    ) {}

    protected function dedupeKey(): string
    {
        return 'refund.completed:'.$this->refund->id;
    }

    protected function title(): string
    {
        return 'Refund Completed';
    }

    protected function body(): string
    {
        $amountFormatted = '$' . number_format(((int) $this->refund->amount) / 100, 2);
        $ref = $this->refund->external_reference ?? $this->refund->gateway_reference ?? '---';

        return "A refund of {$amountFormatted} for order #{$this->refund->order?->number} has been completed (Reference: {$ref}).";
    }

    protected function url(): string
    {
        if ($this->refund->returnRequest) {
            return config('shop.frontend_url', 'http://localhost:5173').'/account/returns/'.$this->refund->returnRequest->number;
        }

        return config('shop.frontend_url', 'http://localhost:5173').'/orders/'.$this->refund->order?->number;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = [];

        if (! empty($notifiable->email)) {
            $channels[] = 'mail';
        }

        if (! $this->alreadyNotified($notifiable)) {
            $channels[] = 'database';
        }

        if (method_exists($this, 'toSms')) {
            $channels[] = SmsChannel::class;
        }

        return $channels;
    }

    protected function alreadyNotified(object $notifiable): bool
    {
        if (! method_exists($notifiable, 'notifications')) {
            return false;
        }

        return $notifiable->notifications()
            ->where('data->dedupe_key', $this->dedupeKey())
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'dedupe_key' => $this->dedupeKey(),
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url(),
            'refund_id' => $this->refund->id,
            'amount' => $this->refund->amount,
            'order_number' => $this->refund->order?->number,
            'return_number' => $this->refund->returnRequest?->number,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->title().' — Order #'.$this->refund->order?->number)
            ->line($this->body())
            ->action('View Order', $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toSms(object $notifiable): array
    {
        $amountFormatted = '$' . number_format(((int) $this->refund->amount) / 100, 2);

        return [
            'template' => 'refund_completed',
            'params' => [
                'amount_formatted' => $amountFormatted,
                'order_number' => $this->refund->order?->number ?? '',
            ],
            'dedupe_key' => 'sms:refund.completed:'.$this->refund->id,
            'purpose' => 'transactional',
        ];
    }
}

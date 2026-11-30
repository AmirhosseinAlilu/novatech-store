<?php

namespace App\Notifications\Returns;

use App\Models\Returns\ReturnRequest;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

abstract class ReturnNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(
        public ReturnRequest $returnRequest,
    ) {}

    abstract protected function dedupeKey(): string;

    abstract protected function title(): string;

    abstract protected function body(): string;

    protected function url(): string
    {
        return config('shop.frontend_url', 'http://localhost:5173').'/account/returns/'.$this->returnRequest->number;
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
            'return_number' => $this->returnRequest->number,
            'order_number' => $this->returnRequest->order?->number,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject($this->title().' — Return #'.$this->returnRequest->number)
            ->line($this->body())
            ->action('View Return Details', $this->url());
    }
}

<?php

namespace App\Notifications;

use App\Enums\ModerationReason;
use App\Models\Review;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A review was rejected — the customer is told the reason LABEL, never
 * the moderator's internal note.
 */
final class ReviewRejectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @var int */
    public $tries = 3;

    /** @var list<int> */
    public $backoff = [60, 300, 900];

    public function __construct(
        public Review $review,
        public ModerationReason $reason,
    ) {}

    public function via(object $notifiable): array
    {
        $channels = [];

        if ($notifiable->email) {
            $channels[] = 'mail';
        }

        if (! $notifiable->notifications()
            ->where('data->dedupe_key', $this->toArray($notifiable)['dedupe_key'])
            ->exists()) {
            $channels[] = 'database';
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'dedupe_key' => 'review.rejected:'.$this->review->id.':'.$this->review->revision,
            'title' => 'Review Not Approved',
            'body' => 'Your review for "' . $this->review->product->name . '" was not approved. Reason: '.$this->reason->label().'.',
            'url' => '/products/'.$this->review->product->slug.'#reviews',
            'product_slug' => $this->review->product->slug,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Your review was not approved — '.$this->review->product->name)
            ->view('emails.review-rejected', [
                'review' => $this->review,
                'reason' => $this->reason->label(),
                'url' => config('shop.frontend_url').'/products/'.$this->review->product->slug.'#reviews',
            ]);
    }
}

<?php

namespace App\Notifications;

use App\Models\Review;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A review was approved — the customer sees their words count.
 *
 * The dedupe key carries the revision so a re-approval after an edit
 * notifies again — it is a different thing from the first approval.
 */
final class ReviewApprovedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @var int */
    public $tries = 3;

    /** @var list<int> */
    public $backoff = [60, 300, 900];

    public function __construct(
        public Review $review,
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
            'dedupe_key' => 'review.approved:'.$this->review->id.':'.$this->review->revision,
            'title' => 'Review Approved',
            'body' => 'Your review for "' . $this->review->product->name . '" has been published.',
            'url' => '/products/'.$this->review->product->slug.'#reviews',
            'product_slug' => $this->review->product->slug,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Your review has been approved — '.$this->review->product->name)
            ->view('emails.review-approved', [
                'review' => $this->review,
                'url' => config('shop.frontend_url').'/products/'.$this->review->product->slug.'#reviews',
            ]);
    }
}

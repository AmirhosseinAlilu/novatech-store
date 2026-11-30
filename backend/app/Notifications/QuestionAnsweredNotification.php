<?php

namespace App\Notifications;

use App\Models\Question;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A staff member answered a customer question — the answer is live.
 */
final class QuestionAnsweredNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @var int */
    public $tries = 3;

    /** @var list<int> */
    public $backoff = [60, 300, 900];

    public function __construct(
        public Question $question,
        public int $answerId,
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
        $storeName = (string) config('app.name', 'NovaTech Store');

        return [
            'dedupe_key' => 'question.answered:'.$this->answerId,
            'title' => 'Your question was answered',
            'body' => 'Your question about "' . $this->question->product->name . "\" has been answered by {$storeName}.",
            'url' => '/products/'.$this->question->product->slug.'#questions',
            'product_slug' => $this->question->product->slug,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject('Your question was answered — '.$this->question->product->name)
            ->view('emails.question-answered', [
                'question' => $this->question,
                'url' => config('shop.frontend_url').'/products/'.$this->question->product->slug.'#questions',
            ]);
    }
}

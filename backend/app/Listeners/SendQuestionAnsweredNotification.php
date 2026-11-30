<?php

namespace App\Listeners;

use App\Events\QuestionAnswered;
use App\Models\Question;
use App\Notifications\QuestionAnsweredNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Question-answered listener.
 */
final class SendQuestionAnsweredNotification implements ShouldQueue
{
    use InteractsWithQueue;

    public $tries = 3;

    public $backoff = [60, 300, 900];

    public function handle(QuestionAnswered $event): void
    {
        if (! config('shop.notifications.enabled')) {
            return;
        }

        $question = Question::with(['product', 'user'])->find($event->questionId);

        if ($question === null) {
            return;
        }

        try {
            $question->user->notify(new QuestionAnsweredNotification($question, $event->answerId));
        } catch (\Throwable $e) {
            Log::channel('shop')->warning('QuestionAnswered notification failed', [
                'question_id' => $question->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

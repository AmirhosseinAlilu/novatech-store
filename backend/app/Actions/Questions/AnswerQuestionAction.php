<?php

namespace App\Actions\Questions;

use App\Enums\QuestionStatus;
use App\Events\QuestionAnswered;
use App\Models\Answer;
use App\Models\Question;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A staff member answers a customer question.
 *
 * Answering approves a pending question implicitly — a staff answer to a
 * hidden question is useless, and the customer's question deserves to be
 * public once the store has replied. The transaction writes the answer,
 * approves the question if needed, stamps `answered_at`, and writes the
 * audit row; the event fires after commit so the notification sees the
 * committed state.
 */
final class AnswerQuestionAction
{
    public function execute(Question $question, \App\Models\User $staff, string $body): Answer
    {
        $body = \App\Support\Text\UserTextSanitizer::clean($body);

        if ($body === '') {
            throw ValidationException::withMessages(['body' => ['required']]);
        }

        return DB::transaction(function () use ($question, $staff, $body): Answer {
            $question->refresh();

            $answer = $question->answers()->create([
                'user_id' => $staff->id,
                'body' => $body,
            ]);

            $changed = false;

            if ($question->status === QuestionStatus::Pending) {
                $question->status = QuestionStatus::Approved;
                $question->moderated_by = $staff->id;
                $question->moderated_at = now();
                $question->moderation_reason = null;
                $question->moderation_note = null;
                $changed = true;
            }

            $question->answered_at = now();
            $question->save();

            if ($changed) {
                AuditLogger::record('question.approve', 'question', $question->id, $staff->id, [
                    'product_id' => $question->product_id,
                    'via' => 'answer',
                ]);
            }

            AuditLogger::record('question.answer', 'question', $question->id, $staff->id, [
                'product_id' => $question->product_id,
                'answer_id' => $answer->id,
            ]);

            QuestionAnswered::dispatch($question->id, $answer->id, $question->user_id, $question->product_id);

            return $answer;
        });
    }
}

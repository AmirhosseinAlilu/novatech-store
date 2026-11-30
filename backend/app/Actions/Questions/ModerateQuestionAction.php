<?php

namespace App\Actions\Questions;

use App\Enums\ModerationReason;
use App\Enums\QuestionStatus;
use App\Models\Question;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The moderator's judgement on a question — same state machine as reviews.
 *
 * Idempotent on re-approve: approving an already-approved question is a
 * no-op, not a duplicate audit row.
 */
final class ModerateQuestionAction
{
    public function approve(Question $question, \App\Models\User $moderator): Question
    {
        if ($question->status === QuestionStatus::Approved) {
            return $question;
        }

        if (! $question->status->canTransitionTo(QuestionStatus::Approved)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot approve question from status '{$question->status->value}'."],
            ]);
        }

        return DB::transaction(function () use ($question, $moderator): Question {
            $question->refresh();

            $question->status = QuestionStatus::Approved;
            $question->moderated_by = $moderator->id;
            $question->moderated_at = now();
            $question->moderation_reason = null;
            $question->moderation_note = null;
            $question->save();

            AuditLogger::record('question.approve', 'question', $question->id, $moderator->id, [
                'product_id' => $question->product_id,
            ]);

            return $question;
        });
    }

    public function reject(Question $question, \App\Models\User $moderator, string $reason, ?string $note): Question
    {
        $reasonEnum = ModerationReason::tryFrom($reason);
        if ($reasonEnum === null) {
            throw ValidationException::withMessages(['reason' => ['invalid_reason']]);
        }

        if ($question->status === QuestionStatus::Rejected) {
            return $question;
        }

        if (! $question->status->canTransitionTo(QuestionStatus::Rejected)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot reject question from status '{$question->status->value}'."],
            ]);
        }

        return DB::transaction(function () use ($question, $moderator, $reasonEnum, $note): Question {
            $question->refresh();

            $question->status = QuestionStatus::Rejected;
            $question->moderated_by = $moderator->id;
            $question->moderated_at = now();
            $question->moderation_reason = $reasonEnum->value;
            $question->moderation_note = $note !== '' ? $note : null;
            $question->save();

            AuditLogger::record('question.reject', 'question', $question->id, $moderator->id, [
                'product_id' => $question->product_id,
                'reason' => $reasonEnum->value,
            ]);

            return $question;
        });
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations\Drafts;

use App\Actions\Questions\AnswerQuestionAction;
use App\Actions\Reviews\ModerateReviewAction;
use App\Enums\ModerationReason;
use App\Models\Integrations\AgentDraft;
use App\Models\Orders\Order;
use App\Models\Question;
use App\Models\Review;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ApproveDraftController
{
    /**
     * POST /api/v1/admin/drafts/{draft}/approve
     */
    public function __invoke(Request $request, AgentDraft $draft): JsonResponse
    {
        if ($draft->status !== 'pending') {
            return ApiResponse::error('INVALID_STATE', __('Only pending drafts can be approved.'), 422);
        }

        $user = $request->user();

        $actionTaken = DB::transaction(function () use ($draft, $user): array {
            $action = ['action' => 'approved_manually'];

            if ($draft->type === 'answer' && $draft->target_type === 'question') {
                $question = Question::query()->find($draft->target_id);
                if ($question) {
                    $text = (string) ($draft->content['text'] ?? $draft->content['answer'] ?? '');
                    if (! empty($text)) {
                        app(AnswerQuestionAction::class)->execute($question, $user, $text);
                        $action = ['action' => 'answer_created', 'question_id' => $question->id];
                    }
                }
            } elseif ($draft->type === 'review_triage' && $draft->target_type === 'review') {
                $review = Review::query()->find($draft->target_id);
                if ($review) {
                    $decision = $draft->content['action'] ?? 'approve';
                    $moderator = app(ModerateReviewAction::class);

                    if ($decision === 'reject') {
                        $reason = ModerationReason::tryFrom((string) ($draft->content['reason'] ?? '')) ?? ModerationReason::Inappropriate;
                        $note = (string) ($draft->content['note'] ?? 'Rejected by moderator via draft triage.');
                        $moderator->reject($review, $user, $reason, $note);
                        $action = ['action' => 'review_rejected', 'review_id' => $review->id];
                    } else {
                        $moderator->approve($review, $user);
                        $action = ['action' => 'review_approved', 'review_id' => $review->id];
                    }
                }
            } elseif ($draft->type === 'order_note' && $draft->target_type === 'order') {
                $order = Order::query()->find($draft->target_id);
                if ($order) {
                    $noteText = (string) ($draft->content['text'] ?? $draft->content['note'] ?? '');
                    if (! empty($noteText)) {
                        $order->notes()->create([
                            'user_id' => $user->id,
                            'author_name' => $user->name,
                            'note' => $noteText,
                        ]);
                        $action = ['action' => 'order_note_created', 'order_id' => $order->id];
                    }
                }
            }

            $draft->status = 'approved';
            $draft->reviewed_by = $user->id;
            $draft->reviewed_at = now();
            $draft->action_taken = $action;
            $draft->save();

            AuditLogger::record('draft.approved', 'agent_draft', $draft->id, $user->id, [
                'type' => $draft->type,
                'target_type' => $draft->target_type,
                'target_id' => $draft->target_id,
                'action_taken' => $action,
            ]);

            return $action;
        });

        return ApiResponse::success([
            'draft' => [
                'id' => $draft->id,
                'status' => $draft->status,
                'reviewed_by' => $user->name,
                'reviewed_at' => $draft->reviewed_at?->toIso8601ZuluString(),
                'action_taken' => $actionTaken,
            ],
        ]);
    }
}

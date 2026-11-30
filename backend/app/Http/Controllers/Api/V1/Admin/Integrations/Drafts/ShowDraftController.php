<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations\Drafts;

use App\Models\Integrations\AgentDraft;
use App\Models\Orders\Order;
use App\Models\Question;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

final class ShowDraftController
{
    /**
     * GET /api/v1/admin/drafts/{draft}
     */
    public function __invoke(AgentDraft $draft): JsonResponse
    {
        $draft->loadMissing(['client', 'reviewer']);

        $target = $draft->resolveTarget();
        $targetData = null;

        if ($target instanceof Question) {
            $targetData = [
                'id' => $target->id,
                'type' => 'question',
                'product_name' => $target->product?->name ?? '',
                'body' => $target->body,
                'status' => (string) ($target->status->value ?? $target->status),
                'answered_at' => $target->answered_at?->toIso8601ZuluString(),
            ];
        } elseif ($target instanceof Review) {
            $targetData = [
                'id' => $target->id,
                'type' => 'review',
                'product_name' => $target->product?->name ?? '',
                'rating' => (int) $target->rating,
                'comment' => $target->comment ?? $target->body,
                'status' => (string) ($target->status->value ?? $target->status),
            ];
        } elseif ($target instanceof Order) {
            $targetData = [
                'id' => $target->id,
                'type' => 'order',
                'number' => $target->number,
                'status' => (string) ($target->status->value ?? $target->status),
                'grand_total' => (int) $target->grand_total,
            ];
        }

        return ApiResponse::success([
            'draft' => [
                'id' => $draft->id,
                'client' => $draft->client ? [
                    'id' => $draft->client->id,
                    'name' => $draft->client->name,
                ] : null,
                'type' => $draft->type,
                'target_type' => $draft->target_type,
                'target_id' => $draft->target_id,
                'content' => $draft->content,
                'confidence' => $draft->confidence,
                'reasoning' => $draft->reasoning,
                'status' => $draft->status,
                'reviewed_by' => $draft->reviewer?->name,
                'reviewed_at' => $draft->reviewed_at?->toIso8601ZuluString(),
                'rejection_reason' => $draft->rejection_reason,
                'action_taken' => $draft->action_taken,
                'created_at' => $draft->created_at?->toIso8601ZuluString(),
                'live_target' => $targetData,
            ],
        ]);
    }
}

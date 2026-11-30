<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations\Drafts;

use App\Models\Integrations\AgentDraft;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListDraftsController
{
    /**
     * GET /api/v1/admin/drafts
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:pending,approved,rejected'],
            'type' => ['nullable', 'string', 'in:answer,review_triage,product_faq,order_note'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $query = AgentDraft::query()
            ->with(['client', 'reviewer'])
            ->latest();

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        $limit = (int) ($validated['limit'] ?? 15);
        $paginator = $query->paginate($limit);

        $items = collect($paginator->items())->map(fn (AgentDraft $draft) => [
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
        ]);

        return ApiResponse::success([
            'drafts' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}

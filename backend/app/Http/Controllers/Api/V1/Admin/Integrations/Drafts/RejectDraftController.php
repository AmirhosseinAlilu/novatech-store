<?php

namespace App\Http\Controllers\Api\V1\Admin\Integrations\Drafts;

use App\Models\Integrations\AgentDraft;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RejectDraftController
{
    /**
     * POST /api/v1/admin/drafts/{draft}/reject
     */
    public function __invoke(Request $request, AgentDraft $draft): JsonResponse
    {
        if ($draft->status !== 'pending') {
            return ApiResponse::error('INVALID_STATE', __('Only pending drafts can be rejected.'), 422);
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $user = $request->user();

        $draft->status = 'rejected';
        $draft->reviewed_by = $user->id;
        $draft->reviewed_at = now();
        $draft->rejection_reason = $validated['rejection_reason'];
        $draft->save();

        AuditLogger::record('draft.rejected', 'agent_draft', $draft->id, $user->id, [
            'type' => $draft->type,
            'target_type' => $draft->target_type,
            'target_id' => $draft->target_id,
            'rejection_reason' => $draft->rejection_reason,
        ]);

        return ApiResponse::success([
            'draft' => [
                'id' => $draft->id,
                'status' => $draft->status,
                'reviewed_by' => $user->name,
                'reviewed_at' => $draft->reviewed_at?->toIso8601ZuluString(),
                'rejection_reason' => $draft->rejection_reason,
            ],
        ]);
    }
}

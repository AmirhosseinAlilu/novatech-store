<?php

namespace App\Http\Controllers\Api\V1\Admin\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Messaging\MessageSuppression;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DestroySuppressionController extends Controller
{
    public function __invoke(int $id, Request $request): JsonResponse
    {
        $suppression = MessageSuppression::findOrFail($id);

        AuditLogger::record(
            action: 'messaging.suppression_removed',
            entityType: 'message_suppressions',
            entityId: $suppression->id,
            userId: $request->user()->id,
            metadata: [
                'channel' => $suppression->channel,
                'reason' => $suppression->reason,
            ]
        );

        $suppression->delete();

        return ApiResponse::success(['status' => 'deleted']);
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * DELETE /api/v1/notifications/{id} — own notifications only, idempotent.
 */
final class DestroyNotificationController extends Controller
{
    public function __invoke(Request $request, string $notification): JsonResponse
    {
        $row = DatabaseNotification::query()
            ->where('id', $notification)
            ->where('notifiable_type', get_class($request->user()))
            ->where('notifiable_id', $request->user()->id)
            ->firstOrFail();

        $row->delete();

        return ApiResponse::success(null, [], 204);
    }
}

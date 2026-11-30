<?php

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/notifications — the caller's own bell entries, newest first.
 */
final class ListNotificationsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = $user->notifications()
            ->orderByDesc('created_at');

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $notifications = $query->paginate(
            min(max(1, (int) $request->query('per_page', 20)), 50),
        );

        return ApiResponse::success(
            NotificationResource::collection($notifications),
            ApiResponse::paginationMeta($notifications),
        );
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin\Messaging;

use App\Http\Controllers\Controller;
use App\Models\Messaging\SmsMessage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ListSmsMessagesController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = SmsMessage::query()->latest('id');

        if ($request->filled('purpose')) {
            $query->where('purpose', $request->input('purpose'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('recipient_masked')) {
            $query->where('recipient_masked', 'like', '%' . $request->input('recipient_masked') . '%');
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to'));
        }

        $perPage = min((int) $request->input('per_page', 20), 100);
        $paginator = $query->paginate($perPage);

        return ApiResponse::success($paginator);
    }
}

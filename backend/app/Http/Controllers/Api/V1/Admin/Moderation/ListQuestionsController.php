<?php

namespace App\Http\Controllers\Api\V1\Admin\Moderation;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuestionResource;
use App\Models\Question;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/v1/admin/questions — the question moderation queue.
 *
 * Both moderators and answerers land here — the answerer's "needs a reply"
 * list is the same data filtered differently.
 */
final class ListQuestionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $status = $request->query('status', 'pending');
        if (! in_array($status, ['pending', 'approved', 'rejected'], true)) {
            return ApiResponse::error('invalid_status', 'Invalid moderation status.', 422);
        }

        $query = Question::query()
            ->with(['user', 'product', 'answers.user', 'moderator'])
            ->where('status', $status);

        $answered = $request->query('answered');
        if ($answered !== null && $answered !== '') {
            $answered = filter_var($answered, FILTER_VALIDATE_BOOLEAN);
            if ($answered) {
                $query->whereNotNull('answered_at');
            } else {
                $query->whereNull('answered_at');
            }
        }

        if ($productId = $request->query('product')) {
            $query->where('product_id', (int) $productId);
        }

        $perPage = min(max(1, (int) $request->query('per_page', 20)), 50);
        $questions = $query->orderByDesc('created_at')->paginate($perPage);

        $counts = Question::query()
            ->select('status', DB::raw('count(*) as n'))
            ->groupBy('status')
            ->pluck('n', 'status')
            ->map(fn ($v) => (int) $v)
            ->all();

        return ApiResponse::success(
            \App\Http\Resources\AdminQuestionResource::collection($questions),
            array_merge(
                ApiResponse::paginationMeta($questions),
                ['counts' => [
                    'pending' => $counts['pending'] ?? 0,
                    'approved' => $counts['approved'] ?? 0,
                    'rejected' => $counts['rejected'] ?? 0,
                ]],
            ),
        );
    }
}

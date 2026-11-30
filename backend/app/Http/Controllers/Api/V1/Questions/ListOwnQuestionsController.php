<?php

namespace App\Http\Controllers\Api\V1\Questions;

use App\Http\Controllers\Controller;
use App\Http\Resources\OwnQuestionResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/account/questions — the caller's own questions, every status.
 */
final class ListOwnQuestionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $questions = $request->user()->questions()
            ->with(['product', 'answers.user'])
            ->orderByDesc('created_at')
            ->paginate(min(max(1, (int) $request->query('per_page', 10)), 30));

        return ApiResponse::success(
            OwnQuestionResource::collection($questions),
            ApiResponse::paginationMeta($questions),
        );
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin\Moderation;

use App\Actions\Questions\ModerateQuestionAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminQuestionResource;
use App\Models\Question;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/admin/questions/{id}/approve — publish the question.
 */
final class ApproveQuestionController extends Controller
{
    public function __invoke(Request $request, Question $question, ModerateQuestionAction $action): JsonResponse
    {
        try {
            $action->approve($question, $request->user());
        } catch (ValidationException $e) {
            return ApiResponse::error('cannot_approve', $e->getMessage(), 422);
        }

        return ApiResponse::success(new AdminQuestionResource($question->fresh(['user', 'product', 'answers.user', 'moderator'])));
    }
}

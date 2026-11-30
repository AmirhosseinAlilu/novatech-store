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
 * POST /api/v1/admin/questions/{id}/reject — reject the question.
 */
final class RejectQuestionController extends Controller
{
    public function __invoke(Request $request, Question $question, ModerateQuestionAction $action): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'in:spam,offensive,off_topic,personal_info,fake,other'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $action->reject($question, $request->user(), $validated['reason'], $validated['note'] ?? null);
        } catch (ValidationException $e) {
            return ApiResponse::error('cannot_reject', $e->getMessage(), 422);
        }

        return ApiResponse::success(new AdminQuestionResource($question->fresh(['user', 'product', 'answers.user', 'moderator'])));
    }
}

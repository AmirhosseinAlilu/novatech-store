<?php

namespace App\Http\Controllers\Api\V1\Admin\Moderation;

use App\Actions\Questions\AnswerQuestionAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminQuestionResource;
use App\Models\Question;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/admin/questions/{id}/answers — the store's reply.
 */
final class AnswerQuestionController extends Controller
{
    public function __invoke(Request $request, Question $question, AnswerQuestionAction $action): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:2000'],
        ]);

        try {
            $answer = $action->execute($question, $request->user(), $validated['body']);
        } catch (ValidationException $e) {
            return ApiResponse::error('cannot_answer', $e->getMessage(), 422);
        }

        return ApiResponse::created([
            'id' => $answer->id,
            'body' => $answer->body,
            'question' => new AdminQuestionResource($question->fresh(['user', 'product', 'answers.user', 'moderator'])),
        ]);
    }
}

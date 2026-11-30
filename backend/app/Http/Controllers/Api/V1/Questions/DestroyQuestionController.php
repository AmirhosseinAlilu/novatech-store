<?php

namespace App\Http\Controllers\Api\V1\Questions;

use App\Http\Controllers\Controller;
use App\Models\Question;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/v1/questions/{id} — delete the caller's own question.
 *
 * Cascades the answers, so the question and every reply it drew go away
 * together. A stranger's id answers 404.
 */
final class DestroyQuestionController extends Controller
{
    public function __invoke(Request $request, int $question): JsonResponse
    {
        $row = Question::query()->findOrFail($question);

        if ($row->user_id !== $request->user()->id) {
            abort(404);
        }

        $row->delete();

        return ApiResponse::success(null, [], 204);
    }
}

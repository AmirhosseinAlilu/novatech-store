<?php

namespace App\Http\Controllers\Api\V1\Admin\Moderation;

use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * DELETE /api/v1/admin/answers/{id} — remove a staff answer.
 *
 * Clears the question's `answered_at` when the last answer goes away — a
 * question with no answers is unanswered again.
 */
final class DestroyAnswerController extends Controller
{
    public function __invoke(Answer $answer): JsonResponse
    {
        $question = $answer->question;

        $answer->delete();

        if ($question->answers()->count() === 0) {
            $question->update(['answered_at' => null]);
        }

        return ApiResponse::success(null, [], 204);
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Admin\Moderation;

use App\Http\Controllers\Controller;
use App\Models\Answer;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PATCH /api/v1/admin/answers/{id} — edit a staff answer.
 *
 * The responder's own answer and any moderator's hand on it; the public
 * never knows who wrote it, so editing is a content fix, not an identity
 * problem.
 */
final class UpdateAnswerController extends Controller
{
    public function __invoke(Request $request, Answer $answer): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:2000'],
        ]);

        $answer->update(['body' => \App\Support\Text\UserTextSanitizer::clean($validated['body'])]);

        return ApiResponse::success(['id' => $answer->id]);
    }
}

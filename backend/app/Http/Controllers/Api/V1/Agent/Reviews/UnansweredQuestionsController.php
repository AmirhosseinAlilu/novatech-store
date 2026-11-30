<?php

namespace App\Http\Controllers\Api\V1\Agent\Reviews;

use App\Models\Question;
use App\Support\ApiResponse;
use App\Support\Security\UntrustedText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class UnansweredQuestionsController
{
    /**
     * GET /api/v1/agent/questions/unanswered
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:25'],
        ]);

        $limit = min((int) ($validated['limit'] ?? 10), 25);

        $questions = Question::query()
            ->whereNull('answered_at')
            ->with('product')
            ->orderBy('created_at')
            ->limit($limit)
            ->get()
            ->map(function (Question $question) {
                return array_merge([
                    'id' => $question->id,
                    'product_id' => $question->product_id,
                    'product_name' => $question->product?->name ?? '',
                    'status' => (string) ($question->status->value ?? $question->status),
                    'created_at' => $question->created_at?->toIso8601ZuluString(),
                ], UntrustedText::wrap($question->body));
            });

        return ApiResponse::success([
            'questions' => $questions,
            'count' => $questions->count(),
        ]);
    }
}

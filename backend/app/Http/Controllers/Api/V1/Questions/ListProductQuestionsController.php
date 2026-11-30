<?php

namespace App\Http\Controllers\Api\V1\Questions;

use App\Http\Controllers\Controller;
use App\Http\Resources\QuestionResource;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/products/{slug}/questions
 *
 * The approved questions on a product — the Q&A section's list, oldest
 * answer first inside each question.
 */
final class ListProductQuestionsController extends Controller
{
    public function __invoke(Request $request, string $slug): JsonResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->published()
            ->firstOrFail();

        $answered = $request->query('answered');
        $perPage = min(max(1, (int) $request->query('per_page', 10)), 30);

        $query = $product->questions()
            ->approved()
            ->with(['user', 'answers.user'])
            ->orderByDesc('answered_at')
            ->orderByDesc('created_at');

        if ($answered !== null && $answered !== '') {
            $answered = filter_var($answered, FILTER_VALIDATE_BOOLEAN);
            if ($answered) {
                $query->whereNotNull('answered_at');
            } else {
                $query->whereNull('answered_at');
            }
        }

        $questions = $query->paginate($perPage);

        return ApiResponse::success(
            QuestionResource::collection($questions),
            array_merge(
                ApiResponse::paginationMeta($questions),
                ['limits' => [
                    'body_min' => config('shop.questions.body_min'),
                    'body_max' => config('shop.questions.body_max'),
                ]],
            ),
        );
    }
}

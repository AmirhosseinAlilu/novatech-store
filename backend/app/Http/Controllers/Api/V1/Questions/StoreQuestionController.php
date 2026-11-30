<?php

namespace App\Http\Controllers\Api\V1\Questions;

use App\Actions\Questions\SubmitQuestionAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Questions\StoreQuestionRequest;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/products/{slug}/questions — ask a question on a product.
 */
final class StoreQuestionController extends Controller
{
    public function __invoke(StoreQuestionRequest $request, string $slug, SubmitQuestionAction $action): JsonResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->published()
            ->firstOrFail();

        try {
            $question = $action->execute($request->user(), $product, $request->validated());
        } catch (ValidationException $e) {
            return ApiResponse::errors(
                collect($e->errors())
                    ->map(fn ($messages, $field) => \App\Support\ApiResponse::errorItem('VALIDATION_ERROR', $messages[0] ?? '', $field))
                    ->values()
                    ->all(),
                422,
            );
        }

        return ApiResponse::created([
            'id' => $question->id,
            'body' => $question->body,
            'status' => $question->status->value,
        ]);
    }
}

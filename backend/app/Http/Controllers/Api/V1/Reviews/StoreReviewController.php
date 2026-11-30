<?php

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Actions\Reviews\SubmitReviewAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reviews\StoreReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/v1/products/{slug}/reviews
 *
 * The submit — the form's one way in. Multipart because it may carry
 * image files alongside the text.
 */
final class StoreReviewController extends Controller
{
    public function __invoke(StoreReviewRequest $request, string $slug, SubmitReviewAction $action): JsonResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->published()
            ->firstOrFail();

        try {
            $review = $action->execute(
                $request->user(),
                $product,
                $request->validated(),
                $request->file('images', []),
            );
        } catch (ValidationException $e) {
            return ApiResponse::errors(
                collect($e->errors())
                    ->map(fn ($messages, $field) => \App\Support\ApiResponse::errorItem(
                        'VALIDATION_ERROR',
                        $messages[0] ?? '',
                        $field === '_auth' ? null : $field,
                    ))
                    ->values()
                    ->all(),
                422,
            );
        }

        return ApiResponse::created(new ReviewResource($review->load('images')));
    }
}

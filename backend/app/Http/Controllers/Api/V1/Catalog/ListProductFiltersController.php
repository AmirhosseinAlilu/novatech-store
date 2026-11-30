<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Actions\Catalog\ListProductFacets;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\ListProductsRequest;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/products/filters
 *
 * The filter panel's facets — which brands, price bounds, attributes and
 * buckets the current result set is made of, each with a count. The request
 * takes the same parameters the listing takes so the panel always describes
 * what the customer is looking at, not a catalogue they are not.
 *
 * Registered before `products/{slug}` so "filters" is never treated as a
 * product slug.
 */
final class ListProductFiltersController extends Controller
{
    public function __invoke(ListProductsRequest $request, ListProductFacets $facets): JsonResponse
    {
        return ApiResponse::success($facets->execute($request->validated()));
    }
}

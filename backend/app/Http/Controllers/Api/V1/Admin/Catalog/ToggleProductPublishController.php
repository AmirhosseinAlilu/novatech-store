<?php

namespace App\Http\Controllers\Api\V1\Admin\Catalog;

use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/v1/admin/products/{product}/publish  and  /unpublish
 *
 * The lifecycle toggle between `draft` and `active` — the `products.publish`
 * gate. `active → draft` is a withdrawal, `draft → active` is a publication.
 * `published_at` is stamped on publication and cleared on withdrawal so the
 * column always means "first made public", never "currently visible".
 *
 * The change is a transaction plus an audit diff, same shape as every admin
 * write in Phase 12: the row moves atomically and the log says who moved it.
 */
final class ToggleProductPublishController extends Controller
{
    /**
     * @param  'publish'|'unpublish'  $mode
     */
    public function __invoke(Product $product, string $mode = 'publish'): JsonResponse
    {
        $product = DB::transaction(function () use ($product, $mode): Product {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);

            if ($mode === 'publish') {
                $locked->status = ProductStatus::Active;
                $locked->published_at = $locked->published_at ?? now();
            } else {
                $locked->status = ProductStatus::Draft;
            }

            $locked->save();

            AuditLogger::recordDiff(
                $mode === 'publish' ? 'products.published' : 'products.unpublished',
                $locked,
                ['status', 'published_at'],
                auth()->id(),
            );

            return $locked;
        });

        $product->load(['brand', 'categories', 'variants', 'images']);

        return ApiResponse::success(new ProductResource($product));
    }
}

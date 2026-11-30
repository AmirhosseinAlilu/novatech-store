<?php

namespace App\Http\Requests\Admin\Catalog;

use App\Enums\ProductStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The admin product listing's query string.
 *
 * The admin list is a management view, not the storefront: `status` accepts the
 * full lifecycle (a manager needs drafts and archived rows), `q` searches the
 * columns an admin would type (name, slug, SKU), and `low_stock` narrows to the
 * rows that need reordering. Sorting stays on an allow-list so only known
 * columns reach `orderBy()`.
 */
final class ListAdminProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:255'],
            'status' => ['sometimes', 'string', Rule::in(array_column(ProductStatus::cases(), 'value'))],
            'category_id' => ['sometimes', 'integer', Rule::exists('categories', 'id')],
            'brand_id' => ['sometimes', 'integer', Rule::exists('brands', 'id')],
            'low_stock' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'string', Rule::in(['created_at', 'name', 'min_price_cents', 'published_at'])],
            'direction' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}

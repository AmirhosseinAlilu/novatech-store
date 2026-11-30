<?php

namespace App\Http\Requests\Catalog;

use App\Http\Requests\Concerns\NormalisesBooleans;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Upload an image for a product or one of its variants.
 *
 * The type and size limits come from `config/catalog.php` so the deployment can
 * tighten them without a code change, and they are enforced here as well as in
 * UploadProductImage — this one produces the 422 the admin sees, the Action's
 * check is the one that cannot be skipped.
 *
 * `image` is validated as an actual image, not merely as a file with an image
 * extension: Laravel's rule parses the bytes. That, plus the extension
 * allow-list in the Action, is what keeps an executable from being written to
 * disk under a name the web server might run.
 *
 * There is no `path`, `disk`, `mime`, `width`, `height` or `size_bytes` rule.
 * Every one of those is derived server-side from the file that was actually
 * stored; accepting them from the client would let a caller describe a file
 * that does not exist.
 */
final class StoreProductImageRequest extends FormRequest
{
    use NormalisesBooleans;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // An upload is necessarily a multipart request, which is exactly the
        // case where a boolean arrives as the string "false".
        $this->normaliseBooleans('is_primary');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        return [
            'image' => [
                'required',
                'file',
                'image',
                'mimes:'.implode(',', config('catalog.images.allowed_mimes')),
                'max:'.config('catalog.images.max_kilobytes'),
            ],
            // Null (or absent) means the image belongs to the product's own
            // gallery; a value means it is that variant's shot. The value must
            // be a variant of THIS product — otherwise an admin could attach an
            // image to another product's variant through this route.
            'variant_id' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('product_variants', 'id')
                    ->where('product_id', $product->id)
                    ->whereNull('deleted_at'),
            ],
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.mimes' => 'The image must be a file of type: '.implode(', ', config('catalog.images.allowed_mimes')).'.',
            'image.max' => 'The image may not be larger than '.round(config('catalog.images.max_kilobytes') / 1024).' MB.',
            'variant_id.exists' => 'The selected variant does not belong to this product.',
        ];
    }
}

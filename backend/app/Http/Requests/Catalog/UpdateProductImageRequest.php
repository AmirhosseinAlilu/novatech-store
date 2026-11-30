<?php

namespace App\Http\Requests\Catalog;

use App\Http\Requests\Concerns\NormalisesBooleans;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Edit an image's metadata — its alt text, its place in the gallery, and
 * whether it is the primary one.
 *
 * There is no `image` rule here. Replacing the bytes is a delete and an upload;
 * pretending a PUT can swap a file *and* leave the row in place would mean
 * either orphaning the old file or re-deriving every stored dimension. The
 * upload endpoint already does that job properly.
 *
 * There is no `variant_id` rule either, and that is deliberate. An image is
 * never moved between galleries: the product's own gallery and a variant's are
 * separate, and the route has already resolved this image under one of them.
 * Moving it would silently change what a variant's picker shows.
 *
 * `path`, `disk`, `mime`, `width`, `height` and `size_bytes` are absent for the
 * same reason they are absent from the upload: they describe the stored file,
 * and a client does not get to state facts about bytes it has not seen.
 */
final class UpdateProductImageRequest extends FormRequest
{
    use NormalisesBooleans;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normaliseBooleans('is_primary');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }
}

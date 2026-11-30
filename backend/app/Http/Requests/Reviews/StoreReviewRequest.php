<?php

namespace App\Http\Requests\Reviews;

use Illuminate\Foundation\Http\FormRequest;

final class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $config = config('shop.reviews');

        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:'.$config['title_max']],
            'body' => ['required', 'string', 'min:'.$config['body_min'], 'max:'.$config['body_max']],
            'images' => ['nullable', 'array', 'max:'.$config['max_images']],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:'.($config['max_image_kb'] ?? 2048)],
        ];
    }
}

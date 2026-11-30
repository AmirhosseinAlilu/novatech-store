<?php

namespace App\Http\Requests\Reviews;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $config = config('shop.reviews');

        return [
            'rating' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:'.$config['title_max']],
            'body' => ['sometimes', 'string', 'min:'.$config['body_min'], 'max:'.$config['body_max']],
        ];
    }
}

<?php

namespace App\Http\Requests\Blog;

use Illuminate\Foundation\Http\FormRequest;

final class StoreCommentRequest extends FormRequest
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
            'body' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'body.required' => 'Comment text is required.',
            'body.min' => 'The comment must be at least 3 characters.',
            'body.max' => 'The comment may not be greater than 1,000 characters.',
        ];
    }
}

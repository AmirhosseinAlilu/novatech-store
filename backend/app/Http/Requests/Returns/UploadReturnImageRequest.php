<?php

namespace App\Http\Requests\Returns;

use Illuminate\Foundation\Http\FormRequest;

final class UploadReturnImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $returnRequest = $this->route('returnRequest');
        $returnRequestId = is_object($returnRequest) ? $returnRequest->id : 0;

        return [
            'image' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'return_item_id' => [
                'nullable',
                'integer',
                \Illuminate\Validation\Rule::exists('return_items', 'id')->where(
                    fn ($query) => $query->where('return_request_id', $returnRequestId)
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.required' => 'An image file is required.',
            'image.image' => 'The uploaded file must be an image.',
            'image.mimes' => 'Allowed image formats: jpeg, jpg, png, webp.',
            'image.max' => 'The image may not be larger than 5 MB.',
        ];
    }
}

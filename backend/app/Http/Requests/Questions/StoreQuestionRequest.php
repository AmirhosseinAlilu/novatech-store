<?php

namespace App\Http\Requests\Questions;

use Illuminate\Foundation\Http\FormRequest;

final class StoreQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $config = config('shop.questions');

        return [
            'body' => ['required', 'string', 'min:'.$config['body_min'], 'max:'.$config['body_max']],
        ];
    }
}

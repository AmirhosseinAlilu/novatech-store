<?php

namespace App\Http\Requests\Admin\Returns;

use Illuminate\Foundation\Http\FormRequest;

final class MarkReceivedReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('returns.process') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

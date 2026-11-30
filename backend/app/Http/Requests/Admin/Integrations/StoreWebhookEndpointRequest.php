<?php

namespace App\Http\Requests\Admin\Integrations;

use App\Services\Integrations\WebhookEventMapper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreWebhookEndpointRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', 'url', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', Rule::in(array_merge(WebhookEventMapper::SUPPORTED_EVENTS, ['*']))],
            'include_contact' => ['nullable', 'boolean'],
        ];
    }
}

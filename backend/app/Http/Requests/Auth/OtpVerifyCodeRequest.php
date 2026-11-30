<?php

namespace App\Http\Requests\Auth;

use App\Support\TextNormalizer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class OtpVerifyCodeRequest extends FormRequest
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
            'challenge_id' => ['required_without:session_id', 'nullable', 'string', 'uuid'],
            'session_id' => ['required_without:challenge_id', 'nullable', 'string', 'uuid'],
            'code' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $ascii = TextNormalizer::digitsToLatin(trim((string) $value));
                    if (! preg_match('/^\d{6}$/', $ascii)) {
                        $fail('The verification code must be 6 digits.');
                    }
                },
            ],
            'phone' => ['sometimes', 'nullable', 'string'],
        ];
    }
}

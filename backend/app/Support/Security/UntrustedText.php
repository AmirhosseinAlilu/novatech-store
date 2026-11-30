<?php

namespace App\Support\Security;

use App\Services\Integrations\WebhookEventMapper;

final class UntrustedText
{
    /**
     * Wrap customer text in the safe untrusted payload envelope.
     *
     * @return array{untrusted: array{text: string}}
     */
    public static function wrap(?string $text, int $maxChars = 300): array
    {
        return [
            'untrusted' => [
                'text' => WebhookEventMapper::sanitizeUntrustedText((string) $text, $maxChars),
            ],
        ];
    }
}

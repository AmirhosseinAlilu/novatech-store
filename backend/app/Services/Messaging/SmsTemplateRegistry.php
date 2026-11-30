<?php

namespace App\Services\Messaging;

use InvalidArgumentException;

final class SmsTemplateRegistry
{
    /**
     * @var array<string, array{required_params: list<string>, template: string}>
     */
    private const TEMPLATES = [
        'auth_otp' => [
            'required_params' => ['code'],
            'template' => "Your verification code: {code}\nValid for 2 minutes.",
        ],
        'order_paid' => [
            'required_params' => ['number'],
            'template' => "Order #{number} payment confirmed and is now being prepared.\nNovaTech Store",
        ],
        'order_shipped' => [
            'required_params' => ['number', 'tracking'],
            'template' => "Order #{number} has shipped.\nTracking number: {tracking}\nNovaTech Store",
        ],
        'security_phone_changed' => [
            'required_params' => [],
            'template' => "Security alert: The phone number on your NovaTech Store account was changed.\nIf you did not make this change, contact support immediately.",
        ],
        'abandoned_cart' => [
            'required_params' => ['name', 'url'],
            'template' => "Hi {name}, your cart is waiting for checkout:\n{url}\nReply STOP to unsubscribe.",
        ],
        'stock_available' => [
            'required_params' => ['product', 'url'],
            'template' => "{product} is back in stock at NovaTech Store:\n{url}\nReply STOP to unsubscribe.",
        ],
    ];

    /**
     * Get all registered template definitions.
     *
     * @return array<string, array{required_params: list<string>, template: string}>
     */
    public function all(): array
    {
        return self::TEMPLATES;
    }

    /**
     * Render template into finalized text with variable replacement.
     *
     * @param array<string, string> $params
     */
    public function render(string $templateName, array $params = []): string
    {
        if (! array_key_exists($templateName, self::TEMPLATES)) {
            throw new InvalidArgumentException("Unknown SMS template: [{$templateName}].");
        }

        $def = self::TEMPLATES[$templateName];

        foreach ($def['required_params'] as $required) {
            if (! isset($params[$required]) || trim((string) $params[$required]) === '') {
                throw new InvalidArgumentException("Missing required parameter [{$required}] for template [{$templateName}].");
            }
        }

        $text = $def['template'];
        foreach ($params as $key => $value) {
            $text = str_replace('{' . $key . '}', (string) $value, $text);
        }

        return $text;
    }

    /**
     * Estimate SMS segments for GSM-7 ASCII vs UCS-2 Unicode text.
     *
     * ASCII: single segment up to 160 chars; concatenated 153 chars/segment.
     * Unicode: single segment up to 70 chars; concatenated 67 chars/segment.
     */
    public function estimateSegments(string $text): int
    {
        $len = mb_strlen($text, 'UTF-8');

        if (mb_check_encoding($text, 'ASCII')) {
            if ($len <= 160) {
                return 1;
            }

            return (int) ceil($len / 153);
        }

        if ($len <= 70) {
            return 1;
        }

        return (int) ceil($len / 67);
    }

    /**
     * Assert text does not exceed the maximum allowed segment limit (3 segments).
     */
    public function assertUnderMaxSegments(string $text): void
    {
        $segments = $this->estimateSegments($text);
        if ($segments > 3) {
            throw new InvalidArgumentException("SMS body exceeds maximum limit of 3 segments (calculated: {$segments} segments).");
        }
    }
}

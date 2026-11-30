<?php

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Logger;

/**
 * Monolog processor and channel tap that masks sensitive data (passwords, tokens,
 * secrets, payment cards, CVV) from log contexts and extra payloads before writing to disk.
 */
final class LogRedactor
{
    private const SENSITIVE_PATTERNS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'token',
        'access_token',
        'refresh_token',
        'api_key',
        'apikey',
        'secret',
        'card',
        'card_number',
        'cvv',
        'cvv2',
        'pan',
        'authorization',
        'cookie',
        'merchant_id',
        'authority',
        'key_id',
        'secret_hash',
        'webhook_secret',
        'whsec',
        'otp',
        'code_hash',
        'raw_receptor',
        'kavenegar',
    ];

    /**
     * Can be invoked as a Monolog channel tap ($logger->pushProcessor(...))
     * or as a Monolog processor ($record).
     */
    public function __invoke(mixed $recordOrLogger): mixed
    {
        if ($recordOrLogger instanceof Logger || $recordOrLogger instanceof \Illuminate\Log\Logger) {
            $recordOrLogger->pushProcessor(new self());
            return null;
        }

        if ($recordOrLogger instanceof LogRecord) {
            return $this->processRecord($recordOrLogger);
        }

        return $recordOrLogger;
    }

    public function processRecord(LogRecord $record): LogRecord
    {
        $message = $this->redactString($record->message);
        $context = $this->redact($record->context);
        $extra = $this->redact($record->extra);

        return $record->with(message: $message, context: $context, extra: $extra);
    }

    public function redact(mixed $data): mixed
    {
        if (is_string($data)) {
            return $this->redactString($data);
        }

        if (! is_array($data)) {
            return $data;
        }

        foreach ($data as $key => $value) {
            $normalizedKey = strtolower(str_replace(['-', '_'], '', (string) $key));

            foreach (self::SENSITIVE_PATTERNS as $sensitive) {
                $normalizedSensitive = strtolower(str_replace(['-', '_'], '', $sensitive));
                if (str_contains($normalizedKey, $normalizedSensitive)) {
                    $data[$key] = '[REDACTED]';
                    continue 2;
                }
            }

            if (is_string($value)) {
                $data[$key] = $this->redactString($value);
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }

    private function redactString(string $text): string
    {
        $text = (string) preg_replace('/shk_[a-zA-Z0-9_]+/i', '[REDACTED]', $text);
        $text = (string) preg_replace('/whsec_[a-zA-Z0-9_]+/i', '[REDACTED]', $text);

        // Redact Kavenegar API key if configured
        $kavKey = (string) config('messaging.kavenegar.api_key');
        if (! empty($kavKey)) {
            $text = str_replace($kavKey, '[REDACTED]', $text);
        }

        // Mask phone numbers (E.164, North American 10-digit, and local mobile formats)
        $text = (string) preg_replace('/\+([1-9]\d{0,3})\d{3,7}(\d{4})\b/', '+$1***$2', $text);
        $text = (string) preg_replace('/(?:\+?1[-.\s]?)?(?:\((\d{3})\)|\b(\d{3}))[-.\s](\d{3})[-.\s](\d{4})\b/', '$1$2-***-$4', $text);
        $text = (string) preg_replace('/\b0(9\d{2})\d{3}(\d{4})\b/', '0$1***$2', $text);

        // Mask 6-digit OTP codes in "code: 123456", "otp=123456", or "verification code: 123456" patterns
        $text = (string) preg_replace('/((?:code|otp|verification code)[:\s=]+)\b\d{6}\b/iu', '$1[REDACTED_OTP]', $text);

        return $text;
    }
}

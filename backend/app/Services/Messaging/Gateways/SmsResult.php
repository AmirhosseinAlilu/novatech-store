<?php

namespace App\Services\Messaging\Gateways;

final class SmsResult
{
    private bool $successful;
    private ?string $providerMessageId;
    private int $segments;
    private ?int $cost;
    private ?string $error;

    private function __construct(
        bool $successful,
        ?string $providerMessageId = null,
        int $segments = 1,
        ?int $cost = null,
        ?string $error = null
    ) {
        $this->successful = $successful;
        $this->providerMessageId = $providerMessageId;
        $this->segments = $segments;
        $this->cost = $cost;
        $this->error = $error;
    }

    public static function success(string $providerMessageId, int $segments = 1, ?int $cost = null): self
    {
        return new self(
            successful: true,
            providerMessageId: $providerMessageId,
            segments: $segments,
            cost: $cost,
            error: null
        );
    }

    public static function failure(string $error): self
    {
        return new self(
            successful: false,
            providerMessageId: null,
            segments: 1,
            cost: null,
            error: mb_substr($error, 0, 300, 'UTF-8')
        );
    }

    public function isSuccessful(): bool
    {
        return $this->successful;
    }

    public function providerMessageId(): ?string
    {
        return $this->providerMessageId;
    }

    public function segments(): int
    {
        return $this->segments;
    }

    public function cost(): ?int
    {
        return $this->cost;
    }

    public function error(): ?string
    {
        return $this->error;
    }
}

<?php

namespace App\DTOs;

final class SeoResult
{
    public function __construct(
        public readonly int $status = 200,
        public readonly ?string $redirectTo = null,
        public readonly ?SeoData $seo = null,
        public readonly string $snapshot = '',
    ) {}

    public static function ok(SeoData $seo, string $snapshot = ''): self
    {
        return new self(status: 200, redirectTo: null, seo: $seo, snapshot: $snapshot);
    }

    public static function redirect(string $targetUrl): self
    {
        return new self(status: 301, redirectTo: $targetUrl, seo: null, snapshot: '');
    }

    public static function notFound(?SeoData $seo = null, string $snapshot = ''): self
    {
        return new self(status: 404, redirectTo: null, seo: $seo, snapshot: $snapshot);
    }

    public function isOk(): bool
    {
        return $this->status === 200;
    }

    public function isRedirect(): bool
    {
        return $this->status === 301 && ! empty($this->redirectTo);
    }

    public function isNotFound(): bool
    {
        return $this->status === 404;
    }
}

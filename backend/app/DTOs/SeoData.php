<?php

namespace App\DTOs;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * Universal SEO metadata DTO produced by SeoMetaResolver.
 *
 * Provides structured meta, Open Graph, Twitter cards, breadcrumbs,
 * and JSON-LD schemas with absolute URLs and strict en_US locale.
 */
final class SeoData implements Arrayable, JsonSerializable
{
    /**
     * @param list<array{name: string, url: string}> $breadcrumbs
     * @param list<array<string, mixed>> $jsonLd
     */
    public function __construct(
        public readonly string $title,
        public readonly ?string $description = null,
        public readonly string $canonical = '',
        public readonly string $robots = 'index,follow',
        public readonly string $ogType = 'website',
        public readonly ?string $ogImage = null,
        public readonly ?string $ogTitle = null,
        public readonly ?string $ogDescription = null,
        public readonly ?string $ogUrl = null,
        public readonly ?string $siteName = null,
        public readonly string $locale = 'en_US',
        public readonly string $twitterCard = 'summary_large_image',
        public readonly ?string $twitterTitle = null,
        public readonly ?string $twitterDescription = null,
        public readonly ?string $twitterImage = null,
        public readonly array $breadcrumbs = [],
        public readonly array $jsonLd = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'canonical' => $this->canonical,
            'robots' => $this->robots,
            'og' => [
                'type' => $this->ogType,
                'title' => $this->ogTitle ?? $this->title,
                'description' => $this->ogDescription ?? $this->description,
                'image' => $this->ogImage,
                'url' => $this->ogUrl ?? $this->canonical,
                'site_name' => $this->siteName ?? config('app.name', 'NovaTech Store'),
                'locale' => $this->locale,
            ],
            'twitter' => [
                'card' => $this->twitterCard,
                'title' => $this->twitterTitle ?? $this->title,
                'description' => $this->twitterDescription ?? $this->description,
                'image' => $this->twitterImage ?? $this->ogImage,
            ],
            'breadcrumbs' => $this->breadcrumbs,
            'json_ld' => $this->jsonLd,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}

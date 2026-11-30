<?php

namespace App\Http\Resources\Blog;

use App\Models\BlogPost;
use App\Support\Content\BlockValidator;
use App\Support\Text\PublicName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Detailed storefront blog post payload with content blocks and TOC.
 *
 * @mixin BlogPost
 */
final class BlogPostDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $card = (new BlogPostCardResource($this->resource))->toArray($request);

        return [
            ...$card,
            'blocks' => $this->blocks ?? [],
            'table_of_contents' => BlockValidator::extractTableOfContents($this->blocks ?? []),
            'comments_enabled' => (bool) $this->comments_enabled,
            'related' => BlogPostCardResource::collection($this->whenLoaded('related')),
            'prev' => $this->whenLoaded('prev') ? new BlogPostCardResource($this->resource->relationLoaded('prev') ? $this->resource->getRelation('prev') : null) : null,
            'next' => $this->whenLoaded('next') ? new BlogPostCardResource($this->resource->relationLoaded('next') ? $this->resource->getRelation('next') : null) : null,
            'seo' => $this->seoPayload(),
        ];
    }

    /**
     * Build SEO envelope for this blog post.
     *
     * @return array<string, mixed>
     */
    private function seoPayload(): array
    {
        $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
        $canonical = "{$frontendUrl}/blog/{$this->slug}";
        $ogImage = $this->ogImageUrl() ?: $this->featuredImageUrl();

        $title = $this->meta_title ?: $this->title;
        $description = $this->meta_description ?: ($this->excerpt ?: BlockValidator::toPlainText($this->blocks ?? [], 155));

        $authorName = $this->author ? PublicName::for($this->author) : 'Editorial Team';
        $siteName = (string) config('app.name', 'NovaTech Store');

        $wordCount = count(preg_split('/\s+/u', trim(BlockValidator::toPlainText($this->blocks ?? [], 50000)), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        $jsonLd = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'BlogPosting',
                'headline' => $this->title,
                'image' => $ogImage ? [$ogImage] : [],
                'datePublished' => $this->published_at?->toIso8601String(),
                'dateModified' => $this->updated_at?->toIso8601String(),
                'author' => [
                    '@type' => 'Person',
                    'name' => $authorName,
                ],
                'publisher' => [
                    '@type' => 'Organization',
                    'name' => $siteName,
                    'logo' => [
                        '@type' => 'ImageObject',
                        'url' => config('seo.defaults.organization_logo') ?: "{$frontendUrl}/logo.png",
                    ],
                ],
                'mainEntityOfPage' => [
                    '@type' => 'WebPage',
                    '@id' => $canonical,
                ],
                'articleSection' => $this->category?->name,
                'keywords' => $this->tags->pluck('name')->implode(','),
                'wordCount' => $wordCount,
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_values(array_filter([
                    [
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => 'Home',
                        'item' => "{$frontendUrl}/",
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => 'Blog',
                        'item' => "{$frontendUrl}/blog",
                    ],
                    $this->category ? [
                        '@type' => 'ListItem',
                        'position' => 3,
                        'name' => $this->category->name,
                        'item' => "{$frontendUrl}/blog/category/{$this->category->slug}",
                    ] : null,
                    [
                        '@type' => 'ListItem',
                        'position' => $this->category ? 4 : 3,
                        'name' => $this->title,
                        'item' => $canonical,
                    ],
                ])),
            ],
        ];

        return [
            // Backward-compatible Phase 5 keys
            'meta_title' => $title,
            'meta_description' => $description,
            'canonical_url' => $canonical,
            'og_image' => $ogImage,

            // Full Phase 13 SEO DTO keys
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => 'index,follow',
            'og' => [
                'type' => 'article',
                'title' => $title,
                'description' => $description,
                'image' => $ogImage,
                'url' => $canonical,
                'site_name' => $siteName,
                'locale' => 'en_US',
            ],
            'twitter' => [
                'card' => 'summary_large_image',
                'title' => $title,
                'description' => $description,
                'image' => $ogImage,
            ],
            'breadcrumbs' => array_values(array_filter([
                ['name' => 'Home', 'url' => "{$frontendUrl}/"],
                ['name' => 'Blog', 'url' => "{$frontendUrl}/blog"],
                $this->category ? ['name' => $this->category->name, 'url' => "{$frontendUrl}/blog/category/{$this->category->slug}"] : null,
                ['name' => $this->title, 'url' => $canonical],
            ])),
            'json_ld' => $jsonLd,
        ];
    }
}

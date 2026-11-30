<?php

namespace App\Services\Seo;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Support\Seo\CurrencyForSchema;
use App\Support\Text\PublicName;
use App\Support\Text\UserTextSanitizer;

/**
 * Builds Schema.org structured data JSON-LD structures.
 *
 * Rules:
 * - Structured data MUST match visible page content exactly.
 * - Price currency is strictly 'USD' via CurrencyForSchema.
 * - Product aggregateRating is emitted ONLY when approved review count >= 1.
 * - Product reviews capped at 5 approved reviews.
 * - All text is strictly plain-text and escaped.
 */
final class StructuredDataBuilder
{
    /**
     * Build Organization and WebSite schemas for homepage.
     *
     * @return list<array<string, mixed>>
     */
    public static function forHome(): array
    {
        $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
        $siteName = (string) config('app.name', 'NovaTech Store');
        $logo = config('seo.defaults.organization_logo') ?: "{$frontendUrl}/logo.png";

        return [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $siteName,
                'url' => "{$frontendUrl}/",
                'logo' => $logo,
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => $siteName,
                'url' => "{$frontendUrl}/",
            ],
        ];
    }

    /**
     * Build Product schema with Offer/AggregateOffer, reviews, and breadcrumbs.
     *
     * @return list<array<string, mixed>>
     */
    public static function forProduct(Product $product): array
    {
        $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
        $encodedSlug = rawurlencode($product->slug);
        $canonical = "{$frontendUrl}/products/{$encodedSlug}";

        // Images up to 5
        $images = [];
        if ($product->relationLoaded('images')) {
            foreach ($product->images->take(5) as $img) {
                $url = $img->publicUrl();
                if ($url) {
                    $images[] = $url;
                }
            }
        } elseif ($product->relationLoaded('primaryImage') && $product->primaryImage) {
            $url = $product->primaryImage->publicUrl();
            if ($url) {
                $images[] = $url;
            }
        }

        // Description plain text, max 5000 chars
        $rawDesc = (string) ($product->description ?: $product->short_description ?: $product->name);
        $cleanDesc = mb_substr(UserTextSanitizer::clean($rawDesc), 0, 5000);

        // SKU
        $sku = $product->sku;
        if (! $sku && $product->relationLoaded('variants') && $product->variants->isNotEmpty()) {
            $sku = $product->variants->first()->sku;
        }

        // Offers
        $minPrice = $product->min_price_cents ?? 0;
        $maxPrice = $product->max_price_cents ?? 0;
        $inStock = (bool) ($product->in_stock ?? true);
        $availability = $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';

        if ($minPrice > 0 && $maxPrice > $minPrice) {
            $variantCount = $product->relationLoaded('variants') ? $product->variants->count() : 1;
            $offers = [
                '@type' => 'AggregateOffer',
                'lowPrice' => CurrencyForSchema::format($minPrice),
                'highPrice' => CurrencyForSchema::format($maxPrice),
                'priceCurrency' => CurrencyForSchema::currency(),
                'offerCount' => max(1, $variantCount),
                'availability' => $availability,
                'itemCondition' => 'https://schema.org/NewCondition',
                'url' => $canonical,
            ];
        } else {
            $offers = [
                '@type' => 'Offer',
                'price' => CurrencyForSchema::format($minPrice),
                'priceCurrency' => CurrencyForSchema::currency(),
                'availability' => $availability,
                'itemCondition' => 'https://schema.org/NewCondition',
                'url' => $canonical,
            ];
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'image' => $images,
            'description' => $cleanDesc,
            'sku' => $sku ?: 'SKU-' . $product->id,
            'offers' => $offers,
        ];

        if ($product->relationLoaded('brand') && $product->brand) {
            $schema['brand'] = [
                '@type' => 'Brand',
                'name' => $product->brand->name,
            ];
        }

        // AggregateRating: ONLY when approved review count >= 1
        if (($product->rating_count ?? 0) >= 1 && ($product->rating_avg ?? 0) > 0) {
            $schema['aggregateRating'] = [
                '@type' => 'AggregateRating',
                'ratingValue' => round($product->rating_avg / 10, 1),
                'reviewCount' => (int) $product->rating_count,
            ];

            // Reviews up to 5 approved
            if ($product->relationLoaded('reviews') && $product->reviews->isNotEmpty()) {
                $reviewsSchema = [];
                /** @var Review $rev */
                foreach ($product->reviews->where('status', 'approved')->take(5) as $rev) {
                    $reviewsSchema[] = [
                        '@type' => 'Review',
                        'author' => [
                            '@type' => 'Person',
                            'name' => $rev->user ? PublicName::for($rev->user) : 'Customer',
                        ],
                        'reviewRating' => [
                            '@type' => 'Rating',
                            'ratingValue' => (int) $rev->rating,
                        ],
                        'reviewBody' => mb_substr(strip_tags((string) $rev->body), 0, 500),
                        'datePublished' => $rev->created_at?->toIso8601String(),
                    ];
                }
                if (! empty($reviewsSchema)) {
                    $schema['review'] = $reviewsSchema;
                }
            }
        }

        // Breadcrumbs
        $breadcrumbs = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Home',
                    'item' => "{$frontendUrl}/",
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => 'Products',
                    'item' => "{$frontendUrl}/products",
                ],
            ],
        ];

        $pos = 3;
        if ($product->relationLoaded('categories') && $product->categories->isNotEmpty()) {
            $category = $product->categories->first();
            $breadcrumbs['itemListElement'][] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'name' => $category->name,
                'item' => "{$frontendUrl}/category/" . rawurlencode($category->slug),
            ];
        }

        $breadcrumbs['itemListElement'][] = [
            '@type' => 'ListItem',
            'position' => $pos,
            'name' => $product->name,
            'item' => $canonical,
        ];

        return [$schema, $breadcrumbs];
    }

    /**
     * Build BreadcrumbList schema for category hierarchy.
     *
     * @param  list<array{name: string, slug: string}>  $ancestors
     * @return list<array<string, mixed>>
     */
    public static function forCategory(Category $category, array $ancestors = []): array
    {
        $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');

        $elements = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => 'Home',
                'item' => "{$frontendUrl}/",
            ],
        ];

        $pos = 2;
        foreach ($ancestors as $ancestor) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'name' => $ancestor['name'],
                'item' => "{$frontendUrl}/category/" . rawurlencode($ancestor['slug']),
            ];
        }

        $elements[] = [
            '@type' => 'ListItem',
            'position' => $pos,
            'name' => $category->name,
            'item' => "{$frontendUrl}/category/" . rawurlencode($category->slug),
        ];

        return [
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => $elements,
            ],
        ];
    }

    /**
     * Build BlogPosting and BreadcrumbList schema for a blog post.
     *
     * @return list<array<string, mixed>>
     */
    public static function forBlogPost(BlogPost $post): array
    {
        $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
        $encodedSlug = rawurlencode($post->slug);
        $canonical = "{$frontendUrl}/blog/{$encodedSlug}";

        $authorName = $post->relationLoaded('author') && $post->author
            ? PublicName::for($post->author)
            : 'NovaTech Editorial';

        $logo = config('seo.defaults.organization_logo') ?: "{$frontendUrl}/logo.png";
        $siteName = (string) config('app.name', 'NovaTech Store');

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $post->title,
            'description' => $post->excerpt ?: mb_substr(strip_tags($post->title), 0, 160),
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonical,
            ],
            'author' => [
                '@type' => 'Person',
                'name' => $authorName,
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => $siteName,
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => $logo,
                ],
            ],
            'datePublished' => $post->published_at?->toIso8601String(),
            'dateModified' => $post->updated_at?->toIso8601String(),
        ];

        $image = $post->featuredImageUrl();
        if ($image) {
            $schema['image'] = [$image];
        }

        // Breadcrumbs: Home -> Blog -> (Category) -> Post
        $elements = [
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
        ];

        $pos = 3;
        if ($post->relationLoaded('category') && $post->category) {
            $elements[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'name' => $post->category->name,
                'item' => "{$frontendUrl}/blog/category/" . rawurlencode($post->category->slug),
            ];
        }

        $elements[] = [
            '@type' => 'ListItem',
            'position' => $pos,
            'name' => $post->title,
            'item' => $canonical,
        ];

        $breadcrumbs = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $elements,
        ];

        return [$schema, $breadcrumbs];
    }

    /**
     * Build WebPage schema for static pages.
     *
     * @return list<array<string, mixed>>
     */
    public static function forStaticPage(string $title, string $url, ?string $description = null): array
    {
        return [
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'name' => $title,
                'url' => $url,
                'description' => $description,
            ],
        ];
    }
}

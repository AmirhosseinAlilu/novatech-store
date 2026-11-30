<?php

namespace App\Services\Seo;

use App\DTOs\SeoData;
use App\DTOs\SeoResult;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Single source of truth for SEO metadata, canonicals, robots directives,
 * structured data, and semantic HTML root snapshots.
 */
final class SeoMetaResolver
{
    /**
     * Whitelist of accepted query parameters for catalog/listing URLs.
     * Any other parameter or filter forces robots: noindex,follow.
     *
     * @var list<string>
     */
    private const LISTING_ALLOWED_PARAMS = [
        'sort',
        'q',
        'page',
        'category',
        'brand',
        'price_min',
        'price_max',
        'in_stock',
    ];

    /**
     * Private or transactional route prefixes that must always be noindex,nofollow.
     *
     * @var list<string>
     */
    private const PRIVATE_ROUTE_PREFIXES = [
        'cart',
        'checkout',
        'account',
        'orders',
        'wishlist',
        'compare',
        'login',
        'register',
        'forgot-password',
        'search',
        'payment',
        'admin',
    ];

    /**
     * Resolve SEO metadata and snapshot for a given path and query parameters.
     *
     * @param  array<string, mixed>  $query
     */
    public function forPath(string $path, array $query = []): SeoResult
    {
        // 1. Normalize path: strip trailing slash except root
        $rawPath = parse_url($path, PHP_URL_PATH) ?? '/';
        $cleanPath = '/' . ltrim(rawurldecode($rawPath), '/');
        if ($cleanPath !== '/' && str_ends_with($cleanPath, '/')) {
            $cleanPath = rtrim($cleanPath, '/');
        }

        // 2. Check slug redirects
        $redirect = app(RedirectService::class)->lookup($cleanPath);
        if ($redirect) {
            return SeoResult::redirect($redirect['to_path']);
        }

        $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
        $siteName = (string) config('app.name', 'NovaTech Store');
        $indexingEnabled = (bool) config('seo.indexing_enabled', false);

        // 3. Check private transactional routes
        $segments = array_values(array_filter(explode('/', $cleanPath)));
        $firstSegment = $segments[0] ?? '';

        if (in_array($firstSegment, self::PRIVATE_ROUTE_PREFIXES, true)) {
            $canonicalPath = '/' . implode('/', array_map('rawurlencode', $segments));
            $canonical = "{$frontendUrl}{$canonicalPath}";
            $title = "{$siteName}";

            $seo = new SeoData(
                title: $title,
                description: null,
                canonical: $canonical,
                robots: 'noindex,nofollow',
                siteName: $siteName,
            );

            $snapshot = '<main><header><h1>' . e($firstSegment) . '</h1></header></main>';

            return SeoResult::ok($seo, $snapshot);
        }

        // 4. Match public routes
        // 4a. Homepage
        if ($cleanPath === '/' || $cleanPath === '') {
            $title = config('seo.defaults.title_suffix')
                ? "{$siteName} | " . config('seo.defaults.title_suffix')
                : $siteName;
            $desc = (string) (config('seo.defaults.description') ?? "Online store {$siteName}");
            $canonical = "{$frontendUrl}/";
            $robots = $indexingEnabled ? 'index,follow' : 'noindex,nofollow';
            $jsonLd = StructuredDataBuilder::forHome();

            $seo = new SeoData(
                title: $title,
                description: $desc,
                canonical: $canonical,
                robots: $robots,
                ogType: 'website',
                ogImage: config('seo.defaults.og_image'),
                siteName: $siteName,
                jsonLd: $jsonLd,
            );

            $snapshot = '<main><header><h1>' . e($siteName) . '</h1><p>' . e($desc) . '</p></header></main>';

            return SeoResult::ok($seo, $snapshot);
        }

        // 4b. /products (Products listing)
        if ($cleanPath === '/products') {
            return $this->resolveProductsListing($cleanPath, $query, $frontendUrl, $siteName, $indexingEnabled);
        }

        // 4c. /category/{slug} (Category listing)
        if ($firstSegment === 'category' && isset($segments[1])) {
            return $this->resolveCategoryListing($segments[1], $query, $frontendUrl, $siteName, $indexingEnabled);
        }

        // 4d. /products/{slug} (Product detail)
        if ($firstSegment === 'products' && isset($segments[1])) {
            return $this->resolveProductDetail($segments[1], $frontendUrl, $siteName, $indexingEnabled);
        }

        // 4e. /blog (Blog listing)
        if ($cleanPath === '/blog') {
            return $this->resolveBlogListing($query, $frontendUrl, $siteName, $indexingEnabled);
        }

        // 4f. /blog/category/{slug}
        if ($firstSegment === 'blog' && isset($segments[1], $segments[2]) && $segments[1] === 'category') {
            return $this->resolveBlogCategoryListing($segments[2], $query, $frontendUrl, $siteName, $indexingEnabled);
        }

        // 4g. /blog/tag/{slug}
        if ($firstSegment === 'blog' && isset($segments[1], $segments[2]) && $segments[1] === 'tag') {
            return $this->resolveBlogTagListing($segments[2], $query, $frontendUrl, $siteName, $indexingEnabled);
        }

        // 4h. /blog/{slug} (Blog post detail)
        if ($firstSegment === 'blog' && isset($segments[1])) {
            return $this->resolveBlogPostDetail($segments[1], $frontendUrl, $siteName, $indexingEnabled);
        }

        // 4i. Not Found (404)
        return $this->resolveNotFound($cleanPath, $frontendUrl, $siteName);
    }

    /**
     * Resolve /products listing.
     *
     * @param  array<string, mixed>  $query
     */
    private function resolveProductsListing(
        string $cleanPath,
        array $query,
        string $frontendUrl,
        string $siteName,
        bool $indexingEnabled
    ): SeoResult {
        $page = isset($query['page']) && is_numeric($query['page']) ? (int) $query['page'] : 1;
        $hasFilters = $this->hasActiveFilters($query);

        $canonical = "{$frontendUrl}/products";
        if ($page > 1) {
            $canonical .= "?page={$page}";
        }

        $robots = ($indexingEnabled && ! $hasFilters) ? 'index,follow' : 'noindex,follow';
        if (! $indexingEnabled) {
            $robots = 'noindex,nofollow';
        }

        $title = "Products | {$siteName}";
        $desc = "Browse and shop the latest products at {$siteName}";

        $seo = new SeoData(
            title: $title,
            description: $desc,
            canonical: $canonical,
            robots: $robots,
            siteName: $siteName,
            breadcrumbs: [
                ['name' => 'Home', 'url' => "{$frontendUrl}/"],
                ['name' => 'Products', 'url' => "{$frontendUrl}/products"],
            ],
        );

        $snapshot = '<main><header><h1>Products</h1><p>' . e($desc) . '</p></header></main>';

        return SeoResult::ok($seo, $snapshot);
    }

    /**
     * Resolve /category/{slug} listing.
     *
     * @param  array<string, mixed>  $query
     */
    public function resolveCategory(
        Category $category,
        array $query = []
    ): SeoResult {
        $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
        $siteName = (string) config('app.name', 'NovaTech Store');
        $indexingEnabled = (bool) config('seo.indexing_enabled', false);

        $page = isset($query['page']) && is_numeric($query['page']) ? (int) $query['page'] : 1;
        $hasFilters = $this->hasActiveFilters($query);

        $encodedSlug = rawurlencode($category->slug);
        $canonical = "{$frontendUrl}/category/{$encodedSlug}";
        if ($page > 1) {
            $canonical .= "?page={$page}";
        }

        $robots = ($indexingEnabled && ! $hasFilters) ? 'index,follow' : 'noindex,follow';
        if (! $indexingEnabled) {
            $robots = 'noindex,nofollow';
        }

        $title = "{$category->name} | {$siteName}";
        $desc = $category->description ?: "Shop {$category->name} products at {$siteName}";

        // Ancestors breadcrumbs
        $ancestors = [];
        $current = $category->parent;
        while ($current) {
            array_unshift($ancestors, ['name' => $current->name, 'slug' => $current->slug]);
            $current = $current->parent;
        }

        $breadcrumbs = [
            ['name' => 'Home', 'url' => "{$frontendUrl}/"],
        ];
        foreach ($ancestors as $anc) {
            $breadcrumbs[] = [
                'name' => $anc['name'],
                'url' => "{$frontendUrl}/category/" . rawurlencode($anc['slug']),
            ];
        }
        $breadcrumbs[] = [
            'name' => $category->name,
            'url' => "{$frontendUrl}/category/{$encodedSlug}",
        ];

        $jsonLd = StructuredDataBuilder::forCategory($category, $ancestors);

        $seo = new SeoData(
            title: $title,
            description: $desc,
            canonical: $canonical,
            robots: $robots,
            siteName: $siteName,
            breadcrumbs: $breadcrumbs,
            jsonLd: $jsonLd,
        );

        $snapshot = '<main><header><h1>' . e($category->name) . '</h1>' .
            ($desc ? '<p>' . e($desc) . '</p>' : '') .
            '</header></main>';

        return SeoResult::ok($seo, $snapshot);
    }

    /**
     * Resolve /category/{slug} listing by slug.
     *
     * @param  array<string, mixed>  $query
     */
    private function resolveCategoryListing(
        string $slug,
        array $query,
        string $frontendUrl,
        string $siteName,
        bool $indexingEnabled
    ): SeoResult {
        $category = Category::where('slug', $slug)
            ->where('is_active', true)
            ->first();

        if (! $category) {
            return $this->resolveNotFound("/category/{$slug}", $frontendUrl, $siteName);
        }

        return $this->resolveCategory($category, $query);
    }

    /**
     * Resolve product detail directly from Product model instance.
     */
    public function resolveProduct(Product $product): SeoResult
    {
        $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
        $siteName = (string) config('app.name', 'NovaTech Store');
        $indexingEnabled = (bool) config('seo.indexing_enabled', false);

        $encodedSlug = rawurlencode($product->slug);
        $canonical = "{$frontendUrl}/products/{$encodedSlug}";
        $robots = $indexingEnabled ? 'index,follow' : 'noindex,nofollow';

        $title = $product->meta_title ?: "{$product->name} | {$siteName}";
        $desc = $product->meta_description ?: ($product->short_description ?: mb_substr(strip_tags((string) $product->description), 0, 160));
        $ogImage = $product->primaryImage?->publicUrl() ?? config('seo.defaults.og_image');

        $jsonLd = StructuredDataBuilder::forProduct($product);

        $breadcrumbs = [
            ['name' => 'Home', 'url' => "{$frontendUrl}/"],
            ['name' => 'Products', 'url' => "{$frontendUrl}/products"],
        ];
        if ($product->relationLoaded('categories') && $product->categories->isNotEmpty()) {
            $cat = $product->categories->first();
            $breadcrumbs[] = [
                'name' => $cat->name,
                'url' => "{$frontendUrl}/category/" . rawurlencode($cat->slug),
            ];
        }
        $breadcrumbs[] = [
            'name' => $product->name,
            'url' => $canonical,
        ];

        $seo = new SeoData(
            title: $title,
            description: $desc,
            canonical: $canonical,
            robots: $robots,
            ogType: 'product',
            ogImage: $ogImage,
            siteName: $siteName,
            breadcrumbs: $breadcrumbs,
            jsonLd: $jsonLd,
        );

        $priceHtml = $product->min_price_cents
            ? '<span class="price">$' . e(number_format($product->min_price_cents / 100, 2)) . '</span>'
            : '';

        $snapshot = '<main><article>' .
            '<header><h1>' . e($product->name) . '</h1>' . $priceHtml . '</header>' .
            ($desc ? '<p class="description">' . e($desc) . '</p>' : '') .
            '</article></main>';

        return SeoResult::ok($seo, $snapshot);
    }

    /**
     * Resolve /products/{slug} detail by slug.
     */
    private function resolveProductDetail(
        string $slug,
        string $frontendUrl,
        string $siteName,
        bool $indexingEnabled
    ): SeoResult {
        $product = Product::published()
            ->with(['images', 'categories', 'brand', 'variants', 'reviews.user'])
            ->where('slug', $slug)
            ->first();

        if (! $product) {
            return $this->resolveNotFound("/products/{$slug}", $frontendUrl, $siteName);
        }

        return $this->resolveProduct($product);
    }

    /**
     * Resolve /blog listing.
     *
     * @param  array<string, mixed>  $query
     */
    private function resolveBlogListing(
        array $query,
        string $frontendUrl,
        string $siteName,
        bool $indexingEnabled
    ): SeoResult {
        $page = isset($query['page']) && is_numeric($query['page']) ? (int) $query['page'] : 1;
        $canonical = "{$frontendUrl}/blog";
        if ($page > 1) {
            $canonical .= "?page={$page}";
        }

        $robots = $indexingEnabled ? 'index,follow' : 'noindex,nofollow';
        $title = "Blog | {$siteName}";
        $desc = "Articles, guides, and the latest updates from {$siteName}";

        $seo = new SeoData(
            title: $title,
            description: $desc,
            canonical: $canonical,
            robots: $robots,
            siteName: $siteName,
            breadcrumbs: [
                ['name' => 'Home', 'url' => "{$frontendUrl}/"],
                ['name' => 'Blog', 'url' => "{$frontendUrl}/blog"],
            ],
        );

        $snapshot = '<main><header><h1>Blog</h1><p>' . e($desc) . '</p></header></main>';

        return SeoResult::ok($seo, $snapshot);
    }

    /**
     * Resolve /blog/category/{slug} listing.
     *
     * @param  array<string, mixed>  $query
     */
    private function resolveBlogCategoryListing(
        string $slug,
        array $query,
        string $frontendUrl,
        string $siteName,
        bool $indexingEnabled
    ): SeoResult {
        $category = BlogCategory::where('slug', $slug)->first();
        if (! $category) {
            return $this->resolveNotFound("/blog/category/{$slug}", $frontendUrl, $siteName);
        }

        $page = isset($query['page']) && is_numeric($query['page']) ? (int) $query['page'] : 1;
        $encodedSlug = rawurlencode($category->slug);
        $canonical = "{$frontendUrl}/blog/category/{$encodedSlug}";
        if ($page > 1) {
            $canonical .= "?page={$page}";
        }

        $robots = $indexingEnabled ? 'index,follow' : 'noindex,nofollow';
        $title = "{$category->name} | Blog | {$siteName}";
        $desc = $category->description ?: "Articles in {$category->name} on {$siteName} Blog";

        $seo = new SeoData(
            title: $title,
            description: $desc,
            canonical: $canonical,
            robots: $robots,
            siteName: $siteName,
            breadcrumbs: [
                ['name' => 'Home', 'url' => "{$frontendUrl}/"],
                ['name' => 'Blog', 'url' => "{$frontendUrl}/blog"],
                ['name' => $category->name, 'url' => "{$frontendUrl}/blog/category/{$encodedSlug}"],
            ],
        );

        $snapshot = '<main><header><h1>' . e($category->name) . '</h1>' .
            ($desc ? '<p>' . e($desc) . '</p>' : '') .
            '</header></main>';

        return SeoResult::ok($seo, $snapshot);
    }

    /**
     * Resolve /blog/tag/{slug} listing.
     *
     * @param  array<string, mixed>  $query
     */
    private function resolveBlogTagListing(
        string $slug,
        array $query,
        string $frontendUrl,
        string $siteName,
        bool $indexingEnabled
    ): SeoResult {
        $tag = BlogTag::where('slug', $slug)->first();
        if (! $tag) {
            return $this->resolveNotFound("/blog/tag/{$slug}", $frontendUrl, $siteName);
        }

        $page = isset($query['page']) && is_numeric($query['page']) ? (int) $query['page'] : 1;
        $encodedSlug = rawurlencode($tag->slug);
        $canonical = "{$frontendUrl}/blog/tag/{$encodedSlug}";
        if ($page > 1) {
            $canonical .= "?page={$page}";
        }

        $minPosts = (int) config('seo.tag_index_min_posts', 5);
        $publishedCount = $tag->publishedPosts()->count();

        // Tag pages are indexed ONLY if published posts >= tag_index_min_posts
        $robots = ($indexingEnabled && $publishedCount >= $minPosts) ? 'index,follow' : 'noindex,follow';
        if (! $indexingEnabled) {
            $robots = 'noindex,nofollow';
        }

        $title = "Tag: {$tag->name} | Blog | {$siteName}";
        $desc = "Posts and articles tagged with {$tag->name}";

        $seo = new SeoData(
            title: $title,
            description: $desc,
            canonical: $canonical,
            robots: $robots,
            siteName: $siteName,
            breadcrumbs: [
                ['name' => 'Home', 'url' => "{$frontendUrl}/"],
                ['name' => 'Blog', 'url' => "{$frontendUrl}/blog"],
                ['name' => $tag->name, 'url' => "{$frontendUrl}/blog/tag/{$encodedSlug}"],
            ],
        );

        $snapshot = '<main><header><h1>Tag: ' . e($tag->name) . '</h1></header></main>';

        return SeoResult::ok($seo, $snapshot);
    }

    /**
     * Resolve /blog/{slug} post detail.
     */
    private function resolveBlogPostDetail(
        string $slug,
        string $frontendUrl,
        string $siteName,
        bool $indexingEnabled
    ): SeoResult {
        $post = BlogPost::with(['author', 'category', 'tags'])
            ->where('slug', $slug)
            ->first();

        if (! $post || ! $post->isPublished()) {
            return $this->resolveNotFound("/blog/{$slug}", $frontendUrl, $siteName);
        }

        $encodedSlug = rawurlencode($post->slug);
        $canonical = "{$frontendUrl}/blog/{$encodedSlug}";
        $robots = $indexingEnabled ? 'index,follow' : 'noindex,nofollow';

        $title = $post->meta_title ?: "{$post->title} | {$siteName} Blog";
        $desc = $post->meta_description ?: ($post->excerpt ?: mb_substr(strip_tags($post->title), 0, 160));
        $ogImage = $post->ogImageUrl() ?: config('seo.defaults.og_image');

        $jsonLd = StructuredDataBuilder::forBlogPost($post);

        $breadcrumbs = [
            ['name' => 'Home', 'url' => "{$frontendUrl}/"],
            ['name' => 'Blog', 'url' => "{$frontendUrl}/blog"],
        ];
        if ($post->category) {
            $breadcrumbs[] = [
                'name' => $post->category->name,
                'url' => "{$frontendUrl}/blog/category/" . rawurlencode($post->category->slug),
            ];
        }
        $breadcrumbs[] = [
            'name' => $post->title,
            'url' => $canonical,
        ];

        $seo = new SeoData(
            title: $title,
            description: $desc,
            canonical: $canonical,
            robots: $robots,
            ogType: 'article',
            ogImage: $ogImage,
            siteName: $siteName,
            breadcrumbs: $breadcrumbs,
            jsonLd: $jsonLd,
        );

        $authorName = $post->author?->name ?? 'NovaTech Editorial';
        $pubDate = $post->published_at?->format('Y-m-d') ?? '';

        $snapshot = '<main><article>' .
            '<header><h1>' . e($post->title) . '</h1>' .
            '<div class="meta"><span>Author: ' . e($authorName) . '</span>' .
            '<time datetime="' . e($post->published_at?->toIso8601String() ?? '') . '">' . e($pubDate) . '</time></div>' .
            '</header>' .
            ($post->excerpt ? '<p class="lead">' . e($post->excerpt) . '</p>' : '') .
            '</article></main>';

        return SeoResult::ok($seo, $snapshot);
    }

    /**
     * Resolve 404 Not Found response.
     */
    private function resolveNotFound(string $cleanPath, string $frontendUrl, string $siteName): SeoResult
    {
        $canonical = "{$frontendUrl}" . implode('/', array_map('rawurlencode', explode('/', $cleanPath)));
        $title = "Page Not Found | {$siteName}";
        $desc = "Sorry, the page you were looking for could not be found.";

        $seo = new SeoData(
            title: $title,
            description: $desc,
            canonical: $canonical,
            robots: 'noindex,nofollow',
            siteName: $siteName,
        );

        $snapshot = '<main><header><h1>Page Not Found</h1><p>Error 404</p></header></main>';

        return SeoResult::notFound($seo, $snapshot);
    }

    /**
     * Determine if query contains filtering or sorting parameters.
     *
     * @param  array<string, mixed>  $query
     */
    private function hasActiveFilters(array $query): bool
    {
        $filterKeys = ['sort', 'q', 'category', 'brand', 'price_min', 'price_max', 'in_stock'];
        foreach ($filterKeys as $key) {
            if (isset($query[$key]) && $query[$key] !== '' && $query[$key] !== null) {
                return true;
            }
        }

        return false;
    }
}

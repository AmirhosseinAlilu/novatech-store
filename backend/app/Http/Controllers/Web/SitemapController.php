<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BlogTag;
use App\Models\Category;
use App\Models\Product;
use App\Support\CacheVersion;
use Illuminate\Http\Response;

final class SitemapController extends Controller
{
    /**
     * GET /sitemap.xml
     * Root sitemap index linking to specific sub-sitemaps.
     */
    public function index(): Response
    {
        $xml = CacheVersion::remember('content', 'sitemap:index', function () {
            $appUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/');
            $chunkSize = (int) config('seo.sitemap.chunk_size', 10000);
            $productCount = Product::published()->count();
            $chunks = max(1, (int) ceil($productCount / $chunkSize));

            $latestProductMod = Product::published()->max('updated_at') ?? now()->toW3cString();
            $latestCategoryMod = Category::active()->max('updated_at') ?? now()->toW3cString();
            $latestBlogMod = BlogPost::published()->max('updated_at') ?? now()->toW3cString();

            $entries = [];

            // Pages sitemap
            $entries[] = [
                'loc' => "{$appUrl}/sitemaps/pages.xml",
                'lastmod' => now()->toW3cString(),
            ];

            // Categories sitemap
            $entries[] = [
                'loc' => "{$appUrl}/sitemaps/categories.xml",
                'lastmod' => is_string($latestCategoryMod) ? $latestCategoryMod : $latestCategoryMod->toW3cString(),
            ];

            // Products chunked sitemaps
            for ($i = 1; $i <= $chunks; $i++) {
                $entries[] = [
                    'loc' => "{$appUrl}/sitemaps/products-{$i}.xml",
                    'lastmod' => is_string($latestProductMod) ? $latestProductMod : $latestProductMod->toW3cString(),
                ];
            }

            // Blog sitemap
            $entries[] = [
                'loc' => "{$appUrl}/sitemaps/blog.xml",
                'lastmod' => is_string($latestBlogMod) ? $latestBlogMod : $latestBlogMod->toW3cString(),
            ];

            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
            foreach ($entries as $entry) {
                $xml .= "  <sitemap>\n";
                $xml .= '    <loc>' . htmlspecialchars($entry['loc']) . "</loc>\n";
                $xml .= '    <lastmod>' . htmlspecialchars($entry['lastmod']) . "</lastmod>\n";
                $xml .= "  </sitemap>\n";
            }
            $xml .= '</sitemapindex>';

            return $xml;
        }, (int) config('seo.cache_ttl', 3600));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /**
     * GET /sitemaps/products-{chunk}.xml
     */
    public function products(int $chunk): Response
    {
        if ($chunk < 1) {
            abort(404);
        }

        $xml = CacheVersion::remember('content', "sitemap:products:{$chunk}", function () use ($chunk) {
            $chunkSize = (int) config('seo.sitemap.chunk_size', 10000);
            $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');

            $products = Product::published()
                ->orderBy('id')
                ->skip(($chunk - 1) * $chunkSize)
                ->take($chunkSize)
                ->get(['slug', 'updated_at']);

            if ($products->isEmpty() && $chunk > 1) {
                abort(404);
            }

            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

            foreach ($products as $product) {
                $loc = "{$frontendUrl}/products/" . rawurlencode($product->slug);
                $lastmod = $product->updated_at?->toW3cString() ?? now()->toW3cString();

                $xml .= "  <url>\n";
                $xml .= '    <loc>' . htmlspecialchars($loc) . "</loc>\n";
                $xml .= '    <lastmod>' . htmlspecialchars($lastmod) . "</lastmod>\n";
                $xml .= "    <changefreq>daily</changefreq>\n";
                $xml .= "    <priority>0.8</priority>\n";
                $xml .= "  </url>\n";
            }

            $xml .= '</urlset>';

            return $xml;
        }, (int) config('seo.cache_ttl', 3600));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /**
     * GET /sitemaps/categories.xml
     */
    public function categories(): Response
    {
        $xml = CacheVersion::remember('content', 'sitemap:categories', function () {
            $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
            $categories = Category::active()->orderBy('id')->get(['slug', 'updated_at']);

            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

            foreach ($categories as $cat) {
                $loc = "{$frontendUrl}/category/" . rawurlencode($cat->slug);
                $lastmod = $cat->updated_at?->toW3cString() ?? now()->toW3cString();

                $xml .= "  <url>\n";
                $xml .= '    <loc>' . htmlspecialchars($loc) . "</loc>\n";
                $xml .= '    <lastmod>' . htmlspecialchars($lastmod) . "</lastmod>\n";
                $xml .= "    <changefreq>weekly</changefreq>\n";
                $xml .= "    <priority>0.7</priority>\n";
                $xml .= "  </url>\n";
            }

            $xml .= '</urlset>';

            return $xml;
        }, (int) config('seo.cache_ttl', 3600));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /**
     * GET /sitemaps/blog.xml
     */
    public function blog(): Response
    {
        $xml = CacheVersion::remember('content', 'sitemap:blog', function () {
            $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
            $minPosts = (int) config('seo.tag_index_min_posts', 5);

            $posts = BlogPost::published()->orderBy('id')->get(['slug', 'updated_at']);
            $categories = BlogCategory::orderBy('id')->get(['slug', 'updated_at']);
            $tags = BlogTag::has('publishedPosts', '>=', $minPosts)->get(['slug', 'updated_at']);

            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

            // Blog main index
            $xml .= "  <url>\n";
            $xml .= '    <loc>' . htmlspecialchars("{$frontendUrl}/blog") . "</loc>\n";
            $xml .= '    <lastmod>' . htmlspecialchars(now()->toW3cString()) . "</lastmod>\n";
            $xml .= "    <changefreq>daily</changefreq>\n";
            $xml .= "    <priority>0.8</priority>\n";
            $xml .= "  </url>\n";

            // Posts
            foreach ($posts as $post) {
                $loc = "{$frontendUrl}/blog/" . rawurlencode($post->slug);
                $lastmod = $post->updated_at?->toW3cString() ?? now()->toW3cString();

                $xml .= "  <url>\n";
                $xml .= '    <loc>' . htmlspecialchars($loc) . "</loc>\n";
                $xml .= '    <lastmod>' . htmlspecialchars($lastmod) . "</lastmod>\n";
                $xml .= "    <changefreq>monthly</changefreq>\n";
                $xml .= "    <priority>0.7</priority>\n";
                $xml .= "  </url>\n";
            }

            // Categories
            foreach ($categories as $cat) {
                $loc = "{$frontendUrl}/blog/category/" . rawurlencode($cat->slug);
                $lastmod = $cat->updated_at?->toW3cString() ?? now()->toW3cString();

                $xml .= "  <url>\n";
                $xml .= '    <loc>' . htmlspecialchars($loc) . "</loc>\n";
                $xml .= '    <lastmod>' . htmlspecialchars($lastmod) . "</lastmod>\n";
                $xml .= "    <changefreq>weekly</changefreq>\n";
                $xml .= "    <priority>0.6</priority>\n";
                $xml .= "  </url>\n";
            }

            // Tags (only tags with >= minPosts published posts)
            foreach ($tags as $tag) {
                $loc = "{$frontendUrl}/blog/tag/" . rawurlencode($tag->slug);
                $lastmod = $tag->updated_at?->toW3cString() ?? now()->toW3cString();

                $xml .= "  <url>\n";
                $xml .= '    <loc>' . htmlspecialchars($loc) . "</loc>\n";
                $xml .= '    <lastmod>' . htmlspecialchars($lastmod) . "</lastmod>\n";
                $xml .= "    <changefreq>weekly</changefreq>\n";
                $xml .= "    <priority>0.5</priority>\n";
                $xml .= "  </url>\n";
            }

            $xml .= '</urlset>';

            return $xml;
        }, (int) config('seo.cache_ttl', 3600));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    /**
     * GET /sitemaps/pages.xml
     */
    public function pages(): Response
    {
        $xml = CacheVersion::remember('content', 'sitemap:pages', function () {
            $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');

            $urls = [
                ['loc' => "{$frontendUrl}/", 'priority' => '1.0', 'changefreq' => 'daily'],
                ['loc' => "{$frontendUrl}/products", 'priority' => '0.9', 'changefreq' => 'daily'],
                ['loc' => "{$frontendUrl}/blog", 'priority' => '0.8', 'changefreq' => 'daily'],
            ];

            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

            foreach ($urls as $u) {
                $xml .= "  <url>\n";
                $xml .= '    <loc>' . htmlspecialchars($u['loc']) . "</loc>\n";
                $xml .= '    <lastmod>' . htmlspecialchars(now()->toW3cString()) . "</lastmod>\n";
                $xml .= '    <changefreq>' . $u['changefreq'] . "</changefreq>\n";
                $xml .= '    <priority>' . $u['priority'] . "</priority>\n";
                $xml .= "  </url>\n";
            }

            $xml .= '</urlset>';

            return $xml;
        }, (int) config('seo.cache_ttl', 3600));

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }
}

<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Support\CacheVersion;
use Illuminate\Http\Response;

final class FeedController extends Controller
{
    /**
     * GET /blog/feed.xml
     * RSS 2.0 feed with latest 20 published blog posts.
     */
    public function __invoke(): Response
    {
        $xml = CacheVersion::remember('content', 'blog:feed', function () {
            $frontendUrl = rtrim((string) config('shop.frontend_url', 'http://localhost:5173'), '/');
            $appUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/');
            $siteName = (string) config('app.name', 'NovaTech Store');
            $feedDesc = "Latest articles and updates from the {$siteName} blog";

            $posts = BlogPost::published()
                ->with(['author', 'category'])
                ->latest('published_at')
                ->take(20)
                ->get();

            $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            $xml .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
            $xml .= "  <channel>\n";
            $xml .= '    <title>' . htmlspecialchars("{$siteName} - Blog") . "</title>\n";
            $xml .= '    <link>' . htmlspecialchars("{$frontendUrl}/blog") . "</link>\n";
            $xml .= '    <description>' . htmlspecialchars($feedDesc) . "</description>\n";
            $xml .= "    <language>en</language>\n";
            $xml .= '    <lastBuildDate>' . htmlspecialchars(now()->toRssString()) . "</lastBuildDate>\n";
            $xml .= '    <atom:link href="' . htmlspecialchars("{$appUrl}/blog/feed.xml") . '" rel="self" type="application/rss+xml" />' . "\n";

            foreach ($posts as $post) {
                $postUrl = "{$frontendUrl}/blog/" . rawurlencode($post->slug);
                $authorName = $post->author?->name ?? "{$siteName} Editorial";
                $pubDate = $post->published_at?->toRssString() ?? now()->toRssString();

                $xml .= "    <item>\n";
                $xml .= '      <title>' . htmlspecialchars($post->title) . "</title>\n";
                $xml .= '      <link>' . htmlspecialchars($postUrl) . "</link>\n";
                $xml .= '      <guid isPermaLink="true">' . htmlspecialchars($postUrl) . "</guid>\n";
                $xml .= '      <pubDate>' . htmlspecialchars($pubDate) . "</pubDate>\n";
                $xml .= '      <description>' . htmlspecialchars((string) ($post->excerpt ?? $post->title)) . "</description>\n";
                $xml .= '      <author>' . htmlspecialchars($authorName) . "</author>\n";
                if ($post->category) {
                    $xml .= '      <category>' . htmlspecialchars($post->category->name) . "</category>\n";
                }
                $xml .= "    </item>\n";
            }

            $xml .= "  </channel>\n";
            $xml .= '</rss>';

            return $xml;
        }, 900); // 15 minutes cache

        return response($xml, 200, [
            'Content-Type' => 'application/rss+xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }
}

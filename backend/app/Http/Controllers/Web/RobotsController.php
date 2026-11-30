<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

final class RobotsController extends Controller
{
    /**
     * GET /robots.txt
     */
    public function __invoke(): Response
    {
        $appUrl = rtrim((string) config('app.url', 'http://localhost:8000'), '/');
        $indexingEnabled = (bool) config('seo.indexing_enabled', false);

        if (! $indexingEnabled) {
            $content = "User-agent: *\nDisallow: /\n";
        } else {
            $content = "User-agent: *\n" .
                "Disallow: /admin/\n" .
                "Disallow: /account/\n" .
                "Disallow: /cart\n" .
                "Disallow: /checkout\n" .
                "Disallow: /orders/\n" .
                "Disallow: /search\n" .
                "Disallow: /api/\n\n" .
                "Sitemap: {$appUrl}/sitemap.xml\n";
        }

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}

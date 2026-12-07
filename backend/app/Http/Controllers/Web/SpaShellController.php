<?php

namespace App\Http\Controllers\Web;

use App\DTOs\SeoData;
use App\Http\Controllers\Controller;
use App\Services\Seo\SeoMetaResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class SpaShellController extends Controller
{
    public function __construct(
        private readonly SeoMetaResolver $resolver
    ) {}

    /**
     * Handle storefront navigation by serving the built index.html shell
     * with server-injected head meta tags and semantic #root snapshot.
     */
    public function __invoke(Request $request): Response|RedirectResponse
    {
        if ($request->is('api/*') || $request->expectsJson() || ! config('seo.shell.enabled', false)) {
            abort(404);
        }

        $path = '/' . ltrim($request->path(), '/');
        $query = $request->query();

        $result = $this->resolver->forPath($path, $query);

        if ($result->isRedirect()) {
            return redirect($result->redirectTo, 301);
        }

        $template = $this->loadTemplate();
        $seo = $result->seo;
        $html = $this->injectHeadAndSnapshot($template, $seo, $result->snapshot);

        return response($html, $result->status, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'public, max-age=60',
            'Vary' => 'Accept-Encoding',
        ]);
    }

    /**
     * Load the index.html template from dist_path, or provide a semantic fallback.
     */
    private function loadTemplate(): string
    {
        $distPath = (string) config('seo.shell.dist_path', base_path('../frontend/dist/index.html'));

        if (is_file($distPath) && is_readable($distPath)) {
            $content = file_get_contents($distPath);
            if ($content !== false && ! empty($content)) {
                return $content;
            }
        }

        // Semantic fallback if frontend build is not present
        return '<!doctype html><html lang="en" dir="ltr"><head><meta charset="UTF-8" />' .
            '<meta name="viewport" content="width=device-width, initial-scale=1.0" />' .
            '<title>NovaTech Store</title><!--ssr-head--></head><body>' .
            '<div id="root"><!--ssr-root--></div></body></html>';
    }

    /**
     * Inject title, meta, canonical, social tags, and root snapshot into HTML shell.
     */
    private function injectHeadAndSnapshot(string $template, ?SeoData $seo, string $snapshot): string
    {
        if (! $seo) {
            return $template;
        }

        // 1. Replace or inject <title>
        $titleTag = '<title>' . e($seo->title) . '</title>';
        if (preg_match('/<title>.*?<\/title>/i', $template)) {
            $template = preg_replace('/<title>.*?<\/title>/i', $titleTag, $template, 1);
        }

        // 2. Build SSR head tags (each carrying data-seo-ssr="1" for client cleanup)
        $tags = [];

        if ($seo->description !== null && $seo->description !== '') {
            $tags[] = '<meta name="description" content="' . e($seo->description) . '" data-seo-ssr="1" />';
        }

        if ($seo->canonical !== '') {
            $tags[] = '<link rel="canonical" href="' . e($seo->canonical) . '" data-seo-ssr="1" />';
        }

        if ($seo->robots !== '') {
            $tags[] = '<meta name="robots" content="' . e($seo->robots) . '" data-seo-ssr="1" />';
        }

        // OpenGraph tags
        $og = $seo->toArray()['og'] ?? [];
        if (! empty($og)) {
            $tags[] = '<meta property="og:type" content="' . e($og['type'] ?? 'website') . '" data-seo-ssr="1" />';
            $tags[] = '<meta property="og:title" content="' . e($og['title'] ?? $seo->title) . '" data-seo-ssr="1" />';
            $tags[] = '<meta property="og:url" content="' . e($og['url'] ?? $seo->canonical) . '" data-seo-ssr="1" />';
            $tags[] = '<meta property="og:site_name" content="' . e($og['site_name'] ?? config('app.name', 'NovaTech Store')) . '" data-seo-ssr="1" />';
            $tags[] = '<meta property="og:locale" content="' . e($og['locale'] ?? 'en_US') . '" data-seo-ssr="1" />';

            if (! empty($og['description'])) {
                $tags[] = '<meta property="og:description" content="' . e($og['description']) . '" data-seo-ssr="1" />';
            }
            if (! empty($og['image'])) {
                $tags[] = '<meta property="og:image" content="' . e($og['image']) . '" data-seo-ssr="1" />';
            }
        }

        // Twitter cards
        $twitter = $seo->toArray()['twitter'] ?? [];
        if (! empty($twitter)) {
            $tags[] = '<meta name="twitter:card" content="' . e($twitter['card'] ?? 'summary_large_image') . '" data-seo-ssr="1" />';
            $tags[] = '<meta name="twitter:title" content="' . e($twitter['title'] ?? $seo->title) . '" data-seo-ssr="1" />';

            if (! empty($twitter['description'])) {
                $tags[] = '<meta name="twitter:description" content="' . e($twitter['description']) . '" data-seo-ssr="1" />';
            }
            if (! empty($twitter['image'])) {
                $tags[] = '<meta name="twitter:image" content="' . e($twitter['image']) . '" data-seo-ssr="1" />';
            }
        }

        // JSON-LD structured data schemas
        if (! empty($seo->jsonLd)) {
            $jsonLd = json_encode(
                $seo->jsonLd,
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            );
            $tags[] = '<script type="application/ld+json" data-seo-ssr="1">' . $jsonLd . '</script>';
        }

        $headInjection = implode("\n    ", $tags);

        // Inject into <!--ssr-head--> marker if present, otherwise before </head>
        if (str_contains($template, '<!--ssr-head-->')) {
            $template = str_replace('<!--ssr-head-->', $headInjection, $template);
        } else {
            $template = str_replace('</head>', "    {$headInjection}\n</head>", $template);
        }

        // 3. Inject root snapshot into <!--ssr-root-->
        if (str_contains($template, '<!--ssr-root--><template id="ssr-root-marker"></template>')) {
            $template = str_replace('<!--ssr-root--><template id="ssr-root-marker"></template>', $snapshot, $template);
        } elseif (str_contains($template, '<!--ssr-root-->')) {
            $template = str_replace('<!--ssr-root-->', $snapshot, $template);
        } elseif (str_contains($template, '<div id="root"></div>')) {
            $template = str_replace('<div id="root"></div>', '<div id="root">' . $snapshot . '</div>', $template);
        }

        return $template;
    }
}

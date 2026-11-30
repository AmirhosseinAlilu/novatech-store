<?php

namespace App\Console\Commands;

use App\Http\Controllers\Web\SpaShellController;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SeoAuditCommand extends Command
{
    protected $signature = 'seo:audit 
                            {--limit=200 : Maximum number of URLs to audit}
                            {--type=all : URL type to audit (all, products, categories, blog, pages)}';

    protected $description = 'Perform an automated internal SEO and structured data audit on public catalog and blog URLs';

    public function handle(SpaShellController $shellController): int
    {
        $originalShellEnabled = config('seo.shell.enabled');
        config()->set('seo.shell.enabled', true);

        try {
            return $this->runAudit($shellController);
        } finally {
            config()->set('seo.shell.enabled', $originalShellEnabled);
        }
    }

    private function runAudit(SpaShellController $shellController): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $type = strtolower((string) $this->option('type'));

        $this->info("Starting internal SEO audit (type: {$type}, limit: {$limit})...");

        $urls = $this->collectUrls($type, $limit);

        if (empty($urls)) {
            $this->warn('No URLs found matching the criteria.');
            return self::SUCCESS;
        }

        $results = [];
        $failuresCount = 0;
        $warningsCount = 0;
        $startTime = microtime(true);

        foreach ($urls as $url) {
            $request = Request::create($url, 'GET');
            $request->headers->set('Accept', 'text/html');

            $errors = [];
            $warnings = [];

            try {
                $response = $shellController($request);
                $status = $response->getStatusCode();
                $content = $response->getContent() ?: '';

                if ($status === Response::HTTP_MOVED_PERMANENTLY || $status === Response::HTTP_FOUND) {
                    $results[] = [
                        'url' => $url,
                        'status' => $status,
                        'title' => 'Redirected -> ' . $response->headers->get('Location'),
                        'issues' => 'Redirect',
                    ];
                    continue;
                }

                if ($status !== Response::HTTP_OK) {
                    $errors[] = "Unexpected HTTP status: {$status}";
                } else {
                    $this->auditHtmlContent($content, $url, $errors, $warnings);
                }
            } catch (\Throwable $e) {
                $status = 500;
                $errors[] = 'Exception ' . class_basename($e) . ': ' . ($e->getMessage() ?: '(empty message)') . ' at ' . basename($e->getFile()) . ':' . $e->getLine();
            }

            if (!empty($errors)) {
                $failuresCount++;
            }
            if (!empty($warnings)) {
                $warningsCount++;
            }

            $issues = array_merge(
                array_map(fn($e) => "[ERR] {$e}", $errors),
                array_map(fn($w) => "[WARN] {$w}", $warnings)
            );

            // Extract title for display
            preg_match('/<title>(.*?)<\/title>/is', $content ?? '', $tMatch);
            $displayTitle = !empty($tMatch[1]) ? mb_strimwidth(trim($tMatch[1]), 0, 40, '...') : '—';

            $results[] = [
                'url' => $url,
                'status' => $status,
                'title' => $displayTitle,
                'issues' => !empty($issues) ? implode('; ', $issues) : 'PASS',
            ];
        }

        $duration = round(microtime(true) - $startTime, 2);

        $this->newLine();
        $this->table(['URL', 'Status', 'Title', 'Issues / Checks'], $results);

        $this->newLine();
        $this->info("=================== SEO Audit Summary ===================");
        $this->line("Total URLs audited: " . count($urls));
        $this->line("Passed clean:       " . (count($urls) - $failuresCount - $warningsCount));
        $this->line("With warnings:      " . $warningsCount);
        $this->line("With failures:      " . $failuresCount);
        $this->line("Audit duration:     {$duration}s");
        $this->info("=========================================================");

        if ($failuresCount > 0) {
            $this->error("SEO Audit completed with {$failuresCount} failure(s).");
            return self::FAILURE;
        }

        $this->info('SEO Audit completed successfully with 0 failures!');
        return self::SUCCESS;
    }

    /**
     * @return string[]
     */
    private function collectUrls(string $type, int $limit): array
    {
        $urls = [];

        if (in_array($type, ['all', 'pages'], true)) {
            $urls[] = '/';
            $urls[] = '/products';
            $urls[] = '/blog';
        }

        if (in_array($type, ['all', 'products'], true)) {
            $productSlugs = Product::published()
                ->latest()
                ->take($limit)
                ->pluck('slug');

            foreach ($productSlugs as $slug) {
                $urls[] = "/products/{$slug}";
            }
        }

        if (in_array($type, ['all', 'categories'], true)) {
            $categorySlugs = Category::take($limit)->pluck('slug');
            foreach ($categorySlugs as $slug) {
                $urls[] = "/category/{$slug}";
            }
        }

        if (in_array($type, ['all', 'blog'], true)) {
            $postSlugs = BlogPost::published()
                ->latest()
                ->take($limit)
                ->pluck('slug');

            foreach ($postSlugs as $slug) {
                $urls[] = "/blog/{$slug}";
            }
        }

        return array_slice(array_unique($urls), 0, $limit);
    }

    private function auditHtmlContent(string $html, string $url, array &$errors, array &$warnings): void
    {
        // 1. Title validation
        if (preg_match('/<title>(.*?)<\/title>/is', $html, $m)) {
            $title = trim($m[1]);
            $len = mb_strlen($title);
            if ($len === 0) {
                $errors[] = 'Empty <title> tag';
            } elseif ($len > 70) {
                $warnings[] = "Title length ({$len}) exceeds 70 chars";
            }
        } else {
            $errors[] = 'Missing <title> tag';
        }

        // 2. Meta description
        if (preg_match('/<meta\s+name=["\']description["\']\s+content=["\'](.*?)["\']/is', $html, $m) ||
            preg_match('/<meta\s+content=["\'](.*?)["\']\s+name=["\']description["\']/is', $html, $m)) {
            $desc = trim($m[1]);
            $len = mb_strlen($desc);
            if ($len < 50) {
                $warnings[] = "Meta description is short ({$len} < 50 chars)";
            } elseif ($len > 170) {
                $warnings[] = "Meta description is long ({$len} > 170 chars)";
            }
        } else {
            $warnings[] = 'Missing meta description';
        }

        // 3. Canonical link
        $canonicalCount = preg_match_all('/<link\s+rel=["\']canonical["\']\s+href=["\'](.*?)["\']/is', $html, $cMatches);
        if ($canonicalCount === 0) {
            $errors[] = 'Missing canonical URL';
        } elseif ($canonicalCount > 1) {
            $errors[] = "Multiple canonical links found ({$canonicalCount})";
        }

        // 4. JSON-LD structured data
        if (preg_match_all('/<script\s+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $ldMatches)) {
            foreach ($ldMatches[1] as $json) {
                $decoded = json_decode(trim($json), true);
                if (!is_array($decoded)) {
                    $errors[] = 'Invalid JSON in ld+json script tag';
                    continue;
                }
                $schemas = array_is_list($decoded) ? $decoded : [$decoded];
                foreach ($schemas as $schema) {
                    if (!is_array($schema) || !isset($schema['@context']) || !isset($schema['@type'])) {
                        $errors[] = 'JSON-LD item missing @context or @type';
                        break;
                    }
                }
            }
        } else {
            $warnings[] = 'Missing JSON-LD structured data';
        }

        // 5. Exactly one <h1> in semantic root snapshot
        $h1Count = preg_match_all('/<h1[^>]*>(.*?)<\/h1>/is', $html, $h1Matches);
        if ($h1Count === 0) {
            $warnings[] = 'Missing <h1> tag in root snapshot';
        } elseif ($h1Count > 1) {
            $warnings[] = "Multiple <h1> tags found in page ({$h1Count})";
        }

        // 6. Security escaping check (must not contain unescaped raw script injection in title/meta)
        if (str_contains($html, '<script>alert(')) {
            $errors[] = 'Raw unescaped script tag detected in output';
        }
    }
}

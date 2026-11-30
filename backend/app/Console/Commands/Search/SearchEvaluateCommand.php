<?php

namespace App\Console\Commands\Search;

use App\Models\Product;
use App\Services\Catalog\DatabaseProductSearchEngine;
use App\Services\Catalog\MeilisearchProductSearchEngine;
use App\Support\TextNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

final class SearchEvaluateCommand extends Command
{
    protected $signature = 'search:evaluate
                            {--engine=both : Search engine to evaluate (both, meilisearch, database)}
                            {--k=10 : Top K rank depth to evaluate}
                            {--json : Output evaluation metrics in structured JSON}';

    protected $description = 'Evaluate search relevance and latency using golden search queries';

    public function handle(
        MeilisearchProductSearchEngine $meiliEngine,
        DatabaseProductSearchEngine $dbEngine
    ): int {
        $engineChoice = strtolower((string) $this->option('engine'));
        $k = max(1, (int) $this->option('k'));
        $asJson = (bool) $this->option('json');

        $goldenPath = database_path('seeders/data/search-golden.json');
        if (! File::exists($goldenPath)) {
            $this->error("Golden queries file not found at: {$goldenPath}");
            return self::FAILURE;
        }

        $goldenQueries = json_decode(File::get($goldenPath), true);
        if (! is_array($goldenQueries) || empty($goldenQueries)) {
            $this->error("No valid golden queries found in {$goldenPath}");
            return self::FAILURE;
        }

        $enginesToTest = match ($engineChoice) {
            'meilisearch' => ['meilisearch' => $meiliEngine],
            'database' => ['database' => $dbEngine],
            default => [
                'meilisearch' => $meiliEngine,
                'database' => $dbEngine,
            ],
        };

        $evaluationResults = [];

        foreach ($enginesToTest as $name => $engine) {
            $evaluationResults[$name] = $this->evaluateEngine($engine, $goldenQueries, $k);
        }

        if ($asJson) {
            $this->line(json_encode([
                'k' => $k,
                'total_queries' => count($goldenQueries),
                'engines' => $evaluationResults,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        $this->info("=== Search Relevance & Latency Evaluation (K={$k}) ===");
        $rows = [];

        foreach ($evaluationResults as $name => $res) {
            $rows[] = [
                ucfirst($name),
                $res['queries_count'],
                round($res['mrr'] * 100, 2) . '%',
                round($res['recall'] * 100, 2) . '%',
                round($res['top1_accuracy'] * 100, 2) . '%',
                round($res['zero_results_rate'] * 100, 2) . '%',
                $res['latency_p50_ms'] . ' ms',
                $res['latency_p95_ms'] . ' ms',
            ];
        }

        $this->table(
            ['Engine', 'Queries', 'MRR@K', 'Recall@K', 'Top-1 Acc', 'Zero-Hits', 'p50 Latency', 'p95 Latency'],
            $rows
        );

        return self::SUCCESS;
    }

    /**
     * @param  array<int, array<string, mixed>>  $goldenQueries
     * @return array<string, mixed>
     */
    private function evaluateEngine($engine, array $goldenQueries, int $k): array
    {
        $reciprocalRanks = [];
        $recalls = [];
        $top1Hits = [];
        $zeroResults = [];
        $latencies = [];

        foreach ($goldenQueries as $q) {
            $term = (string) ($q['query'] ?? '');
            $expectedMatch = isset($q['expected_match']) ? TextNormalizer::normalise((string) $q['expected_match']) : null;
            $expectedZero = (bool) ($q['expected_zero'] ?? false);

            $start = hrtime(true);
            try {
                $ids = $engine->search($term, $k);
            } catch (\Throwable) {
                $ids = [];
            }
            $durationMs = round((hrtime(true) - $start) / 1e6, 2);
            $latencies[] = $durationMs;

            if (empty($ids)) {
                $zeroResults[] = 1;
                if ($expectedZero) {
                    $reciprocalRanks[] = 1.0;
                    $recalls[] = 1.0;
                    $top1Hits[] = 1.0;
                } else {
                    $reciprocalRanks[] = 0.0;
                    $recalls[] = 0.0;
                    $top1Hits[] = 0.0;
                }
                continue;
            }

            $zeroResults[] = 0;

            if ($expectedZero) {
                $reciprocalRanks[] = 0.0;
                $recalls[] = 0.0;
                $top1Hits[] = 0.0;
                continue;
            }

            // Hydrate product text for matching
            $products = Product::query()
                ->whereIn('id', array_slice($ids, 0, $k))
                ->with(['brand:id,name', 'categories:id,name', 'variants:id,product_id,sku'])
                ->get()
                ->keyBy('id');

            $matchedRank = null;
            $rank = 1;

            foreach ($ids as $id) {
                $product = $products->get($id);
                if (! $product) {
                    $rank++;
                    continue;
                }

                $corpus = TextNormalizer::normalise(
                    $product->name . ' ' .
                    ($product->brand?->name ?? '') . ' ' .
                    $product->categories->pluck('name')->implode(' ') . ' ' .
                    $product->variants->pluck('sku')->implode(' ')
                );

                if ($expectedMatch !== null && str_contains($corpus, $expectedMatch)) {
                    $matchedRank = $rank;
                    break;
                }

                $rank++;
            }

            if ($matchedRank !== null) {
                $reciprocalRanks[] = 1.0 / $matchedRank;
                $recalls[] = 1.0;
                $top1Hits[] = ($matchedRank === 1) ? 1.0 : 0.0;
            } else {
                $reciprocalRanks[] = 0.0;
                $recalls[] = 0.0;
                $top1Hits[] = 0.0;
            }
        }

        sort($latencies);
        $totalQueries = count($latencies);
        $p50Index = (int) floor($totalQueries * 0.50);
        $p95Index = min($totalQueries - 1, (int) floor($totalQueries * 0.95));

        return [
            'queries_count' => $totalQueries,
            'mrr' => $totalQueries > 0 ? array_sum($reciprocalRanks) / $totalQueries : 0,
            'recall' => $totalQueries > 0 ? array_sum($recalls) / $totalQueries : 0,
            'top1_accuracy' => $totalQueries > 0 ? array_sum($top1Hits) / $totalQueries : 0,
            'zero_results_rate' => $totalQueries > 0 ? array_sum($zeroResults) / $totalQueries : 0,
            'latency_p50_ms' => $latencies[$p50Index] ?? 0,
            'latency_p95_ms' => $latencies[$p95Index] ?? 0,
        ];
    }
}

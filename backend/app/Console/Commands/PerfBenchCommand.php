<?php

namespace App\Console\Commands;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\City;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

final class PerfBenchCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'perf:bench
                            {--duration=5 : Target duration in seconds}
                            {--users=5 : Virtual users concurrency}
                            {--requests=30 : Request count scale per endpoint group}
                            {--base-url= : Base URL to benchmark against (dispatches internally if omitted)}
                            {--no-fail : Do not return non-zero exit code on target budget misses}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Execute performance load test scenario measuring RPS, p50, p95, and p99 against latency budgets';

    /**
     * Latency budgets from specification (warm cache):
     * - Public cached GETs: p95 <= 300ms
     * - Filtered listing / search: p95 <= 600ms
     * - Checkout summary: p95 <= 800ms
     * - Error rate: 0%
     */
    private const BUDGETS = [
        'Cached Public GETs' => ['p95' => 300, 'error_rate' => 0.0],
        'Filtered Listing & Search' => ['p95' => 600, 'error_rate' => 0.0],
        'Auth Cart' => ['p95' => 500, 'error_rate' => 0.0],
        'Checkout Summary' => ['p95' => 800, 'error_rate' => 0.0],
        'Blog' => ['p95' => 400, 'error_rate' => 0.0],
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('The perf:bench command cannot be executed in production environments.');
            return Command::FAILURE;
        }

        $baseUrl = rtrim((string) $this->option('base-url'), '/');
        $scale = max(5, (int) $this->option('requests'));
        $concurrency = max(1, (int) $this->option('users'));

        $this->info("===============================================================================");
        $this->info("Starting Phase 14 Performance Benchmark Suite");
        $this->info("Scale: {$scale} reqs | Concurrency: {$concurrency} | Base: " . ($baseUrl ?: 'Internal Kernel Dispatch'));
        $this->info("===============================================================================\n");

        // Prepare pool of virtual bench users
        $benchTokens = [];
        $benchAddressIds = [];

        try {
            $province = Province::first() ?? Province::create(['name' => 'California', 'slug' => 'california']);
            $city = City::first() ?? City::create(['province_id' => $province->id, 'name' => 'San Francisco', 'slug' => 'san-francisco']);
            $variant = ProductVariant::query()->where('stock', '>', 0)->first();

            for ($u = 1; $u <= $concurrency; $u++) {
                $email = "perf-bench-{$u}@shop.test";
                $user = User::query()->where('email', $email)->first();
                if ($user === null) {
                    $user = new User();
                    $user->name = "Bench Runner {$u}";
                    $user->email = $email;
                    $user->password = bcrypt('BenchPassword123!');
                    $user->role = 'customer';
                    $user->save();
                }

                $benchTokens[$u] = $user->createToken('perf-bench')->plainTextToken;

                $address = Address::where('user_id', $user->id)->first();
                if ($address === null) {
                    $address = new Address();
                    $address->user_id = $user->id;
                    $address->recipient_name = "Bench User {$u}";
                    $address->recipient_phone = '+15552345678';
                    $address->province_id = $province->id;
                    $address->city_id = $city->id;
                    $address->address_line = "{$u}00 Market St";
                    $address->postal_code = '94105';
                    $address->is_default = true;
                    $address->save();
                }
                $benchAddressIds[$u] = $address->id;

                $cart = Cart::firstOrCreate(['user_id' => $user->id]);
                if ($variant !== null && $cart->items()->count() === 0) {
                    $cartItem = new CartItem();
                    $cartItem->cart_id = $cart->id;
                    $cartItem->variant_id = $variant->id;
                    $cartItem->quantity = 1;
                    $cartItem->price_at_add = $variant->price_cents;
                    $cartItem->save();
                }
            }
        } catch (\Throwable $e) {
            $this->warn("Bench fixture warning: {$e->getMessage()}");
        }

        // Define groups with weighted proportions:
        // 50% Cached Public GETs, 20% Filtered listing/search, 15% Auth cart, 10% Checkout summary, 5% Blog
        $groups = [
            'Cached Public GETs' => [
                'weight' => 0.50,
                'requests' => [
                    ['method' => 'GET', 'path' => '/api/v1/health'],
                    ['method' => 'GET', 'path' => '/api/v1/categories'],
                    ['method' => 'GET', 'path' => '/api/v1/products'],
                ],
            ],
            'Filtered Listing & Search' => [
                'weight' => 0.20,
                'requests' => [
                    ['method' => 'GET', 'path' => '/api/v1/products?sort=newest&page=1'],
                    ['method' => 'GET', 'path' => '/api/v1/products?q=' . urlencode('laptop')],
                    ['method' => 'GET', 'path' => '/api/v1/search/suggestions?q=' . urlencode('laptop')],
                ],
            ],
            'Auth Cart' => [
                'weight' => 0.15,
                'requests' => [
                    ['method' => 'GET', 'path' => '/api/v1/cart', 'auth' => true],
                ],
            ],
            'Checkout Summary' => [
                'weight' => 0.10,
                'requests' => [
                    ['method' => 'POST', 'path' => '/api/v1/checkout/summary', 'auth' => true, 'dynamic_body' => true],
                ],
            ],
            'Blog' => [
                'weight' => 0.05,
                'requests' => [
                    ['method' => 'GET', 'path' => '/api/v1/blog/posts'],
                ],
            ],
        ];

        // Warm up routes and caches
        $this->comment("Warming up routes and caches...");
        foreach ($groups as $groupConfig) {
            foreach ($groupConfig['requests'] as $warmReq) {
                try {
                    $body = ! empty($warmReq['dynamic_body']) ? ['address_id' => $benchAddressIds[1] ?? null] : ($warmReq['body'] ?? []);
                    $req = Request::create($warmReq['path'], $warmReq['method'], $body);
                    $req->headers->set('Accept', 'application/json');
                    if (! empty($warmReq['auth']) && ! empty($benchTokens[1])) {
                        $req->headers->set('Authorization', 'Bearer ' . $benchTokens[1]);
                    }
                    app()->handle($req);
                } catch (\Throwable) {
                    // Ignore warm-up exceptions
                }
            }
        }

        $results = [];
        $slowestEndpoints = [];
        $anyBudgetFailed = false;

        foreach ($groups as $groupName => $groupConfig) {
            \Illuminate\Support\Facades\Cache::flush();
            $this->comment("Benchmarking [{$groupName}]...");
            $requestCount = max(2, (int) round($scale * $groupConfig['weight'] * 2));
            $templates = $groupConfig['requests'];

            $latencies = [];
            $errors = 0;
            $startSuite = hrtime(true);

            for ($i = 0; $i < $requestCount; $i++) {
                $userSlot = ($i % $concurrency) + 1;
                $userToken = $benchTokens[$userSlot] ?? null;
                $userAddressId = $benchAddressIds[$userSlot] ?? null;
                $simulatedIp = "10.0.{$userSlot}." . (($i % 200) + 1);

                // Clear rate limiter bucket for the benchmark user/IP
                RateLimiter::clear("cart:{$userSlot}");
                RateLimiter::clear("cart:{$simulatedIp}");
                RateLimiter::clear("checkout-summary:{$userSlot}");
                RateLimiter::clear("checkout-summary:{$simulatedIp}");
                RateLimiter::clear("catalog:{$simulatedIp}");
                RateLimiter::clear("suggestions:{$simulatedIp}");
                RateLimiter::clear("api:{$simulatedIp}");

                $template = $templates[$i % count($templates)];
                $method = $template['method'];
                $path = $template['path'];
                $isAuth = ! empty($template['auth']);
                $body = ! empty($template['dynamic_body']) ? ['address_id' => $userAddressId] : ($template['body'] ?? []);

                $reqStart = hrtime(true);
                $statusCode = 200;

                try {
                    if ($baseUrl !== '') {
                        $client = Http::withHeaders([
                            'Accept' => 'application/json',
                            'X-Forwarded-For' => $simulatedIp,
                        ]);
                        if ($isAuth && $userToken) {
                            $client = $client->withToken($userToken);
                        }
                        $url = $baseUrl . $path;
                        $res = $method === 'POST' ? $client->post($url, $body) : $client->get($url);
                        $statusCode = $res->status();
                    } else {
                        $req = Request::create($path, $method, $body, [], [], [
                            'REMOTE_ADDR' => $simulatedIp,
                        ]);
                        $req->headers->set('Accept', 'application/json');
                        if ($isAuth && $userToken) {
                            $req->headers->set('Authorization', 'Bearer ' . $userToken);
                        }
                        /** @var Response $res */
                        $res = app()->handle($req);
                        $statusCode = $res->getStatusCode();
                    }

                    if ($statusCode >= 400 && $statusCode !== 304 && $statusCode !== 422) {
                        $errors++;
                        if ($errors <= 1) {
                            $content = substr((string) ($baseUrl !== '' ? $res->body() : $res->getContent()), 0, 150);
                            $this->warn("HTTP {$statusCode} on {$path}: {$content}");
                        }
                    }
                } catch (\Throwable $e) {
                    $errors++;
                }

                $latencyMs = (hrtime(true) - $reqStart) / 1e6;
                $latencies[] = $latencyMs;

                if (! isset($slowestEndpoints[$path]) || $latencyMs > $slowestEndpoints[$path]) {
                    $slowestEndpoints[$path] = $latencyMs;
                }
            }

            $elapsedSec = (hrtime(true) - $startSuite) / 1e9;
            $rps = $elapsedSec > 0 ? round($requestCount / $elapsedSec, 1) : 0;

            sort($latencies);
            $count = count($latencies);
            $p50 = round($latencies[(int) floor($count * 0.50)], 2);
            $p95 = round($latencies[(int) floor($count * 0.95)], 2);
            $p99 = round($latencies[(int) floor($count * 0.99)], 2);
            $avg = round(array_sum($latencies) / $count, 2);
            $errorRate = round(($errors / $count) * 100, 1);

            $budget = self::BUDGETS[$groupName] ?? ['p95' => 1000, 'error_rate' => 0.0];
            $p95Passed = $p95 <= $budget['p95'];
            $errorPassed = $errorRate <= $budget['error_rate'];
            $groupPassed = $p95Passed && $errorPassed;

            if (! $groupPassed) {
                $anyBudgetFailed = true;
            }

            $results[] = [
                'Group' => $groupName,
                'Requests' => $requestCount,
                'Throughput (RPS)' => $rps,
                'Avg (ms)' => $avg,
                'p50 (ms)' => $p50,
                'p95 (ms)' => $p95,
                'p99 (ms)' => $p99,
                'Error Rate' => "{$errorRate}%",
                'Target Budget' => "p95<={$budget['p95']}ms",
                'Status' => $groupPassed ? 'PASS' : 'FAIL',
            ];
        }

        $this->table(
            ['Endpoint Group', 'Requests', 'RPS', 'Avg (ms)', 'p50 (ms)', 'p95 (ms)', 'p99 (ms)', 'Error Rate', 'Target', 'Status'],
            $results
        );

        arsort($slowestEndpoints);
        $this->info("\nTop Slowest Endpoints (Peak Latency):");
        foreach (array_slice($slowestEndpoints, 0, 5, true) as $ep => $ms) {
            $this->line(sprintf(" • %-40s : %6.2f ms", $ep, $ms));
        }

        if ($anyBudgetFailed && ! $this->option('no-fail')) {
            $this->error("\n❌ Performance targets not met. See table above for failures.");
            return Command::FAILURE;
        }

        $this->info("\n✓ Performance benchmark completed successfully.");
        return Command::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use ReflectionClass;
use SplFileInfo;

final class SecurityAuditCommand extends Command
{
    protected $signature = 'security:audit';
    protected $description = 'Perform comprehensive static security audit across routes, models, queries, and execution paths';

    /**
     * @var array<string, mixed>
     */
    private array $allowlist = [];

    /**
     * @var list<array{category: string, target: string, issue: string, severity: string}>
     */
    private array $findings = [];

    public function handle(): int
    {
        $this->info('Starting automated security audit for Laravel backend...');
        $this->loadAllowlist();

        $this->auditRoutes();
        $this->auditModels();
        $this->auditCodebaseFiles();

        $this->newLine();
        if (empty($this->findings)) {
            $this->info('✓ Security audit passed: 0 vulnerabilities or policy violations found.');
            return self::SUCCESS;
        }

        $this->table(['Severity', 'Category', 'Target', 'Finding'], $this->findings);
        $this->error(sprintf('Security audit failed with %d finding(s).', count($this->findings)));

        return self::FAILURE;
    }

    private function loadAllowlist(): void
    {
        $path = base_path('security-audit-allowlist.json');
        if (file_exists($path)) {
            $content = file_get_contents($path) ?: '{}';
            $this->allowlist = json_decode($content, true) ?: [];
        }
    }

    /**
     * 1. Route inventory & classification audit.
     */
    private function auditRoutes(): void
    {
        $publicPaths = array_column($this->allowlist['public_routes'] ?? [], 'path');
        $routes = RouteFacade::getRoutes()->getRoutes();

        foreach ($routes as $route) {
            /** @var Route $route */
            $uri = $route->uri();

            // Only audit API routes
            if (! str_starts_with($uri, 'api/')) {
                continue;
            }

            $action = $route->getAction();
            $middleware = $route->gatherMiddleware();

            // Rule 1b: Disallow inline closures for API routes
            if (isset($action['uses']) && $action['uses'] instanceof \Closure) {
                $this->findings[] = [
                    'severity' => 'HIGH',
                    'category' => 'Routes',
                    'target' => $uri,
                    'issue' => 'Route uses an inline Closure instead of a dedicated Controller/Action class.',
                ];
            }

            // Check if route is allowlisted public
            if (in_array($uri, $publicPaths, true)) {
                continue;
            }

            // Rule 1a-agent: Agent routes must enforce api-client middleware
            if (str_starts_with($uri, 'api/v1/agent') || str_starts_with($uri, 'agent/')) {
                if (! in_array('api-client', $middleware, true)) {
                    $this->findings[] = [
                        'severity' => 'CRITICAL',
                        'category' => 'Routes',
                        'target' => $uri,
                        'issue' => 'Agent tool API route is missing api-client authentication middleware.',
                    ];
                }
                continue;
            }

            // Rule 1a: Non-public routes must enforce auth:sanctum
            if (! in_array('auth:sanctum', $middleware, true)) {
                $this->findings[] = [
                    'severity' => 'CRITICAL',
                    'category' => 'Routes',
                    'target' => $uri,
                    'issue' => 'Non-public API route is missing auth:sanctum authentication middleware.',
                ];
            }

            // Rule 1c: Admin routes must enforce 'active' and 'permission:*'
            if (str_starts_with($uri, 'api/v1/admin/') || str_starts_with($uri, 'admin/')) {
                $hasPermission = false;
                $hasActive = in_array('active', $middleware, true);

                foreach ($middleware as $m) {
                    if (str_starts_with($m, 'permission:') || str_starts_with($m, 'role:')) {
                        $hasPermission = true;
                        break;
                    }
                }

                if (! $hasActive) {
                    $this->findings[] = [
                        'severity' => 'HIGH',
                        'category' => 'Routes',
                        'target' => $uri,
                        'issue' => 'Admin route is missing active user check middleware.',
                    ];
                }

                if (! $hasPermission) {
                    $this->findings[] = [
                        'severity' => 'CRITICAL',
                        'category' => 'Routes',
                        'target' => $uri,
                        'issue' => 'Admin route is missing permission-gating middleware (permission:*).',
                    ];
                }
            }
        }
    }

    /**
     * 2. Eloquent Model mass-assignment guards audit.
     */
    private function auditModels(): void
    {
        $modelsPath = app_path('Models');
        if (! is_dir($modelsPath)) {
            return;
        }

        $files = scandir($modelsPath) ?: [];
        foreach ($files as $file) {
            if (! str_ends_with($file, '.php')) {
                continue;
            }

            $className = 'App\\Models\\' . pathinfo($file, PATHINFO_FILENAME);
            if (! class_exists($className)) {
                continue;
            }

            $ref = new ReflectionClass($className);
            if ($ref->isAbstract() || ! $ref->isSubclassOf(\Illuminate\Database\Eloquent\Model::class)) {
                continue;
            }

            $model = new $className;
            $fillable = $model->getFillable();
            $guarded = $model->getGuarded();

            // Check if model has $guarded = [] or neither fillable nor guarded configured
            if ($guarded === ['*'] && empty($fillable)) {
                // Fully guarded is safe
                continue;
            }

            if ($guarded === [] && empty($fillable)) {
                $this->findings[] = [
                    'severity' => 'CRITICAL',
                    'category' => 'Models',
                    'target' => $className,
                    'issue' => 'Model has $guarded = [] without explicit $fillable (unprotected mass-assignment).',
                ];
            } elseif (empty($fillable) && $guarded === []) {
                $this->findings[] = [
                    'severity' => 'HIGH',
                    'category' => 'Models',
                    'target' => $className,
                    'issue' => 'Model specifies neither $fillable nor $guarded attributes.',
                ];
            }
        }
    }

    /**
     * 3–9. Static scan of PHP code for dangerous calls, raw SQL, debug calls, etc.
     */
    private function auditCodebaseFiles(): void
    {
        $scanDirs = [
            app_path(),
            base_path('routes'),
            base_path('bootstrap'),
        ];

        foreach ($scanDirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $this->scanDirectory($dir);
        }
    }

    private function scanDirectory(string $directory): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            if (! $item->isFile() || $item->getExtension() !== 'php') {
                continue;
            }

            $relativePath = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $item->getPathname());
            $content = file_get_contents($item->getPathname()) ?: '';

            $this->scanFileContent($relativePath, $content);
        }
    }

    private function scanFileContent(string $file, string $content): void
    {
        // Skip scanning the security audit command itself for pattern matches
        if (str_ends_with($file, 'SecurityAuditCommand.php')) {
            return;
        }

        // Strip single-line and multi-line comments so docblocks don't trigger false positives
        $cleanContent = preg_replace('!/\*.*?\*/!s', '', $content);
        $cleanContent = preg_replace('!//.*?$!m', '', (string) $cleanContent) ?: '';

        // 3. request()->all() / $request->all() directly into mutation methods
        if (preg_match('/(create|update|fill)\s*\(\s*(\$request|request\(\))\s*->\s*all\s*\(\s*\)/i', $cleanContent, $m)) {
            $this->findings[] = [
                'severity' => 'CRITICAL',
                'category' => 'Mass-Assignment',
                'target' => $file,
                'issue' => "Passes request()->all() directly into {$m[1]}() without validation or filtering.",
            ];
        }

        // 4. Raw SQL with direct variable interpolation (not using bindings)
        if (preg_match('/(whereRaw|selectRaw|orderByRaw|havingRaw|DB::raw|DB::statement)\s*\(\s*(["\'][^"\']*?\$[a-zA-Z_0-9]+|["\'][^"\']*?["\']\s*\.\s*\$[a-zA-Z_0-9]+)/i', $cleanContent, $m)) {
            $this->findings[] = [
                'severity' => 'CRITICAL',
                'category' => 'Injection',
                'target' => $file,
                'issue' => "Raw SQL query method contains variable concatenation/interpolation: {$m[0]}",
            ];
        }

        // 5. env() called outside config/ directory
        if (preg_match('/\benv\s*\(/', $cleanContent) && ! str_starts_with($file, 'config' . DIRECTORY_SEPARATOR)) {
            $this->findings[] = [
                'severity' => 'MEDIUM',
                'category' => 'Config-Integrity',
                'target' => $file,
                'issue' => 'Direct env() call outside config/ directory breaks config:cache in production.',
            ];
        }

        // 6. Debug calls outside tests
        if (preg_match('/\b(dd|dump|var_dump|ray)\s*\(/i', $cleanContent, $m)) {
            $this->findings[] = [
                'severity' => 'HIGH',
                'category' => 'Debug-Leak',
                'target' => $file,
                'issue' => "Forbidden debug function {$m[1]}() present in production code.",
            ];
        }

        // 7. Route::resource missing explicit only/except
        if (str_starts_with($file, 'routes') && preg_match('/Route::resource\s*\(/i', $cleanContent)) {
            if (! preg_match('/Route::resource\s*\(.*?\)->(only|except)\s*\(/is', $cleanContent)) {
                $this->findings[] = [
                    'severity' => 'MEDIUM',
                    'category' => 'Routes',
                    'target' => $file,
                    'issue' => 'Route::resource is missing explicit ->only() or ->except() bounds.',
                ];
            }
        }

        // 8. Dangerous code execution / serialization
        $execFuncs = ['eval', 'unserialize', 'shell_exec', 'exec', 'system', 'passthru'];
        foreach ($execFuncs as $func) {
            if (preg_match('/(?<!->|::)\b' . $func . '\s*\(/i', $cleanContent)) {
                $this->findings[] = [
                    'severity' => 'CRITICAL',
                    'category' => 'Dangerous-Exec',
                    'target' => $file,
                    'issue' => "Dangerous execution/deserialization function {$func}() detected.",
                ];
            }
        }

        // 9. Unsafe file writes with client original name
        if (preg_match('/(getClientOriginalName\(\).*?(move|storeAs|file_put_contents)|(move|storeAs|file_put_contents).*?getClientOriginalName\(\))/is', $cleanContent)) {
            $this->findings[] = [
                'severity' => 'HIGH',
                'category' => 'Uploads',
                'target' => $file,
                'issue' => 'Potentially unsafe file storage using un-sanitized client original name.',
            ];
        }
    }
}

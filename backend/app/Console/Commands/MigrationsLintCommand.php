<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

class MigrationsLintCommand extends Command
{
    protected $signature = 'migrations:lint 
        {--since= : Scan only migrations added or modified since a git ref} 
        {--path= : Scan specific migration directory}';

    protected $description = 'Scan database migrations for destructive operations and verify expand-contract compliance';

    /**
     * Destructive operations that break zero-downtime rollbacks if not handled via expand/contract.
     */
    protected array $destructivePatterns = [
        'dropColumn' => '/->dropColumn\s*\(/',
        'dropTable' => '/Schema::drop\s*\(|Schema::dropIfExists\s*\(/',
        'renameColumn' => '/->renameColumn\s*\(/',
        'renameTable' => '/Schema::rename\s*\(/',
        'columnChange' => '/->change\s*\(/',
    ];

    public function handle(): int
    {
        $this->info('Running Migration Safety Lint...');

        $scanPath = $this->option('path') ?: database_path('migrations');
        if (! File::isDirectory($scanPath)) {
            $this->error("Directory does not exist: {$scanPath}");
            return Command::FAILURE;
        }

        $files = $this->resolveFilesToScan($scanPath);
        $issues = [];
        $scannedCount = 0;

        foreach ($files as $file) {
            $scannedCount++;
            $content = File::get($file);

            // Extract the up() method body
            $upBody = $this->extractUpMethod($content);
            if (! $upBody) {
                continue;
            }

            foreach ($this->destructivePatterns as $opName => $pattern) {
                if (preg_match_all($pattern, $upBody, $matches, PREG_OFFSET_CAPTURE)) {
                    foreach ($matches[0] as $match) {
                        $offset = $match[1];
                        // Check if an expand-contract annotation is present near the operation
                        $surroundingText = substr($upBody, max(0, $offset - 250), 500);
                        if (! preg_match('/\/\/\s*expand-contract\s*:\s*.+/i', $surroundingText)) {
                            $issues[] = [
                                'file' => basename($file),
                                'operation' => $opName,
                                'status' => 'FAIL',
                                'reason' => "Destructive operation '{$opName}' in up() lacks '// expand-contract: <reason>' annotation",
                            ];
                        }
                    }
                }
            }
        }

        $this->info("Scanned {$scannedCount} migration file(s).");

        if (count($issues) > 0) {
            $this->table(['Migration File', 'Operation', 'Status', 'Violation Detail'], $issues);
            $this->error("\n❌ Found " . count($issues) . ' destructive migration operation(s) lacking expand-contract justification!');
            $this->line("Please annotate safe deprecations with: // expand-contract: <explanation>\n");
            return Command::FAILURE;
        }

        $this->info('✅ All migrations pass zero-downtime safety checks.');
        return Command::SUCCESS;
    }

    protected function resolveFilesToScan(string $scanPath): array
    {
        $allFiles = File::files($scanPath);
        $allPhp = array_filter($allFiles, fn ($f) => $f->getExtension() === 'php');
        $paths = array_map(fn ($f) => $f->getRealPath(), $allPhp);

        $since = $this->option('since');
        if (! $since) {
            return $paths;
        }

        // Use git diff to filter files changed since ref
        $process = new Process(['git', 'diff', '--name-only', "{$since}...HEAD", '--', 'database/migrations'], base_path('..'));
        $process->run();
        if (! $process->isSuccessful()) {
            return $paths;
        }

        $output = $process->getOutput();

        $changedRelPaths = array_filter(array_map('trim', explode("\n", $output)));
        $filtered = [];
        foreach ($paths as $fullPath) {
            foreach ($changedRelPaths as $rel) {
                if (str_ends_with(str_replace('\\', '/', $fullPath), str_replace('\\', '/', $rel))) {
                    $filtered[] = $fullPath;
                }
            }
        }
        return $filtered;
    }

    protected function extractUpMethod(string $content): ?string
    {
        if (preg_match('/public\s+function\s+up\s*\([^)]*\)\s*:\s*void\s*\{(.*?)public\s+function\s+down/s', $content, $m)) {
            return $m[1];
        }

        if (preg_match('/public\s+function\s+up\s*\([^)]*\)[^{]*\{(.*)\}\s*$/s', $content, $m)) {
            return $m[1];
        }

        return null;
    }
}

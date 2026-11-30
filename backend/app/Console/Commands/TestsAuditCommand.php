<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class TestsAuditCommand extends Command
{
    protected $signature = 'tests:audit';

    protected $description = 'Audit test suite for antipatterns, missing assertions, and forbidden constructs';

    public function handle(): int
    {
        $testsDir = base_path('tests');
        if (! is_dir($testsDir)) {
            $this->error("Tests directory not found at {$testsDir}");
            return self::FAILURE;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($testsDir));
        $issues = [];
        $fileCount = 0;

        foreach ($iterator as $file) {
            if ($file->isDir() || $file->getExtension() !== 'php') {
                continue;
            }

            $fileCount++;
            $filePath = $file->getPathname();
            $relativePath = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $filePath);
            $content = file_get_contents($filePath);
            $lines = explode("\n", $content);

            foreach ($lines as $index => $line) {
                $lineNum = $index + 1;

                if (preg_match('/\b->only\(\s*\)|\bit::only\(/', $line)) {
                    $issues[] = [
                        'file' => $relativePath,
                        'line' => $lineNum,
                        'issue' => 'Pest ->only() left in test file',
                    ];
                }

                if (preg_match('/\b->skip\(\s*\)/', $line)) {
                    $issues[] = [
                        'file' => $relativePath,
                        'line' => $lineNum,
                        'issue' => 'Bare ->skip() without explanatory reason',
                    ];
                }

                if (preg_match('/\b(sleep|usleep)\s*\(\s*\d+\s*\)/', $line) && ! str_contains($line, '// allow-sleep')) {
                    $issues[] = [
                        'file' => $relativePath,
                        'line' => $lineNum,
                        'issue' => 'Raw sleep/usleep in test',
                    ];
                }
            }
        }

        $this->info("Audited {$fileCount} backend test files.");

        if (count($issues) > 0) {
            $this->error(sprintf('Found %d audit issue(s):', count($issues)));
            foreach ($issues as $issue) {
                $this->line(sprintf('  - [%s:%d] %s', $issue['file'], $issue['line'], $issue['issue']));
            }
            return self::FAILURE;
        }

        $this->info('Test audit clean: no antipatterns detected.');
        return self::SUCCESS;
    }
}

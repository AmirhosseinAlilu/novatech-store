<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class OpsExtensionsCommand extends Command
{
    protected $signature = 'ops:extensions {--strict : Enforce OPcache in CLI}';

    protected $description = 'Verify that all required PHP extensions and features for Shop are loaded';

    /**
     * Required extension list for production.
     */
    protected array $requiredExtensions = [
        'bcmath',
        'ctype',
        'curl',
        'dom',
        'fileinfo',
        'filter',
        'gd',
        'hash',
        'iconv',
        'intl',
        'json',
        'libxml',
        'mbstring',
        'openssl',
        'pcre',
        'pdo',
        'pdo_mysql',
        'session',
        'tokenizer',
        'xml',
        'zip',
    ];

    public function handle(): int
    {
        $this->info('Checking Required PHP Extensions...');

        $rows = [];
        $failed = false;

        foreach ($this->requiredExtensions as $ext) {
            $isLoaded = extension_loaded($ext);
            if (! $isLoaded) {
                $failed = true;
            }
            $rows[] = [
                'Extension',
                $ext,
                $isLoaded ? '✅ LOADED' : '❌ MISSING',
                $isLoaded ? 'OK' : 'Required for application operation',
            ];
        }

        // Check WebP support in GD
        $hasWebp = function_exists('imagewebp');
        if (! $hasWebp) {
            $failed = true;
        }
        $rows[] = [
            'Feature',
            'gd.imagewebp',
            $hasWebp ? '✅ SUPPORTED' : '❌ MISSING',
            $hasWebp ? 'OK' : 'Required by ImageProcessor for WebP generation',
        ];

        // Check OPcache (required in production FPM; optional in CLI unless --strict)
        $hasOpcache = extension_loaded('Zend OPcache') || extension_loaded('opcache');
        if ($this->option('strict') && ! $hasOpcache) {
            $failed = true;
            $status = '❌ MISSING';
        } else {
            $status = $hasOpcache ? '✅ LOADED' : '⚠️ NOT LOADED (OK for CLI, required in FPM)';
        }

        $rows[] = [
            'Performance',
            'opcache',
            $status,
            $hasOpcache ? 'OK' : 'Required in production web server (php-fpm)',
        ];

        $this->table(['Type', 'Name', 'Status', 'Notes'], $rows);

        if ($failed) {
            $this->error('One or more required extensions or features are missing!');
            return Command::FAILURE;
        }

        $this->info('All required PHP extensions and features are available.');
        return Command::SUCCESS;
    }
}

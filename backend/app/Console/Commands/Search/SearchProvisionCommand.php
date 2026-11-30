<?php

namespace App\Console\Commands\Search;

use App\Services\Search\MeiliClient;
use App\Services\Search\SearchIndexNames;
use Illuminate\Console\Command;
use Throwable;

final class SearchProvisionCommand extends Command
{
    protected $signature = 'search:provision
                            {--key= : The Meilisearch master key}
                            {--check-env-leak : Strictly check for master key in env file}';

    protected $description = 'Provision Meilisearch search-scoped and admin-scoped API keys';

    public function handle(): int
    {
        $prefix = (string) config('search.meili.index_prefix', 'shop');
        $env = (string) config('app.env', 'production');

        // Check for leaked master key in runtime .env file during production
        $envFilePath = base_path('.env');
        if (app()->environment('production') || $this->option('check-env-leak')) {
            if (file_exists($envFilePath)) {
                $envContent = file_get_contents($envFilePath);
                if (preg_match('/^\s*MEILI_MASTER_KEY\s*=\s*\S+/m', $envContent)) {
                    $this->error('Security violation: MEILI_MASTER_KEY must NOT be present in runtime .env file in production.');
                    return self::FAILURE;
                }
            }
        }

        $masterKey = $this->option('key') ?: getenv('MEILI_MASTER_KEY');
        if (! $masterKey) {
            $masterKey = $this->secret('Please enter the Meilisearch master key');
        }

        if (empty($masterKey)) {
            $this->error('A master key is required to provision scoped API keys.');
            return self::FAILURE;
        }

        $client = new MeiliClient();

        $searchPattern = sprintf('%s_%s_*', $prefix, $env);
        $adminPattern = sprintf('%s_%s_*', $prefix, $env);

        $this->info('Contacting Meilisearch to provision scoped keys...');

        try {
            // 1. Create Search Key
            $searchKeyPayload = [
                'name' => sprintf('%s-%s-search', $prefix, $env),
                'description' => sprintf('Storefront search key for %s (%s)', $prefix, $env),
                'actions' => ['search'],
                'indexes' => [$searchPattern],
                'expiresAt' => null,
            ];

            $searchKeyRes = $client->createKey($searchKeyPayload, $masterKey);
            $searchKey = $searchKeyRes['key'] ?? null;

            // 2. Create Admin Key
            $adminKeyPayload = [
                'name' => sprintf('%s-%s-admin', $prefix, $env),
                'description' => sprintf('Backend admin indexing key for %s (%s)', $prefix, $env),
                'actions' => ['*'],
                'indexes' => ['*'],
                'expiresAt' => null,
            ];

            $adminKeyRes = $client->createKey($adminKeyPayload, $masterKey);
            $adminKey = $adminKeyRes['key'] ?? null;

            $this->newLine();
            $this->info('================================================================');
            $this->info('                 MEILISEARCH KEYS PROVISIONED                  ');
            $this->info('================================================================');
            $this->line("Generated Search API Key: <comment>{$searchKey}</comment>");
            $this->line("Generated Admin API Key:  <comment>{$adminKey}</comment>");
            $this->newLine();
            $this->comment('Add these to your environment configuration (e.g. .env or deployment secrets):');
            $this->line("MEILI_SEARCH_KEY={$searchKey}");
            $this->line("MEILI_ADMIN_KEY={$adminKey}");
            $this->newLine();
            $this->warn('IMPORTANT: Keep these keys secure. Never commit master keys to version control.');
            $this->info('================================================================');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Failed to provision Meilisearch keys: ' . $client->redact($e->getMessage()));
            return self::FAILURE;
        }
    }
}

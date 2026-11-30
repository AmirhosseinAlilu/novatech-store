<?php

namespace App\Console\Commands;

use App\Services\Integrations\AgentToolCatalog;
use Illuminate\Console\Command;

final class GenerateAgentToolCatalogCommand extends Command
{
    protected $signature = 'integrations:tools {--check : Verify file is up to date without writing}';

    protected $description = 'Generate or verify docs/integrations/agent-tools.json catalog';

    public function handle(): int
    {
        $tools = AgentToolCatalog::all();
        $json = json_encode([
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            'title' => 'Shop Agent Tool Catalog',
            'version' => '1.0.0',
            'tools' => array_values($tools),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

        $docPath = base_path('../docs/integrations/agent-tools.json');

        if ($this->option('check')) {
            if (! file_exists($docPath)) {
                $this->error("Agent tool catalog file does not exist at {$docPath}");
                return 1;
            }

            $existing = file_get_contents($docPath);
            if ($existing !== $json) {
                $this->error('Agent tool catalog is out of sync with code! Run php artisan integrations:tools to update.');
                return 1;
            }

            $this->info('Agent tool catalog is up to date.');
            return 0;
        }

        $dir = dirname($docPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($docPath, $json);
        $this->info("Wrote " . count($tools) . " agent tools to {$docPath}");

        return 0;
    }
}

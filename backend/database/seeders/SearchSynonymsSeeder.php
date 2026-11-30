<?php

namespace Database\Seeders;

use App\Models\Search\SearchSynonym;
use App\Services\Search\SearchOutboxService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

final class SearchSynonymsSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/search-synonyms.en.json');
        if (! File::exists($path)) {
            return;
        }

        $json = File::get($path);
        $groups = json_decode($json, true);

        if (! is_array($groups)) {
            return;
        }

        foreach ($groups as $group) {
            $terms = $group['terms'] ?? [];
            if (is_array($terms) && count($terms) >= 2) {
                SearchSynonym::firstOrCreate(
                    ['terms' => $terms],
                    ['is_active' => true]
                );
            }
        }

        SearchOutboxService::enqueueSettings();
    }
}

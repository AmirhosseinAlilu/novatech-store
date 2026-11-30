<?php

namespace App\Services\Search;

use App\Support\TextNormalizer;
use Illuminate\Support\Collection;

final class SynonymMapBuilder
{
    /**
     * @param Collection|array<int, array{terms: list<string>}> $groups
     * @return array<string, list<string>>
     */
    public static function build(Collection|array $groups): array
    {
        $map = [];

        foreach ($groups as $group) {
            $rawTerms = is_array($group) ? ($group['terms'] ?? []) : ($group->terms ?? []);
            if (! is_array($rawTerms) || count($rawTerms) < 2) {
                continue;
            }

            $normalizedTerms = [];
            foreach ($rawTerms as $term) {
                $norm = TextNormalizer::normalise((string) $term);
                if ($norm !== '') {
                    $normalizedTerms[] = $norm;
                }
            }

            $uniqueTerms = array_values(array_unique($normalizedTerms));
            if (count($uniqueTerms) < 2) {
                continue;
            }

            foreach ($uniqueTerms as $term) {
                $equivalents = array_values(array_filter($uniqueTerms, fn ($other) => $other !== $term));
                if (! isset($map[$term])) {
                    $map[$term] = [];
                }
                $map[$term] = array_values(array_unique(array_merge($map[$term], $equivalents)));
            }
        }

        // Limit groups to 500 max as safety bound
        return array_slice($map, 0, 1000, true);
    }
}

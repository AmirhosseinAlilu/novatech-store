<?php

namespace App\Services\Search;

use Illuminate\Support\Facades\DB;

final class SearchOutboxService
{
    public static function isEnabled(): bool
    {
        $engine = config('search.engine');
        $host = config('search.meili.host');

        if ($engine === 'database' && empty($host)) {
            return false;
        }

        return true;
    }

    public static function enqueue(string $entity, ?int $entityId, string $op = 'upsert'): void
    {
        if (! self::isEnabled()) {
            return;
        }

        $now = now();

        DB::table('search_index_outbox')->upsert(
            [[
                'entity' => $entity,
                'entity_id' => $entityId,
                'op' => $op,
                'attempts' => 0,
                'available_at' => $now,
                'locked_until' => null,
                'last_error' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['entity', 'entity_id', 'op'],
            [
                'attempts' => 0,
                'available_at' => $now,
                'locked_until' => null,
                'last_error' => null,
                'updated_at' => $now,
            ]
        );
    }

    public static function enqueueProduct(int $productId, string $op = 'upsert'): void
    {
        self::enqueue('product', $productId, $op);
    }

    public static function enqueueCategory(int $categoryId, string $op = 'upsert'): void
    {
        self::enqueue('category', $categoryId, $op);
    }

    public static function enqueueBrand(int $brandId, string $op = 'upsert'): void
    {
        self::enqueue('brand', $brandId, $op);
    }

    public static function enqueueSettings(): void
    {
        self::enqueue('settings', null, 'settings');
    }
}

<?php

namespace App\Services\Admin;

use App\Models\Category;
use App\Models\Discount;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The discount CRUD the admin panel drives.
 *
 * `list()` keeps the query behind the resource: `with('items.applicable')`
 * resolves the polymorphic target's label inside the listing query rather
 * than N+1-ing per row.
 *
 * `create()` normalizes the two callers' shapes — "apply to everything" is
 * simply no items — and auto-codes when none was typed so the campaign has a
 * stable reference.
 */
final class AdminDiscountService
{
    /**
     * @return LengthAwarePaginator<int, Discount>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $query = Discount::query()
            ->with('items.applicable')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($filters['q'])) {
            $query->where('code', 'like', '%'.$filters['q'].'%');
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (array_key_exists('status', $filters)) {
            match ($filters['status']) {
                'active' => $query->where('is_active', true),
                'expired' => $query->where('expires_at', '<', now()),
                'upcoming' => $query->where('starts_at', '>', now()),
                default => $query,
            };
        }

        $perPage = min((int) ($filters['per_page'] ?? 20), 100);

        return $query->paginate($perPage);
    }

    /**
     * @param  array{
     *     code?: string|null,
     *     type: string,
     *     value: int,
     *     min_order_amount?: int|null,
     *     max_discount_amount?: int|null,
     *     starts_at?: string|null,
     *     expires_at?: string|null,
     *     usage_limit?: int|null,
     *     is_active?: bool,
     *     applicable_items?: list<array{type: string, id: int}>,
     * }  $data
     */
    public function create(array $data, int $actorId): Discount
    {
        return DB::transaction(function () use ($data, $actorId): Discount {
            $discount = Discount::create([
                'code' => $data['code'] ?? $this->generateCode(),
                'type' => $data['type'],
                'value' => $data['value'],
                'min_order_amount' => $data['min_order_amount'] ?? null,
                'max_discount_amount' => $data['max_discount_amount'] ?? null,
                'starts_at' => $data['starts_at'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
                'usage_limit' => $data['usage_limit'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'created_by' => $actorId,
            ]);

            $this->syncItems($discount, $data['applicable_items'] ?? []);

            AuditLogger::record('discounts.created', 'discounts', $discount->id, $actorId, [
                'code' => $discount->code,
                'type' => $discount->type,
                'value' => $discount->value,
            ]);

            return $discount;
        });
    }

    public function update(Discount $discount, array $data, ?int $actorId = null): Discount
    {
        return DB::transaction(function () use ($discount, $data, $actorId): Discount {
            $discount->fill([
                'code' => $data['code'] ?? $discount->code,
                'type' => $data['type'] ?? $discount->type,
                'value' => $data['value'] ?? $discount->value,
                'min_order_amount' => $data['min_order_amount'] ?? $discount->min_order_amount,
                'max_discount_amount' => $data['max_discount_amount'] ?? $discount->max_discount_amount,
                'starts_at' => $data['starts_at'] ?? $discount->starts_at,
                'expires_at' => $data['expires_at'] ?? $discount->expires_at,
                'usage_limit' => $data['usage_limit'] ?? $discount->usage_limit,
                'is_active' => $data['is_active'] ?? $discount->is_active,
            ]);

            $discount->save();

            if (array_key_exists('applicable_items', $data)) {
                $this->syncItems($discount, $data['applicable_items']);
            }

            AuditLogger::recordDiff(
                'discounts.updated',
                $discount,
                ['code', 'type', 'value', 'min_order_amount', 'max_discount_amount', 'starts_at', 'expires_at', 'usage_limit', 'is_active'],
                $actorId ?? auth()->id(),
            );

            return $discount;
        });
    }

    public function deactivate(Discount $discount, ?int $actorId = null): Discount
    {
        return DB::transaction(function () use ($discount, $actorId): Discount {
            $discount->update(['is_active' => false]);

            AuditLogger::recordDiff('discounts.deactivated', $discount, ['is_active'], $actorId ?? auth()->id());

            return $discount->fresh();
        });
    }

    private function generateCode(): string
    {
        return 'DISCOUNT-'.strtoupper(Str::random(8));
    }

    /**
     * Replace the applicable targets. Types resolve to a model class — an
     * unknown string is skipped rather than persisted as a broken morph.
     */
    private function syncItems(Discount $discount, array $items): void
    {
        $discount->items()->delete();

        $rows = collect($items)->map(fn (array $item): ?array => match ($item['type'] ?? null) {
            'product' => ['applicable_type' => Product::class, 'applicable_id' => $item['id']],
            'category' => ['applicable_type' => Category::class, 'applicable_id' => $item['id']],
            default => null,
        })->filter()->all();

        if ($rows !== []) {
            $discount->items()->createMany($rows);
        }
    }
}

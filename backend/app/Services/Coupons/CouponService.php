<?php

namespace App\Services\Coupons;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\User;
use App\Support\Money\Allocator;
use App\Support\TextNormalizer;

/**
 * The coupon rules — the only place a code is judged valid or not.
 *
 * Every reason a code cannot be used has its own error code so the frontend
 * can show the right localized message (and the right next step) rather than
 * a generic "invalid code". The codes are the API's contract; see
 * docs/api/checkout.md.
 *
 * Eligibility is per line: a coupon restricted to certain products or
 * categories applies only to those lines' effective totals, and a coupon
 * with no restrictions applies to everything. A coupon with restrictions
 * that match nothing is `coupon_not_applicable`, not a zero discount.
 */
final class CouponService
{
    public const ERROR_NOT_FOUND = 'coupon_not_found';
    public const ERROR_INACTIVE = 'coupon_inactive';
    public const ERROR_NOT_STARTED = 'coupon_not_started';
    public const ERROR_EXPIRED = 'coupon_expired';
    public const ERROR_MIN_ORDER = 'coupon_min_order_not_met';
    public const ERROR_USAGE_LIMIT = 'coupon_usage_limit_reached';
    public const ERROR_USER_LIMIT = 'coupon_user_limit_reached';
    public const ERROR_NOT_APPLICABLE = 'coupon_not_applicable';

    /**
     * Look a code up, normalising what the customer typed.
     *
     * A code pasted from a non-ASCII keyboard can carry Unicode digits or
     * variant characters; normalising before the lookup means the customer does
     * not have to care which keyboard produced it.
     */
    public function find(string $rawCode): ?Coupon
    {
        $normalised = $this->normalise($rawCode);

        if ($normalised === '') {
            return null;
        }

        return Coupon::query()->code($normalised)->first();
    }

    /**
     * Uppercase, trim, and fold Unicode digits and variant letters to ASCII.
     */
    public function normalise(string $code): string
    {
        $folded = TextNormalizer::digitsToLatin($code);
        $folded = strtr($folded, [
            "\u{064A}" => 'Y',
            "\u{06CC}" => 'Y',
            "\u{0643}" => 'K',
            "\u{06A9}" => 'K',
        ]);

        return mb_strtoupper(trim($folded));
    }

    /**
     * Judge a coupon against a cart, and figure its discount.
     *
     * @param  list<array<string, mixed>>  $lines  the priced cart lines
     * @return array{discount_total: int, per_line: array<int, int>, error: string|null, meta: array<string, mixed>}
     */
    public function evaluate(?Coupon $coupon, array $lines, int $effectiveSubtotal, ?User $user): array
    {
        $empty = ['discount_total' => 0, 'per_line' => [], 'error' => null, 'meta' => []];

        if ($coupon === null) {
            return $empty;
        }

        if (! $coupon->is_active) {
            return [...$empty, 'error' => self::ERROR_INACTIVE];
        }

        $now = now();
        if ($coupon->starts_at !== null && $now->lt($coupon->starts_at)) {
            return [...$empty, 'error' => self::ERROR_NOT_STARTED];
        }

        if ($coupon->expires_at !== null && $now->gte($coupon->expires_at)) {
            return [...$empty, 'error' => self::ERROR_EXPIRED];
        }

        if ($coupon->min_order_amount !== null && $effectiveSubtotal < $coupon->min_order_amount) {
            return [
                ...$empty,
                'error' => self::ERROR_MIN_ORDER,
                'meta' => ['required_amount' => $coupon->min_order_amount],
            ];
        }

        // Usage limits — a usage counts while `released_at IS NULL`.
        if ($coupon->usage_limit !== null) {
            $used = $coupon->usages()->whereNull('released_at')->count();
            if ($used >= $coupon->usage_limit) {
                return [...$empty, 'error' => self::ERROR_USAGE_LIMIT];
            }
        }

        if ($coupon->usage_limit_per_user !== null && $user !== null) {
            $usedByUser = $coupon->usages()
                ->where('user_id', $user->id)
                ->whereNull('released_at')
                ->count();
            if ($usedByUser >= $coupon->usage_limit_per_user) {
                return [...$empty, 'error' => self::ERROR_USER_LIMIT];
            }
        }

        // Eligibility — which lines the coupon may discount.
        $eligible = $this->eligibleLineIndexes($coupon, $lines);

        if ($eligible === []) {
            return [...$empty, 'error' => self::ERROR_NOT_APPLICABLE];
        }

        $eligibleTotal = 0;
        foreach ($eligible as $i) {
            $eligibleTotal += (int) ($lines[$i]['line_total'] ?? 0);
        }

        $discount = $this->rawDiscount($coupon, $eligibleTotal);

        if ($discount <= 0) {
            return [...$empty, 'error' => self::ERROR_NOT_APPLICABLE];
        }

        // Distribute across the eligible lines by their own weight, so the
        // per-line shares sum exactly to the order's coupon total.
        $weights = array_map(fn (int $i): int => (int) ($lines[$i]['line_total'] ?? 0), $eligible);
        $allocated = Allocator::allocate($discount, $weights ?: [1]);

        $perLine = [];
        foreach ($eligible as $position => $lineIndex) {
            $perLine[$lineIndex] = $allocated[$position] ?? 0;
        }

        return [
            'discount_total' => $discount,
            'per_line' => $perLine,
            'error' => null,
            'meta' => ['eligible_lines' => count($eligible)],
        ];
    }

    /**
     * The percentage or fixed discount before allocation.
     *
     * Never negative, never more than the eligible total — a coupon can
     * make something free, not owe the customer money.
     */
    private function rawDiscount(Coupon $coupon, int $eligibleTotal): int
    {
        if ($coupon->type === Coupon::TYPE_FIXED) {
            return max(0, min((int) $coupon->value, $eligibleTotal));
        }

        $discount = (int) round($eligibleTotal * (int) $coupon->value / 100);

        if ($coupon->max_discount_amount !== null) {
            $discount = min($discount, (int) $coupon->max_discount_amount);
        }

        return max(0, min($discount, $eligibleTotal));
    }

    /**
     * Which line indexes the coupon may discount.
     *
     * No product or category restrictions means every line. A restriction
     * means the line's product is listed, or its category is listed (the
     * category match includes descendants, because a coupon for "Laptops"
     * must apply to the products filed under its subcategories).
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<int>
     */
    private function eligibleLineIndexes(Coupon $coupon, array $lines): array
    {
        if (! $coupon->isRestricted()) {
            return array_keys($lines);
        }

        $productIds = $coupon->products()->pluck('products.id')->all();
        $categoryIds = $this->categoryIdsWithDescendants($coupon);

        $eligible = [];

        foreach ($lines as $i => $line) {
            $product = $line['product'] ?? null;
            $productId = is_array($product) ? ($product['id'] ?? null) : null;

            if ($productId === null) {
                continue;
            }

            if (in_array($productId, $productIds, true)) {
                $eligible[] = $i;
                continue;
            }

            if ($categoryIds !== [] && $this->productInCategories((int) $productId, $categoryIds)) {
                $eligible[] = $i;
            }
        }

        return $eligible;
    }

    /**
     * The coupon's categories plus every descendant — a coupon scoped to a
     * parent category covers what is filed beneath it.
     *
     * @return list<int>
     */
    private function categoryIdsWithDescendants(Coupon $coupon): array
    {
        $rootIds = $coupon->categories()->pluck('categories.id')->all();

        if ($rootIds === []) {
            return [];
        }

        $all = \App\Models\Category::query()->get(['id', 'parent_id'])->keyBy('id');
        $ids = $rootIds;
        $frontier = $rootIds;

        for ($depth = 0; $depth < (int) config('catalog.max_category_depth', 32) && $frontier !== []; $depth++) {
            $frontier = $all->whereIn('parent_id', $frontier)->keys()->all();
            $ids = [...$ids, ...$frontier];
        }

        return array_values(array_unique($ids));
    }

    /**
     * Whether a product sits in any of these categories.
     *
     * @param  list<int>  $categoryIds
     */
    private function productInCategories(int $productId, array $categoryIds): bool
    {
        return \Illuminate\Support\Facades\DB::table('category_product')
            ->where('product_id', $productId)
            ->whereIn('category_id', $categoryIds)
            ->exists();
    }
}

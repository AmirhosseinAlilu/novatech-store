<?php

namespace App\Http\Resources;

use App\Models\ProductVariant;
use App\Support\ProductPriceResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The public shape of a variant — the unit a customer actually buys.
 *
 * Prices leave as plain integer USD cents, cast to int so a MySQL aggregate can
 * never deliver them as the string PDO would return (ADR-005).
 *
 * `compare_price_cents` is the "was" price and is null when there is none — it
 * is never defaulted to the current price, because the SPA has to be able to
 * tell "no discount" from "a discount of zero". `discount_percent` is the
 * integer percentage ProductPriceResolver computed, so the card's "20% off"
 * and the detail page's "20% off" are the same number.
 *
 * `available_quantity` is deliberately capped: a customer who can see "only 3
 * left" has a nudge; a customer who can see "you have 12,000 in stock" has a
 * procurement report. The cap lives here rather than in a config because the
 * storefront's urgency message is the only consumer, and its shape is part of
 * this contract.
 *
 * @mixin ProductVariant
 */
final class ProductVariantResource extends JsonResource
{
    /**
     * How many units the UI may say are left before it stops counting. Enough
     * for "3 left", useless for inventory planning.
     */
    private const STOCK_CAP = 10;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $resolved = app(ProductPriceResolver::class)->resolve($this->resource);

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'price_cents' => $resolved['price_cents'],
            'compare_price_cents' => $resolved['compare_at_cents'],
            'discount_percent' => $resolved['discount_percent'],
            'is_active' => $this->is_active,
            'in_stock' => $this->inStock(),
            'available_quantity' => $this->availableQuantity(),
            'low_stock' => $this->lowStock(),
            'is_default' => $this->is_default,
            'attribute_values' => AttributeValueResource::collection($this->whenLoaded('attributeValues')),
            'image' => new ProductImageResource(
                $this->whenLoaded('images') instanceof Collection
                    ? ($this->whenLoaded('images')->firstWhere('is_primary', true)
                        ?? $this->whenLoaded('images')->first())
                    : null
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * Whether this variant is sellable right now.
     *
     * There is no inventory table yet, so "in stock" means "active and
     * priced". The field exists anyway so the response shape does not change
     * when inventory lands — Phase 8 flips the implementation, not the
     * contract.
     */
    private function inStock(): bool
    {
        return $this->is_active && $this->price_cents !== null;
    }

    /**
     * The "N left" number, capped so the response never advertises the real
     * depth of the warehouse.
     */
    private function availableQuantity(): ?int
    {
        if (! $this->inStock()) {
            return 0;
        }

        // Pre-inventory there is no real count; the cap doubles as the
        // "plenty" signal. Phase 8 replaces this with min(actual, CAP).
        return self::STOCK_CAP;
    }

    private function lowStock(): bool
    {
        // Without real counts nothing is provably low; the flag exists so the
        // contract is stable when inventory arrives.
        return false;
    }
}

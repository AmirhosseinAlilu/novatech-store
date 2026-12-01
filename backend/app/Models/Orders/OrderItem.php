<?php

namespace App\Models\Orders;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * An order line — the product the order actually bought.
 *
 * Snapshots are written, not referenced: `product_name`, `variant_label`,
 * `attributes`, `sku`, `image_path` and every money column are copied at
 * order creation so a product edited later does not rewrite what the
 * customer agreed to pay. That is the difference between "what the customer
 * paid" and "what the catalogue says now".
 */
class OrderItem extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'product_id',
        'variant_id',
        'product_name',
        'variant_label',
        'attributes',
        'sku',
        'image_path',
        'unit_price',
        'original_unit_price',
        'quantity',
        'line_subtotal',
        'line_discount',
        'coupon_discount',
        'tax_amount',
        'line_total',
        'returnable_snapshot',
        'return_window_days_snapshot',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'product_id' => 'integer',
            'variant_id' => 'integer',
            'attributes' => 'array',
            'unit_price' => 'integer',
            'original_unit_price' => 'integer',
            'quantity' => 'integer',
            'line_subtotal' => 'integer',
            'line_discount' => 'integer',
            'coupon_discount' => 'integer',
            'tax_amount' => 'integer',
            'line_total' => 'integer',
            'returnable_snapshot' => 'boolean',
            'return_window_days_snapshot' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Public URL for the snapshotted product image.
     */
    public function imageUrl(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        if (str_starts_with($this->image_path, 'http://')
            || str_starts_with($this->image_path, 'https://')
            || str_starts_with($this->image_path, '/')) {
            return $this->image_path;
        }

        return Storage::disk('public')->url($this->image_path);
    }
}

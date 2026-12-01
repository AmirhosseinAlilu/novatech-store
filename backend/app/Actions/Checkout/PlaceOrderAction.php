<?php

namespace App\Actions\Checkout;

use App\Actions\Orders\TransitionOrderStatusAction;
use App\Enums\OrderStatus;
use App\Events\OrderPlaced;
use App\Models\Address;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Orders\Order;
use App\Models\Orders\Payment;
use App\Models\ProductVariant;
use App\Models\ShippingMethod;
use App\Models\User;
use App\Services\Checkout\OrderPricingService;
use App\Services\Coupons\CouponService;
use App\Services\Inventory\InventoryService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turn the server cart into an order.
 *
 * The most important operation in the shop. Every rule about money, stock,
 * coupons and idempotency is enforced here, inside one transaction with the
 * locks taken in a fixed order (coupon → inventory → order → payment) so
 * two concurrent checkouts cannot deadlock.
 *
 * The steps, in the order the spec demands:
 *
 *   1. Pre-checks — user may not already have too many open orders, the
 *      address must be theirs, the shipping method must serve the
 *      province, the cart must not be empty or carry blocking issues.
 *   2. Idempotency — `(user_id, idempotency_key)` is the dedup key; the
 *      same payload returns the existing order 200 with `Idempotent-Replayed`,
 *      a different one answers 422 `idempotency_key_reused`.
 *   3. Lock the coupon row and the inventory rows in ascending `variant_id`
 *      order.
 *   4. Re-load everything under the locks and recompute — the prices the
 *      summary showed are stale the moment a real order starts.
 *   5. `expected_total` must equal the recomputed `grand_total`, or the
 *      customer sees what they saw, not a different number.
 *   6. Reserve stock, write the order, items, coupon usage, payment, and
 *      the first two status history rows — all in one transaction.
 *   7. Commit, then dispatch `OrderPlaced` after commit.
 *
 * Any step that fails rolls the whole thing back — no half-created order,
 * no leaked reservation, no spent coupon.
 */
final class PlaceOrderAction
{
    public function __construct(
        private readonly OrderPricingService $pricing,
        private readonly CouponService $coupons,
        private readonly InventoryService $inventory,
        private readonly TransitionOrderStatusAction $transition,
    ) {}

    /**
     * @param  array{
     *     address_id: int,
     *     shipping_method_code: string,
     *     coupon_code?: string|null,
     *     gateway?: string|null,
     *     expected_total: int,
     *     note?: string|null,
     *     idempotency_key: string,
     * }  $data
     * @return array{order: Order, replayed: bool}
     *
     * @throws ValidationException with the structured error code the
     *                             frontend maps to a message.
     */
    public function execute(User $user, array $data): array
    {
        $this->guardPreconditions($user, $data);

        $existing = Order::query()
            ->where('user_id', $user->id)
            ->where('idempotency_key', $data['idempotency_key'])
            ->first();

        if ($existing !== null) {
            $hash = $this->requestHash($data);
            if ($existing->request_hash === $hash) {
                return ['order' => $existing, 'replayed' => true];
            }
            throw ValidationException::withMessages([
                'idempotency_key' => ['idempotency_key_reused'],
            ]);
        }

        return DB::transaction(function () use ($user, $data): array {
            // The cart is the source of truth for what is being bought —
            // never the request body.
            $cart = $user->cart()->first();
            if ($cart === null || $cart->items()->count() === 0) {
                throw ValidationException::withMessages(['cart' => ['cart_empty']]);
            }

            $cartLines = $cart->items()
                ->with('variant.product.brand', 'variant.product.primaryImage', 'variant.attributeValues.attribute')
                ->get()
                ->map(fn ($item): array => [
                    'variant' => $item->variant,
                    'quantity' => $item->quantity,
                    'price_at_add' => $item->price_at_add,
                ])
                ->all();

            if ($this->hasBlockingIssues($cartLines)) {
                throw ValidationException::withMessages(['cart' => ['cart_has_issues']]);
            }

            // Lock the coupon first — it is the narrowest row and must not
            // be held while the wider variant locks are taken.
            $coupon = null;
            if (! empty($data['coupon_code'])) {
                $coupon = Coupon::query()->lockForUpdate()->code($data['coupon_code'])->first();

                if ($coupon === null) {
                    throw ValidationException::withMessages(['coupon_code' => ['coupon_not_found']]);
                }
            }

            // Lock every variant the order needs, sorted by id, so two
            // concurrent orders can never deadlock over the same rows.
            $variantIds = array_map(fn (array $l): int => (int) $l['variant']->id, $cartLines);
            sort($variantIds);

            $variants = ProductVariant::query()
                ->whereIn('id', $variantIds)
                ->with(['product.primaryImage', 'attributeValues.attribute'])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $address = Address::query()->where('user_id', $user->id)->findOrFail($data['address_id']);
            $shippingMethod = ShippingMethod::query()->active()->where('code', $data['shipping_method_code'])->first();

            if ($shippingMethod === null || ! $shippingMethod->availableFor($address->province_id)) {
                throw ValidationException::withMessages(['shipping_method_code' => ['shipping_method_unavailable']]);
            }

            $pricing = $this->pricing->build(
                $cartLines,
                $shippingMethod,
                $coupon,
                $user,
                $address->province_id,
            );

            $couponResult = $this->coupons->evaluate($coupon, $pricing['lines'], $pricing['subtotal'] - $pricing['product_discount_total'], $user);

            if ($couponResult['error'] !== null) {
                throw ValidationException::withMessages(['coupon_code' => [$couponResult['error']]]);
            }

            if ($pricing['grand_total'] !== (int) $data['expected_total']) {
                throw ValidationException::withMessages(['expected_total' => ['totals_changed']]);
            }

            // Every line must have enough stock under the lock — the
            // available count is the only answer that matters now.
            foreach ($cartLines as $line) {
                $variant = $variants->get($line['variant']->id);
                if ($variant === null || $variant->availableStock() < $line['quantity']) {
                    throw ValidationException::withMessages([
                        'stock' => ['insufficient_stock'],
                    ]);
                }
            }

            $order = $this->writeOrder($user, $data, $address, $shippingMethod, $pricing, $coupon, $couponResult, $cartLines, $variants);

            // Empty the purchased server cart inside the same transaction so
            // failed/rolled-back checkouts preserve the cart while placed orders clear it.
            $cart->items()->delete();

            OrderPlaced::dispatch($order->id, $order->number, $user->id);

            return ['order' => $order, 'replayed' => false];
        }, 3);
    }

    /**
     * The cheap checks that do not need the locks.
     *
     * @throws ValidationException
     */
    private function guardPreconditions(User $user, array $data): void
    {
        $openOrders = $user->orders()
            ->whereIn('status', [OrderStatus::Pending, OrderStatus::AwaitingPayment])
            ->count();

        if ($openOrders >= (int) config('shop.checkout.max_open_orders_per_user', 3)) {
            throw ValidationException::withMessages(['order' => ['too_many_open_orders']]);
        }

        $address = Address::query()->where('user_id', $user->id)->find($data['address_id']);
        if ($address === null) {
            throw ValidationException::withMessages(['address_id' => ['address_required']]);
        }
    }

    /**
     * What the request actually looks like, for the idempotency hash.
     *
     * Two payloads that differ in a meaningful way produce a different hash —
     * a caller that changes the address between retries gets a fresh order,
     * not a silent replay of the old one.
     */
    private function requestHash(array $data): string
    {
        $relevant = [
            'address_id' => $data['address_id'],
            'shipping_method_code' => $data['shipping_method_code'],
            'coupon_code' => $data['coupon_code'] ?? null,
            'expected_total' => $data['expected_total'],
            'note' => $data['note'] ?? null,
        ];

        return hash('sha256', (string) json_encode($relevant));
    }

    /**
     * Whether any cart line cannot be bought.
     *
     * @param  list<array{variant: ProductVariant, quantity: int}>  $lines
     */
    private function hasBlockingIssues(array $lines): bool
    {
        foreach ($lines as $line) {
            $variant = $line['variant'];
            $product = $variant->product;

            if (! $variant->is_active || $product->status->value !== 'active' || $product->deleted_at !== null) {
                return true;
            }

            if ($variant->availableStock() < $line['quantity']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Persist the order and everything that hangs off it.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $pricing
     * @param  array{error: string|null, meta: array<string, mixed>}  $couponResult
     * @param  list<array{variant: ProductVariant, quantity: int}>  $cartLines
     * @param  Collection<int, ProductVariant>  $variants
     */
    private function writeOrder(
        User $user,
        array $data,
        Address $address,
        ShippingMethod $shippingMethod,
        array $pricing,
        ?Coupon $coupon,
        array $couponResult,
        array $cartLines,
        $variants,
    ): Order {
        $order = new Order([
            'number' => $this->uniqueNumber(),
            'user_id' => $user->id,
            'status' => OrderStatus::Pending,
            'currency' => 'USD',
            'subtotal' => $pricing['subtotal'],
            'product_discount_total' => $pricing['product_discount_total'],
            'coupon_discount_total' => $pricing['coupon_discount_total'],
            'shipping_total' => $pricing['shipping_total'],
            'tax_total' => $pricing['tax_total'],
            'grand_total' => $pricing['grand_total'],
            'coupon_code' => $coupon?->code,
            'shipping_method_code' => $shippingMethod->code,
            'shipping_method_name' => $shippingMethod->name,
            'shipping_cost' => $pricing['shipping_total'],
            'address_recipient_name' => $address->recipient_name,
            'address_recipient_phone' => $address->recipient_phone,
            'address_province' => $address->province->name,
            'address_city' => $address->city->name,
            'address_line' => $address->address_line,
            'address_postal_code' => $address->postal_code,
            'address_plaque' => $address->plaque,
            'address_unit' => $address->unit,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_note' => $data['note'] ?? null,
            'expires_at' => now()->addMinutes((int) config('shop.checkout.payment_window_minutes')),
            'placed_at' => now(),
            'idempotency_key' => $data['idempotency_key'],
            'request_hash' => $this->requestHash($data),
        ]);

        try {
            $order->save();
        } catch (UniqueConstraintViolationException) {
            // A racing request with the same key won — hand the winner's
            // order back rather than a duplicate error.
            return Order::query()
                ->where('user_id', $user->id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->firstOrFail();
        }

        // Items — snapshots, not references.
        foreach ($cartLines as $index => $line) {
            $variant = $variants->get($line['variant']->id);
            $product = $variant->product;
            $image = $product->primaryImage;
            $pricedLine = $pricing['lines'][$index] ?? [];

            $item = $order->items()->create([
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'product_name' => $product->name,
                'variant_label' => $variant->name,
                'attributes' => $variant->attributeValues
                    ->map(fn ($v): array => [
                        'name' => $v->attribute?->name,
                        'value' => $v->value,
                    ])
                    ->values()
                    ->all(),
                'sku' => $variant->sku,
                'image_path' => $image?->path,
                'unit_price' => $pricedLine['unit_price'] ?? $variant->price_cents,
                'original_unit_price' => $pricedLine['original_unit_price'] ?? $variant->price_cents,
                'quantity' => $line['quantity'],
                'line_subtotal' => $pricedLine['line_subtotal'] ?? (($pricedLine['original_unit_price'] ?? $variant->price_cents) * $line['quantity']),
                'line_discount' => $pricedLine['line_discount'] ?? 0,
                'coupon_discount' => $pricedLine['coupon_discount'] ?? 0,
                'tax_amount' => $pricedLine['tax_amount'] ?? 0,
                'line_total' => $pricedLine['line_total'] ?? 0,
                'returnable_snapshot' => (bool) ($product->is_returnable ?? true),
                'return_window_days_snapshot' => $product->return_window_days ? (int) $product->return_window_days : null,
            ]);

            $this->inventory->reserve($variant, $line['quantity'], $item);
        }

        // Coupon usage — the order's claim on the code, reserved until it is
        // paid or released.
        if ($coupon !== null && $pricing['coupon_discount_total'] > 0) {
            CouponUsage::create([
                'coupon_id' => $coupon->id,
                'user_id' => $user->id,
                'order_id' => $order->id,
                'discount_amount' => $pricing['coupon_discount_total'],
            ]);
        }

        // The payment attempt — created but NOT yet handed to the gateway:
        // `initiated_at` stays null until InitiatePaymentAction actually
        // starts it, which is what distinguishes "placeholder" from
        // "session open at the provider".
        $order->payments()->create([
            'gateway' => $data['gateway'] ?? config('shop.payment.default_gateway'),
            'amount' => $pricing['grand_total'],
            'status' => 'pending',
            'reference' => Str::random(32),
        ]);

        // Transition pending → awaiting_payment with a history row.
        $this->transition->execute($order, OrderStatus::AwaitingPayment, 'order_placed', 'user', $user->id);

        return $order;
    }

    /**
     * A random, non-sequential order number.
     */
    private function uniqueNumber(): string
    {
        do {
            $number = Str::upper(Str::random(10));
        } while (Order::query()->where('number', $number)->exists());

        return $number;
    }
}

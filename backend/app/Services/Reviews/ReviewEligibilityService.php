<?php

namespace App\Services\Reviews;

use App\Models\Orders\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;

/**
 * Whether a user may review a product — the gate the submit form hides
 * behind before it even renders.
 *
 * `eligible_order_statuses` decides what counts as "bought": a pending or
 * cancelled order is not a purchase, a paid-or-later one is. The evidence
 * is an `order_item` for this product — any variant counts, because the
 * review is about the product, not the SKU.
 *
 * `not_purchased` only fires when `require_purchase` is on — with it off,
 * any signed-in user may review but `is_verified_purchase` is false.
 */
final class ReviewEligibilityService
{
    /**
     * @return array{can_review: bool, reason: string, order_id: int|null, my_review: Review|null}
     */
    public function check(?User $user, Product $product): array
    {
        if ($user === null) {
            return ['can_review' => false, 'reason' => 'not_authenticated', 'order_id' => null, 'my_review' => null];
        }

        if ($product->status->value !== 'active' || $product->deleted_at !== null) {
            return ['can_review' => false, 'reason' => 'product_unavailable', 'order_id' => null, 'my_review' => null];
        }

        $myReview = Review::query()
            ->where('product_id', $product->id)
            ->where('user_id', $user->id)
            ->first();

        if ($myReview !== null) {
            return ['can_review' => false, 'reason' => 'already_reviewed', 'order_id' => null, 'my_review' => $myReview];
        }

        if (! config('shop.reviews.require_purchase')) {
            return ['can_review' => true, 'reason' => 'ok', 'order_id' => null, 'my_review' => null];
        }

        $orderId = $this->purchaseEvidence($user, $product);

        if ($orderId === null) {
            return ['can_review' => false, 'reason' => 'not_purchased', 'order_id' => null, 'my_review' => null];
        }

        return ['can_review' => true, 'reason' => 'ok', 'order_id' => $orderId, 'my_review' => null];
    }

    /**
     * The order that proves the purchase — the newest one carrying the
     * product in an eligible status.
     */
    private function purchaseEvidence(User $user, Product $product): ?int
    {
        $statuses = config('shop.reviews.eligible_order_statuses', []);

        return Order::query()
            ->where('user_id', $user->id)
            ->whereIn('status', $statuses)
            ->whereHas('items', function ($q) use ($product): void {
                $q->where('product_id', $product->id);
            })
            ->latest('id')
            ->value('id');
    }
}

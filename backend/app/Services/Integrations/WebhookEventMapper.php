<?php

namespace App\Services\Integrations;

use App\Models\Comment;
use App\Models\Orders\Order;
use App\Models\ProductVariant;
use App\Models\Question;
use App\Models\Review;
use Illuminate\Support\Str;

final class WebhookEventMapper
{
    public const SUPPORTED_EVENTS = [
        'order.placed',
        'order.paid',
        'order.cancelled',
        'order.shipped',
        'order.delivered',
        'order.refunded',
        'payment.failed',
        'inventory.low_stock',
        'review.created',
        'question.created',
        'comment.created',
    ];

    /**
     * Build the standard envelope for an event.
     *
     * @param array<string, mixed> $data
     * @return array{id: string, type: string, version: int, created_at: string, data: array<string, mixed>}
     */
    public static function buildEnvelope(string $eventId, string $type, array $data): array
    {
        return [
            'id' => $eventId,
            'type' => $type,
            'version' => 1,
            'created_at' => now()->toIso8601ZuluString(),
            'data' => $data,
        ];
    }

    /**
     * Map Order domain model into minimized webhook payload.
     *
     * @return array<string, mixed>
     */
    public static function mapOrder(Order $order, bool $includeContact = false): array
    {
        $order->loadMissing(['items.variant.product', 'user']);

        $items = [];
        $rawItems = $order->items ?? collect();
        $totalItemsCount = $rawItems->count();

        foreach ($rawItems->take(20) as $item) {
            $name = $item->product_name ?? $item->product_title ?? $item->variant?->product?->name ?? 'Product';
            $sku = $item->sku ?? $item->variant?->sku ?? '';
            $items[] = [
                'name' => $name,
                'sku' => $sku,
                'quantity' => (int) $item->quantity,
            ];
        }

        $provinceName = $order->address_province ?? $order->shippingAddress?->city?->province?->name;
        $cityName = $order->address_city ?? $order->shippingAddress?->city?->name;

        $data = [
            'number' => $order->number ?? $order->order_number ?? '',
            'status' => (string) ($order->status->value ?? $order->status),
            'totals' => [
                'subtotal' => (int) $order->subtotal,
                'discount_total' => (int) (($order->coupon_discount_total ?? 0) + ($order->product_discount_total ?? 0) + ($order->discount_amount ?? 0)),
                'shipping_total' => (int) ($order->shipping_total ?? $order->shipping_cost ?? $order->shipping_fee ?? 0),
                'grand_total' => (int) $order->grand_total,
            ],
            'items' => $items,
            'province' => $provinceName,
            'city' => $cityName,
            'placed_at' => $order->created_at?->toIso8601ZuluString(),
        ];

        if ($totalItemsCount > 20) {
            $data['more_items_count'] = $totalItemsCount - 20;
        }

        if ($includeContact) {
            $user = $order->user;
            $phone = (string) ($order->address_recipient_phone ?? $order->customer_phone ?? $user?->phone ?? '');
            $maskedPhone = self::maskPhone($phone);
            $displayName = $order->address_recipient_name ?? $order->customer_name ?? $user?->name ?? 'Customer';

            $data['customer'] = [
                'display_name' => $displayName,
                'phone_masked' => $maskedPhone,
            ];
        }

        return $data;
    }

    /**
     * Map Review into minimized webhook payload.
     *
     * @return array<string, mixed>
     */
    public static function mapReview(Review $review): array
    {
        $review->loadMissing('product');

        return [
            'id' => $review->id,
            'product_slug' => $review->product?->slug ?? '',
            'rating' => (int) $review->rating,
            'status' => (string) ($review->status->value ?? $review->status),
            'untrusted' => [
                'text' => self::sanitizeUntrustedText((string) ($review->body ?? $review->comment ?? '')),
            ],
        ];
    }

    /**
     * Map Question into minimized webhook payload.
     *
     * @return array<string, mixed>
     */
    public static function mapQuestion(Question $question): array
    {
        $question->loadMissing('product');

        return [
            'id' => $question->id,
            'product_slug' => $question->product?->slug ?? '',
            'status' => (string) ($question->status->value ?? $question->status),
            'untrusted' => [
                'text' => self::sanitizeUntrustedText((string) $question->body),
            ],
        ];
    }

    /**
     * Map Blog Comment into minimized webhook payload.
     *
     * @return array<string, mixed>
     */
    public static function mapComment(Comment $comment): array
    {
        $comment->loadMissing('post');

        return [
            'id' => $comment->id,
            'post_slug' => $comment->post?->slug ?? '',
            'status' => (string) ($comment->status->value ?? $comment->status),
            'untrusted' => [
                'text' => self::sanitizeUntrustedText((string) $comment->body),
            ],
        ];
    }

    /**
     * Map ProductVariant low stock event into minimized webhook payload.
     *
     * @return array<string, mixed>
     */
    public static function mapLowStock(ProductVariant $variant, int $threshold): array
    {
        $variant->loadMissing('product');

        return [
            'variant_id' => $variant->id,
            'sku' => $variant->sku,
            'product_name' => $variant->product?->title ?? '',
            'product_slug' => $variant->product?->slug ?? '',
            'available_stock' => (int) $variant->stock,
            'threshold' => $threshold,
        ];
    }

    /**
     * Strip control characters and bidirectional overrides, preserving ZWNJ and truncating.
     */
    public static function sanitizeUntrustedText(string $text, int $maxChars = 300): string
    {
        // Remove bidirectional override characters (\u202A - \u202E, \u2066 - \u2069)
        $text = preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text) ?? $text;

        // Remove control characters except standard whitespace and zero-width non-joiner (\u200C)
        $clean = '';
        $len = mb_strlen($text, 'UTF-8');
        for ($i = 0; $i < $len; $i++) {
            $char = mb_substr($text, $i, 1, 'UTF-8');
            $code = mb_ord($char, 'UTF-8');

            if ($code === 0x200C) {
                // Zero-width non-joiner (ZWNJ) is allowed
                $clean .= $char;
            } elseif ($code === 10 || $code === 13 || $code === 9) {
                // \n, \r, \t allowed
                $clean .= $char;
            } elseif ($code >= 32 && $code !== 127) {
                $clean .= $char;
            }
        }

        $clean = trim($clean);
        return mb_substr($clean, 0, $maxChars, 'UTF-8');
    }

    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (strlen($digits) < 4) {
            return '***';
        }

        $last4 = substr($digits, -4);
        return '***' . $last4;
    }
}

<?php

namespace App\Support\Orders;

use App\Models\Orders\Order;
use Illuminate\Support\Collection;

/**
 * The customer-facing timeline — the order's history rows rendered as the
 * steps the customer understands.
 *
 * Not a dump of `order_status_histories`: that table is the audit log, and
 * its rows carry internal notes, actor ids, and meta the customer must never
 * see. This presenter walks the whitelist of codes that make sense to a
 * shopper, in the order they happen, and emits only `{code, reached_at}` —
 * the display labels live on the frontend.
 */
final class OrderTimelinePresenter
{
    /**
     * The transitions a customer sees, in display order.
     *
     * `to_status` is the status the history row moved TO; `note` is the
     * reason written on that row. Only whitelisted notes are exposed, and
     * only as a code — the row's free text never leaves the server.
     */
    private const WHITELIST = [
        'placed' => ['from' => null, 'to' => 'pending'],
        'awaiting_payment' => ['from' => 'pending', 'to' => 'awaiting_payment'],
        'paid' => ['from' => 'awaiting_payment', 'to' => 'paid'],
        'processing' => ['from' => 'paid', 'to' => 'processing'],
        'packed' => ['from' => 'processing', 'to' => 'packed'],
        'shipped' => ['from' => 'packed', 'to' => 'shipped'],
        'delivered' => ['from' => 'shipped', 'to' => 'delivered'],
        'cancelled' => ['from' => 'any', 'to' => 'cancelled'],
        'refunded' => ['from' => 'any', 'to' => 'refunded'],
    ];

    /**
     * @return list<array{code: string, reached_at: string}>
     */
    public static function for(Order $order): array
    {
        $timeline = [];

        foreach ($order->histories as $history) {
            foreach (self::WHITELIST as $code => $edge) {
                if ($history->to_status !== $edge['to']) {
                    continue;
                }

                $step = [
                    'code' => $code,
                    'reached_at' => $history->created_at?->toIso8601String(),
                ];

                // The only detail a terminal step carries is the reason code —
                // 'user_cancelled' vs 'expired', never the free-text note.
                if (in_array($code, ['cancelled', 'refunded'], true) && $history->note) {
                    $step['reason'] = $history->note;
                }

                $timeline[] = $step;
                break;
            }
        }

        // The initial "placed" step is always present — an order exists.
        if (! collect($timeline)->contains(fn (array $s): bool => $s['code'] === 'placed')) {
            array_unshift($timeline, [
                'code' => 'placed',
                'reached_at' => $order->placed_at?->toIso8601String(),
            ]);
        }

        return $timeline;
    }
}

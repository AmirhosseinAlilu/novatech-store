<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Which orders count as "revenue" for the admin dashboard.
 *
 * The dashboard sums `grand_total` over orders whose state is at or past the
 * money-in moment (`paid`) and not one where the money has left (`refunded`).
 * OrderStatus::Refunded has `paid_at` set and would inflate revenue, so the
 * group is the safe list: paid, processing, packed, shipped, delivered,
 * failed is excluded too — a `failed` order may carry a paid_at in the
 * recovery flow, but it is not money the shop keeps.
 */
enum RevenueStatusGroup
{
    /**
     * The statuses counted as recognisable revenue.
     *
     * @return list<\App\Enums\OrderStatus>
     */
    public static function statuses(): array
    {
        return [
            \App\Enums\OrderStatus::Paid,
            \App\Enums\OrderStatus::Processing,
            \App\Enums\OrderStatus::Packed,
            \App\Enums\OrderStatus::Shipped,
            \App\Enums\OrderStatus::Delivered,
        ];
    }
}

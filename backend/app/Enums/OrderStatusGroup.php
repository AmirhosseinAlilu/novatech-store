<?php

namespace App\Enums;

/**
 * The list page's status filter — the customer-facing buckets the raw
 * OrderStatus values collapse into.
 *
 * `all` means no filtering. The others map to exactly the set the customer
 * would mean by the name: "open" is an order the shop is waiting on (unpaid),
 * "processing" is money arrived but still in the warehouse, "shipped" is in
 * transit, "delivered" is complete, "cancelled" covers both user cancel and
 * expired, and "refunded" is money returned.
 */
enum OrderStatusGroup: string
{
    case All = 'all';
    case Open = 'open';
    case Processing = 'processing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /**
     * The OrderStatus values this group stands for. Empty for `all`.
     *
     * @return list<OrderStatus>
     */
    public function statuses(): array
    {
        return match ($this) {
            self::All => [],
            self::Open => [OrderStatus::Pending, OrderStatus::AwaitingPayment],
            self::Processing => [OrderStatus::Paid, OrderStatus::Processing, OrderStatus::Packed],
            self::Shipped => [OrderStatus::Shipped],
            self::Delivered => [OrderStatus::Delivered],
            self::Cancelled => [OrderStatus::Cancelled, OrderStatus::Failed],
            self::Refunded => [OrderStatus::Refunded],
        };
    }
}

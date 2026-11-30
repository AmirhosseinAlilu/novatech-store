<?php

namespace App\Enums;

/**
 * The state machine an order moves through.
 *
 * persisted as a string in `orders.status`, never a native MySQL ENUM, so a
 * new state is a code change rather than a migration — the same rule
 * `UserRole` and `ProductStatus` follow.
 *
 * Phase 9 uses: `pending → awaiting_payment → paid` and
 * `pending|awaiting_payment → cancelled`. `failed`, `processing`, `packed`,
 * `shipped`, `delivered`, `refunded` are declared but unused until their
 * pipeline lands — they are here so the contract is stable when they do.
 */
enum OrderStatus: string
{
    /** Created, payment not yet attempted. */
    case Pending = 'pending';

    /** Payment initiated, waiting for the gateway's answer. */
    case AwaitingPayment = 'awaiting_payment';

    /** Money is in — the order is confirmed. */
    case Paid = 'paid';

    /** Fulfilment in progress. */
    case Processing = 'processing';

    /** Packed, ready to ship. */
    case Packed = 'packed';

    /** In transit. */
    case Shipped = 'shipped';

    /** Delivered to the customer. */
    case Delivered = 'delivered';

    /** Cancelled by the user, the scheduler, or support. */
    case Cancelled = 'cancelled';

    /** Money returned. */
    case Refunded = 'refunded';

    /** Failed for a reason other than cancellation. */
    case Failed = 'failed';

    /**
     * What a status may become, used by TransitionOrderStatusAction.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::AwaitingPayment, self::Cancelled],
            self::AwaitingPayment => [self::Paid, self::Cancelled],
            self::Paid => [self::Processing, self::Cancelled, self::Refunded],
            self::Processing => [self::Packed, self::Cancelled],
            self::Packed => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Delivered, self::Refunded],
            self::Delivered => [self::Refunded],
            // Cancelled -> Paid exists for one reason: a payment that lands
            // after the order's window closed is still real money, and the
            // callback recovers it when the stock can be re-committed
            // (see HandleGatewayCallbackAction). It is the only way out.
            self::Cancelled => [self::Paid],
            self::Refunded, self::Failed => [],
        };
    }

    /**
     * Whether a transition is legal.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /**
     * Display label for the order status.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::AwaitingPayment => 'Awaiting Payment',
            self::Paid => 'Paid',
            self::Processing => 'Processing',
            self::Packed => 'Packed',
            self::Shipped => 'Shipped',
            self::Delivered => 'Delivered',
            self::Cancelled => 'Cancelled',
            self::Refunded => 'Refunded',
            self::Failed => 'Failed',
        };
    }
}

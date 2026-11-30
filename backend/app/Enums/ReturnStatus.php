<?php

namespace App\Enums;

enum ReturnStatus: string
{
    case Draft = 'draft';
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Received = 'received';
    case RefundPending = 'refund_pending';
    case Completed = 'completed';
    case ClosedNoRefund = 'closed_no_refund';

    /**
     * @return list<ReturnStatus>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Requested, self::Cancelled],
            self::Requested => [self::Approved, self::Rejected, self::Cancelled],
            self::Approved => [self::Received, self::Cancelled],
            self::Received => [self::RefundPending, self::ClosedNoRefund],
            self::RefundPending => [self::Completed],
            self::Completed, self::ClosedNoRefund, self::Rejected, self::Cancelled => [],
        };
    }

    public function canTransitionTo(ReturnStatus $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Requested => 'Pending Review',
            self::Approved => 'Approved (Awaiting Return Shipment)',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
            self::Received => 'Received at Warehouse (Pending Inspection)',
            self::RefundPending => 'Refund Pending',
            self::Completed => 'Completed',
            self::ClosedNoRefund => 'Closed Without Refund',
        };
    }

    public function isTerminal(): bool
    {
        return empty($this->allowedTransitions());
    }
}

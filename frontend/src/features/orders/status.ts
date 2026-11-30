/**
 * How an order status presents to the customer — one place, one mapping.
 *
 * `status_label` comes from the API but never trusted as the only signal —
 * the badge is icon + text, not colour alone, and an unknown status falls
 * back to a neutral presentation rather than a crash.
 */
import type { LucideIcon } from 'lucide-react';
import {
  CheckCircle2,
  Clock,
  CreditCard,
  Package,
  PackageCheck,
  PackageX,
  RotateCcw,
  Truck,
  XCircle,
} from 'lucide-react';

export interface StatusPresentation {
  label: string;
  icon: LucideIcon;
  /** Tailwind classes for the badge's background + text. */
  badge: string;
  /** Where the status sits in the linear progress (cancelled/refunded excluded). */
  stepIndex: number;
}

export const STATUS_PRESENTATION = {
  pending: { label: 'Pending', icon: Clock, badge: 'bg-neutral-100 text-neutral-700', stepIndex: 0 },
  awaiting_payment: { label: 'Awaiting Payment', icon: CreditCard, badge: 'bg-warning-100 text-warning-800', stepIndex: 0 },
  paid: { label: 'Paid', icon: CheckCircle2, badge: 'bg-success-100 text-success-800', stepIndex: 1 },
  processing: { label: 'Processing', icon: Package, badge: 'bg-brand-100 text-brand-800', stepIndex: 1 },
  packed: { label: 'Packed', icon: Package, badge: 'bg-brand-100 text-brand-800', stepIndex: 2 },
  shipped: { label: 'Shipped', icon: Truck, badge: 'bg-brand-100 text-brand-800', stepIndex: 3 },
  delivered: { label: 'Delivered', icon: PackageCheck, badge: 'bg-success-100 text-success-800', stepIndex: 4 },
  cancelled: { label: 'Cancelled', icon: XCircle, badge: 'bg-danger-100 text-danger-800', stepIndex: -1 },
  refunded: { label: 'Refunded', icon: RotateCcw, badge: 'bg-neutral-200 text-neutral-700', stepIndex: -1 },
  failed: { label: 'Payment Failed', icon: PackageX, badge: 'bg-danger-100 text-danger-800', stepIndex: -1 },
} satisfies Record<string, StatusPresentation>;

/**
 * The presentation for any status string — an unknown future status gets a
 * neutral badge rather than an exception, so the list still renders.
 */
export function statusPresentation(status: string): StatusPresentation {
  return (
    (STATUS_PRESENTATION as Record<string, StatusPresentation>)[status] ?? {
      label: status,
      icon: Clock,
      badge: 'bg-neutral-100 text-neutral-600',
      stepIndex: -1,
    }
  );
}

/** The ordered steps the timeline walks through, excluding terminal branches. */
export const PROGRESS_STEPS: Array<{ code: string; label: string }> = [
  { code: 'placed', label: 'Order Placed' },
  { code: 'paid', label: 'Paid' },
  { code: 'processing', label: 'Processing' },
  { code: 'packed', label: 'Packed' },
  { code: 'shipped', label: 'Shipped' },
  { code: 'delivered', label: 'Delivered' },
];

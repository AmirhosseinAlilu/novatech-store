import type { CartPayload } from './types';
import type { GuestCartLine } from '@/stores/guestCartStore';

/**
 * Fold a quote into the guest cart — prune what the server says cannot be.
 *
 * The guest's local lines are the customer's claim; the quote is the truth.
 * A line that quotes back with a blocking issue (unavailable, out of stock)
 * is removed from the store so the next read starts from a valid basket,
 * and a quantity the stock cannot cover is clamped to the answer the API
 * returned rather than the quantity the user asked for.
 *
 * The function is pure so it can be tested against a canned quote without a
 * live API — the reconciler is the seam between what the guest *thinks* it
 * has and what the server says it can sell.
 */
export function reconcileGuestCart(lines: GuestCartLine[], quote: CartPayload): GuestCartLine[] {
  const quoted = new Map(
    quote.lines.map((line) => [line.variant_id, line]),
  );

  return lines.map((line) => {
    const server = quoted.get(line.variantId);
    if (!server || server.blocking_issues.some((i) => i.code === 'unavailable' || i.code === 'out_of_stock')) {
      return null;
    }
    if (server.max_quantity !== null && line.quantity > server.max_quantity) {
      return { ...line, quantity: server.max_quantity };
    }
    return line;
  }).filter((line): line is GuestCartLine => line !== null);
}

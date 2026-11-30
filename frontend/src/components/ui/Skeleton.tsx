import { cn } from '@/lib/cn';

/**
 * A skeleton block — the loading placeholder.
 *
 * The shape is the caller's responsibility (a card skeleton looks like a
 * card); this is just the shimmering block. `aria-busy` on the parent says
 * the region is loading.
 */

export function Skeleton({ className }: { className?: string }) {
  return (
    <div
      className={cn('animate-pulse rounded-md bg-neutral-200', className)}
      aria-hidden="true"
    />
  );
}

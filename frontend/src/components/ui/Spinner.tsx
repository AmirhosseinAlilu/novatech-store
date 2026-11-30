import { cn } from '@/lib/cn';

/**
 * A spinner — the "working" indicator.
 *
 * `aria-hidden` because the label next to it is the accessible name; the
 * spinner itself is decoration.
 */

export function Spinner({ className }: { className?: string }) {
  return (
    <span
      className={cn('inline-block size-4 animate-spin rounded-full border-2 border-current border-t-transparent', className)}
      aria-hidden="true"
    />
  );
}

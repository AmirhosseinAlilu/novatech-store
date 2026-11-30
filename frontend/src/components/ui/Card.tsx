import { cn } from '@/lib/cn';
import { forwardRef, type HTMLAttributes } from 'react';

/**
 * A card — the container a product, a panel, a section lives in.
 *
 * `interactive` is for a card that is a link — the card is the hit area, so
 * it gets hover/focus affordances and a `role="link"`. A card that is just a
 * box stays a plain div.
 */

export interface CardProps extends HTMLAttributes<HTMLDivElement> {
  interactive?: boolean;
}

export const Card = forwardRef<HTMLDivElement, CardProps>(
  ({ className, interactive = false, ...props }, ref) => (
    <div
      ref={ref}
      className={cn(
        'rounded-lg border border-neutral-200 bg-white shadow-sm',
        interactive && 'transition-shadow hover:shadow-md focus-visible:ring-2 focus-visible:ring-brand-500',
        className,
      )}
      {...props}
    />
  ),
);
Card.displayName = 'Card';

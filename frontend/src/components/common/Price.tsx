import { cn } from '@/lib/cn';
import { formatPercent, formatPrice } from '@/lib/formatters';

/**
 * A price — the one component that knows how a price is written.
 *
 * Renders the current price prominently, the crossed-out "was" price when a
 * compare-at exists, and the discount percent as a badge. All of it comes from
 * the formatters — the component's only job is deciding which piece shows.
 *
 * The `size` prop scales the whole block so a card price and a detail-page
 * price share the same shape at different weights.
 */

export interface PriceProps {
  price: number | null;
  compareAt?: number | null;
  discountPercent?: number | null;
  size?: 'sm' | 'md' | 'lg' | 'xl';
  className?: string;
}

const sizes = {
  sm: 'text-sm',
  md: 'text-base',
  lg: 'text-lg',
  xl: 'text-2xl',
};

export function Price({ price, compareAt, discountPercent, size = 'md', className }: PriceProps) {
  if (price === null) {
    return <span className={cn('text-neutral-400', sizes[size], className)}>—</span>;
  }

  return (
    <div className={cn('flex flex-wrap items-baseline gap-2', className)}>
      <span className={cn('font-bold text-neutral-900', sizes[size])}>
        {formatPrice(price)}
      </span>

      {compareAt !== null && compareAt !== undefined && compareAt > price && (
        <span className={cn('text-neutral-500 line-through', size === 'xl' ? 'text-base' : 'text-xs')}>
          {formatPrice(compareAt)}
        </span>
      )}

      {discountPercent !== null && discountPercent !== undefined && discountPercent > 0 && (
        <span className={cn(
          'rounded-full bg-danger-100 px-2 py-0.5 text-xs font-medium text-danger-700',
          size === 'xl' && 'text-sm',
        )}>
          {formatPercent(discountPercent)} OFF
        </span>
      )}
    </div>
  );
}

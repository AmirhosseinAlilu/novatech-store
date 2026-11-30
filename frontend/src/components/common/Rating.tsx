import { Star, StarHalf } from 'lucide-react';
import { cn } from '@/lib/cn';
import { formatNumber } from '@/lib/formatters';

/**
 * Star rating — a visual average with a text alternative.
 *
 * Renders filled/half/empty stars for the score and the count in parentheses.
 * The stars are decorative — the `<span>` they sit in carries a real
 * `aria-label` with the number so a screen reader hears "4.5 out of 5", not
 * "three filled stars and two empty".
 */

export interface RatingProps {
  average: number | null;
  count?: number | null;
  size?: 'sm' | 'md' | 'lg';
  className?: string;
}

const sizes = {
  sm: 'size-3',
  md: 'size-4',
  lg: 'size-5',
};

export function Rating({ average, count, size = 'md', className }: RatingProps) {
  if (average === null || average === undefined) {
    return <span className={cn('text-sm text-neutral-400', className)}>—</span>;
  }

  const rounded = Math.round(average * 2) / 2;
  const fullStars = Math.floor(rounded);
  const hasHalf = rounded % 1 !== 0;
  const emptyStars = 5 - fullStars - (hasHalf ? 1 : 0);

  return (
    <span
      className={cn('inline-flex items-center gap-1', className)}
      role="img"
      aria-label={`${formatNumber(average)} out of 5`}
    >
      <span className="sr-only">{formatNumber(average)} out of 5</span>
      {Array.from({ length: fullStars }, (_, i) => (
        <Star key={`full-${i}`} className={cn('fill-warning-500 text-warning-500', sizes[size])} aria-hidden="true" />
      ))}
      {hasHalf && (
        <StarHalf className={cn('fill-warning-500 text-warning-500', sizes[size])} aria-hidden="true" />
      )}
      {Array.from({ length: emptyStars }, (_, i) => (
        <Star key={`empty-${i}`} className={cn('text-neutral-300', sizes[size])} aria-hidden="true" />
      ))}
      {count !== undefined && count !== null && (
        <span className="text-xs text-neutral-500">({formatNumber(count)})</span>
      )}
    </span>
  );
}

import { useId, useRef } from 'react';
import { Star } from 'lucide-react';
import { cn } from '@/lib/cn';
import { formatNumber } from '@/lib/formatters';

/**
 * An accessible five-star input — the review form's rating control.
 *
 * A real radiogroup with real radio inputs, so a keyboard user arrows
 * through the stars the way they expect, and the value is a real form
 * field, not a hidden state. Focus is visible; the stars are decorative
 * on top of the radios, not the control itself.
 */
export function StarInput({
  value,
  onChange,
  disabled,
}: {
  value: number;
  onChange: (rating: number) => void;
  disabled?: boolean;
}) {
  const groupId = useId();
  const inputRefs = useRef<Array<HTMLInputElement | null>>([]);

  const labelFor = (rating: number) => `${rating} ${rating === 1 ? 'star' : 'stars'}`;

  return (
    <div
      role="radiogroup"
      aria-label="Rating"
      className="flex items-center gap-1"
      dir="ltr"
    >
      {[1, 2, 3, 4, 5].map((rating) => {
        const active = rating <= value;
        return (
          <label
            key={rating}
            className={cn(
              'cursor-pointer p-0.5 transition-transform',
              active ? 'text-warning-500' : 'text-neutral-300',
              disabled && 'cursor-not-allowed opacity-50',
            )}
          >
            <input
              ref={(el) => { inputRefs.current[rating - 1] = el; }}
              type="radio"
              name={groupId}
              value={rating}
              checked={value === rating}
              disabled={disabled}
              onChange={() => onChange(rating)}
              className="sr-only"
              aria-label={labelFor(rating)}
              onKeyDown={(e) => {
                if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
                  e.preventDefault();
                  const next = Math.min(5, rating + 1);
                  inputRefs.current[next - 1]?.focus();
                  onChange(next);
                } else if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
                  e.preventDefault();
                  const prev = Math.max(1, rating - 1);
                  inputRefs.current[prev - 1]?.focus();
                  onChange(prev);
                }
              }}
            />
            <Star
              className={cn('size-8 transition-colors', active && 'fill-warning-500')}
              aria-hidden="true"
            />
          </label>
        );
      })}
      <span className="sr-only" aria-live="polite">
        {formatNumber(value)} out of 5 stars
      </span>
    </div>
  );
}

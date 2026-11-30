import { forwardRef, type InputHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';

/**
 * A text input — the field's chrome, not its logic.
 *
 * The label and error wiring live on FormField; this is just the input box.
 * `dir="ltr"` is opt-in for fields whose content is naturally left-to-right
 * (emails, SKUs) so the caret starts where the user expects.
 */

export interface InputProps extends InputHTMLAttributes<HTMLInputElement> {
  invalid?: boolean;
  ltr?: boolean;
}

export const Input = forwardRef<HTMLInputElement, InputProps>(
  ({ className, invalid = false, ltr = false, ...props }, ref) => (
    <input
      ref={ref}
      dir={ltr ? 'ltr' : undefined}
      className={cn(
        'flex h-10 w-full rounded-md border bg-white px-3 text-sm transition-colors',
        'placeholder:text-neutral-400',
        'disabled:cursor-not-allowed disabled:bg-neutral-100 disabled:opacity-70',
        'file:border-0 file:bg-transparent file:text-sm file:font-medium',
        invalid
          ? 'border-danger-500 focus-visible:ring-danger-500'
          : 'border-neutral-300 focus-visible:ring-brand-500',
        className,
      )}
      aria-invalid={invalid || undefined}
      {...props}
    />
  ),
);
Input.displayName = 'Input';

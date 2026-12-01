import { forwardRef, type ButtonHTMLAttributes } from 'react';
import { Link } from 'react-router';
import { cn } from '@/lib/cn';

/**
 * The button — the one interactive element the design system ships.
 *
 * Variants: primary (the brand colour), secondary (outlined), ghost (no fill),
 * danger (destructive). Sizes: sm, md (default), lg. `loading` swaps the label
 * for a spinner and disables the button so a double-submit is impossible.
 *
 * `asChild` is deliberately absent — a button that renders a link is a link,
 * not a button, and the two are styled by LinkButton instead of a prop that
 * changes what element comes out.
 */

export type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger';
export type ButtonSize = 'sm' | 'md' | 'lg';

const variants: Record<ButtonVariant, string> = {
  primary: 'bg-brand-600 text-white hover:bg-brand-700 focus-visible:ring-brand-500',
  secondary: 'border border-brand-300 bg-transparent text-brand-700 hover:bg-brand-50 focus-visible:ring-brand-500',
  ghost: 'bg-transparent text-neutral-700 hover:bg-neutral-100 focus-visible:ring-neutral-500',
  danger: 'bg-danger-600 text-white hover:bg-danger-700 focus-visible:ring-danger-500',
};

const sizes: Record<ButtonSize, string> = {
  sm: 'h-8 px-3 text-sm',
  md: 'h-10 px-4 text-base',
  lg: 'h-12 px-6 text-lg',
};

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  variant?: ButtonVariant;
  size?: ButtonSize;
  loading?: boolean;
  fullWidth?: boolean;
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(
  ({ className, variant = 'primary', size = 'md', loading = false, fullWidth = false, disabled, children, ...props }, ref) => (
    <button
      ref={ref}
      className={cn(
        'inline-flex items-center justify-center gap-2 rounded-md font-medium transition-colors',
        'disabled:cursor-not-allowed disabled:opacity-60',
        variants[variant],
        sizes[size],
        fullWidth && 'w-full',
        className,
      )}
      disabled={disabled || loading}
      {...props}
    >
      {loading && (
        <span
          className="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
          aria-hidden="true"
        />
      )}
      <span className={cn('inline-flex items-center justify-center gap-2', loading && 'opacity-70')}>
        {children}
      </span>
    </button>
  ),
);
Button.displayName = 'Button';

/**
 * A button that renders a link — when the action is navigation, not mutation.
 */
export interface LinkButtonProps extends React.AnchorHTMLAttributes<HTMLAnchorElement> {
  variant?: ButtonVariant;
  size?: ButtonSize;
  fullWidth?: boolean;
  to: string;
}

export const LinkButton = forwardRef<HTMLAnchorElement, LinkButtonProps>(
  ({ className, variant = 'primary', size = 'md', fullWidth = false, children, to, ...props }, ref) => (
    <Link
      ref={ref}
      to={to}
      className={cn(
        'inline-flex items-center justify-center gap-2 rounded-md font-medium transition-colors',
        variants[variant],
        sizes[size],
        fullWidth && 'w-full',
        className,
      )}
      {...props}
    >
      {children}
    </Link>
  ),
);
LinkButton.displayName = 'LinkButton';

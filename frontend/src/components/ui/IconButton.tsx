import { forwardRef, type ButtonHTMLAttributes } from 'react';
import { cn } from '@/lib/cn';
import type { LucideIcon } from 'lucide-react';

/**
 * An icon-only button — the hamburger, the close X, the cart.
 *
 * `aria-label` is required because there is no visible label. The icon is
 * sized for the button so a 24px icon does not overflow a 36px hit area.
 */

export interface IconButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  icon: LucideIcon;
  label: string;
  variant?: 'ghost' | 'primary' | 'secondary' | 'danger';
  size?: 'sm' | 'md' | 'lg';
}

const variantClasses = {
  ghost: 'text-neutral-600 hover:bg-neutral-100',
  primary: 'bg-brand-600 text-white hover:bg-brand-700',
  secondary: 'border border-neutral-300 text-neutral-700 hover:bg-neutral-50',
  danger: 'text-danger-600 hover:bg-danger-50',
};

const sizeClasses = {
  sm: 'size-8',
  md: 'size-10',
  lg: 'size-12',
};

const iconSizes = {
  sm: 'size-4',
  md: 'size-5',
  lg: 'size-6',
};

export const IconButton = forwardRef<HTMLButtonElement, IconButtonProps>(
  ({ className, icon: Icon, label, variant = 'ghost', size = 'md', ...props }, ref) => (
    <button
      ref={ref}
      aria-label={label}
      className={cn(
        'inline-flex items-center justify-center rounded-md transition-colors',
        'disabled:cursor-not-allowed disabled:opacity-50',
        variantClasses[variant],
        sizeClasses[size],
        className,
      )}
      {...props}
    >
      <Icon className={iconSizes[size]} aria-hidden="true" />
    </button>
  ),
);
IconButton.displayName = 'IconButton';

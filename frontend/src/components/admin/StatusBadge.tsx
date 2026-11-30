import { type ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { Badge, type BadgeVariant } from '@/components/ui/Badge';

/**
 * A status pill — text + icon, never colour alone.
 *
 * `variant` maps to the design system's Badge palette; `icon` is a small
 * lucide glyph the caller picks per status. The label is always clear,
 * human-readable text — a colour-blind moderator reads the word, not the hue.
 */

export interface StatusBadgeProps {
  label: string;
  variant?: BadgeVariant;
  icon?: ReactNode;
  className?: string;
}

export function StatusBadge({ label, variant = 'neutral', icon, className }: StatusBadgeProps) {
  return (
    <Badge variant={variant} className={cn('inline-flex items-center gap-1', className)}>
      {icon}
      {label}
    </Badge>
  );
}

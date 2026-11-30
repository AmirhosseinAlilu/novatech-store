import { type ReactNode } from 'react';
import { cn } from '@/lib/cn';

/**
 * Visually hidden, screen-reader present.
 *
 * For the accessible name of an icon-only button or the context a visual
 * layout makes obvious — a "next page" arrow is self-evident to a sighted
 * user and meaningless to a screen reader without a label.
 */
export function VisuallyHidden({ children, className }: { children: ReactNode; className?: string }) {
  return <span className={cn('sr-only', className)}>{children}</span>;
}

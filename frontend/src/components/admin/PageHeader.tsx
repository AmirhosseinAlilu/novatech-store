import { type ReactNode } from 'react';
import { cn } from '@/lib/cn';

/**
 * The page header — title, optional subtitle, and the action row.
 *
 * Every admin page starts with this so the heading hierarchy stays
 * consistent (one `h1` per page) and the primary action always sits in the
 * same place, on the far edge.
 */

export interface PageHeaderProps {
  title: string;
  subtitle?: string;
  actions?: ReactNode;
  className?: string;
}

export function PageHeader({ title, subtitle, actions, className }: PageHeaderProps) {
  return (
    <div className={cn('mb-6 flex flex-wrap items-start justify-between gap-3', className)}>
      <div>
        <h1 className="text-xl font-bold text-neutral-900">{title}</h1>
        {subtitle && <p className="mt-1 text-sm text-neutral-500">{subtitle}</p>}
      </div>
      {actions && <div className="flex items-center gap-2">{actions}</div>}
    </div>
  );
}

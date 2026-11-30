import { type ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { PackageOpen } from 'lucide-react';

/**
 * The empty state — what a page shows when it has nothing to say.
 *
 * A real message, not a blank space: an icon, a headline, a line of context,
 * and an optional action for "what now". The storefront's empty listings,
 * empty cart, and empty search results all render through this so a user
 * always knows the page answered, even when the answer is "nothing here".
 */

export interface EmptyStateProps {
  title: string;
  description?: string;
  icon?: ReactNode;
  action?: ReactNode;
  className?: string;
}

export function EmptyState({ title, description, icon, action, className }: EmptyStateProps) {
  return (
    <div className={cn('flex flex-col items-center justify-center gap-4 py-16 text-center', className)}>
      <div className="text-neutral-300">
        {icon ?? <PackageOpen className="size-16" aria-hidden="true" />}
      </div>
      <div>
        <h2 className="text-lg font-semibold text-neutral-700">{title}</h2>
        {description && <p className="mt-1 text-sm text-neutral-500">{description}</p>}
      </div>
      {action}
    </div>
  );
}

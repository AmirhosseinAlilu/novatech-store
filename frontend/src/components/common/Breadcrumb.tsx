import { ChevronRight } from 'lucide-react';
import { Link } from 'react-router';
import { cn } from '@/lib/cn';

/**
 * Breadcrumbs — the trail back to where the customer started.
 *
 * A `<nav>` with an `aria-label`, an ordered list, and separators that are
 * decorative rather than content. The last item is the current page and is
 * not a link — clicking it would take the user nowhere new.
 */

export interface BreadcrumbItem {
  label: string;
  href?: string;
}

export interface BreadcrumbProps {
  items: BreadcrumbItem[];
  className?: string;
}

export function Breadcrumb({ items, className }: BreadcrumbProps) {
  if (items.length === 0) {
    return null;
  }

  return (
    <nav aria-label="Breadcrumb" className={cn('text-sm text-neutral-500', className)}>
      <ol className="flex items-center gap-1">
        {items.map((item, index) => {
          const isLast = index === items.length - 1;
          return (
            <li key={index} className="flex items-center gap-1">
              {index > 0 && (
                <ChevronRight className="size-4 text-neutral-300 rtl:-scale-x-100" aria-hidden="true" />
              )}
              {isLast ? (
                <span aria-current="page" className="font-medium text-neutral-700">
                  {item.label}
                </span>
              ) : item.href ? (
                <Link to={item.href} className="transition-colors hover:text-brand-600">
                  {item.label}
                </Link>
              ) : (
                <span>{item.label}</span>
              )}
            </li>
          );
        })}
      </ol>
    </nav>
  );
}

import { cn } from '@/lib/cn';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Link, useSearchParams } from 'react-router';
import { formatNumber } from '@/lib/formatters';

/**
 * The pager — URL-driven, so a page is shareable and backable.
 *
 * The current page is read from `?page=`, never kept in state, so the URL is
 * always the truth and the browser's back button does the right thing.
 * Neighbours are rendered as links — a page is navigation, not a mutation —
 * and the current one is marked `aria-current="page"`.
 *
 * The ellipsis keeps the strip short: 1 … 3 4 5 … 20 for page 4 of 20.
 */

export interface PaginationProps {
  currentPage: number;
  lastPage: number;
  className?: string;
}

export function Pagination({ currentPage, lastPage, className }: PaginationProps) {
  const [searchParams] = useSearchParams();

  if (lastPage <= 1) {
    return null;
  }

  const pageUrl = (page: number) => {
    const params = new URLSearchParams(searchParams);
    if (page === 1) {
      params.delete('page');
    } else {
      params.set('page', String(page));
    }
    const qs = params.toString();
    return qs ? `?${qs}` : '';
  };

  // Pages to show: 1, last, current, and up to one neighbour either side.
  const pages: (number | 'ellipsis')[] = [];
  const add = (p: number | 'ellipsis') => pages.push(p);
  add(1);
  if (currentPage - 1 > 2) add('ellipsis');
  for (let p = Math.max(2, currentPage - 1); p <= Math.min(lastPage - 1, currentPage + 1); p++) {
    add(p);
  }
  if (currentPage + 1 < lastPage - 1) add('ellipsis');
  if (lastPage > 1) add(lastPage);

  return (
    <nav aria-label="Pagination" className={cn('flex items-center justify-center gap-1', className)}>
      <Link
        to={pageUrl(currentPage - 1)}
        aria-disabled={currentPage <= 1}
        aria-label="Previous page"
        className={cn(
          'inline-flex items-center gap-1 rounded-md px-3 py-2 text-sm transition-colors',
          currentPage <= 1
            ? 'pointer-events-none text-neutral-300'
            : 'text-neutral-700 hover:bg-neutral-100',
        )}
      >
        <ChevronLeft className="size-4 rtl:-scale-x-100" aria-hidden="true" />
        <span className="hidden sm:inline">Previous</span>
      </Link>

      {pages.map((page, i) =>
        page === 'ellipsis' ? (
          <span key={`ellipsis-${i}`} className="px-2 text-neutral-400" aria-hidden="true">
            …
          </span>
        ) : (
          <Link
            key={page}
            to={pageUrl(page)}
            aria-current={page === currentPage ? 'page' : undefined}
            className={cn(
              'inline-flex h-9 min-w-9 items-center justify-center rounded-md px-3 text-sm transition-colors',
              page === currentPage
                ? 'bg-brand-600 text-white'
                : 'text-neutral-700 hover:bg-neutral-100',
            )}
          >
            {formatNumber(page)}
          </Link>
        ),
      )}

      <Link
        to={pageUrl(currentPage + 1)}
        aria-disabled={currentPage >= lastPage}
        aria-label="Next page"
        className={cn(
          'inline-flex items-center gap-1 rounded-md px-3 py-2 text-sm transition-colors',
          currentPage >= lastPage
            ? 'pointer-events-none text-neutral-300'
            : 'text-neutral-700 hover:bg-neutral-100',
        )}
      >
        <span className="hidden sm:inline">Next</span>
        <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden="true" />
      </Link>
    </nav>
  );
}

import { type ReactNode, useMemo } from 'react';
import { useSearchParams } from 'react-router';
import { cn } from '@/lib/cn';
import { Spinner } from '@/components/ui/Spinner';
import { Pagination } from '@/components/common/Pagination';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';

/**
 * The admin data table — URL-driven sorting, selection, pagination and the
 * three honest states (loading / error / empty) every admin list shares.
 *
 * Sorting lives in `?sort=` so a sorted view is a shareable link; selection
 * is component state because "rows selected on this page" is ephemeral.
 * The header is sticky so a long list never loses its columns, and
 * `aria-sort` tells assistive tech which column owns the order.
 */

export interface DataTableColumn<T> {
  /** Unique key — also the URL sort field when `sortable`. */
  key: string;
  /** Header label. */
  header: string;
  /** Cell renderer. */
  cell: (row: T) => ReactNode;
  /** Whether clicking the header toggles `?sort=` on this column. */
  sortable?: boolean;
  /** Extra classes on the <th> (e.g. text-align). */
  className?: string;
}

export interface DataTableProps<T> {
  columns: DataTableColumn<T>[];
  rows: T[];
  /** Row key extractor. */
  rowKey: (row: T) => string | number;
  isLoading?: boolean;
  error?: Error | null;
  onRetry?: () => void;
  emptyTitle?: string;
  emptyDescription?: string;
  /** Pagination meta — hides the pager when absent or last_page <= 1. */
  meta?: { current_page: number; last_page: number; total: number };
  /** Bulk selection — when set, a checkbox column and a bulk bar appear. */
  selected?: Set<string | number>;
  onSelectionChange?: (next: Set<string | number>) => void;
  /** Renders inside the bulk bar when items are selected. */
  bulkActions?: (selected: Set<string | number>) => ReactNode;
  /** Row-level actions column (last). Rendered per row. */
  rowActions?: (row: T) => ReactNode;
}

export function DataTable<T>({
  columns,
  rows,
  rowKey,
  isLoading = false,
  error,
  onRetry,
  emptyTitle = 'No items found',
  emptyDescription = 'Adjust filters or add a new item.',
  meta,
  selected,
  onSelectionChange,
  bulkActions,
  rowActions,
}: DataTableProps<T>) {
  const [searchParams, setSearchParams] = useSearchParams();
  const sort = searchParams.get('sort') ?? '';

  const hasSelection = selected !== undefined && onSelectionChange !== undefined;
  const allKeys = useMemo(() => rows.map(rowKey), [rows, rowKey]);
  const allSelected = hasSelection && allKeys.length > 0 && allKeys.every((k) => selected.has(k));

  const toggleSort = (key: string) => {
    const next = new URLSearchParams(searchParams);
    const current = next.get('sort') ?? '';
    if (current === key) {
      next.set('sort', `-${key}`);
    } else if (current === `-${key}`) {
      next.delete('sort');
    } else {
      next.set('sort', key);
    }
    next.delete('page');
    setSearchParams(next);
  };

  const toggleAll = () => {
    if (!hasSelection) return;
    if (allSelected) {
      const next = new Set(selected);
      allKeys.forEach((k) => next.delete(k));
      onSelectionChange(next);
    } else {
      const next = new Set(selected);
      allKeys.forEach((k) => next.add(k));
      onSelectionChange(next);
    }
  };

  const toggleRow = (key: string | number) => {
    if (!hasSelection) return;
    const next = new Set(selected);
    if (next.has(key)) next.delete(key);
    else next.add(key);
    onSelectionChange(next);
  };

  const sortDir = (key: string): 'ascending' | 'descending' | 'none' => {
    if (sort === key) return 'ascending';
    if (sort === `-${key}`) return 'descending';
    return 'none';
  };

  if (error) {
    return <ErrorState onRetry={onRetry} />;
  }

  return (
    <div className="flex flex-col gap-3">
      {/* Bulk bar — only when something is selected. */}
      {hasSelection && selected.size > 0 && bulkActions && (
        <div className="flex items-center gap-3 rounded-md border border-brand-200 bg-brand-50 px-4 py-2 text-sm">
          <span className="font-medium text-brand-800">{selected.size} selected</span>
          {bulkActions(selected)}
        </div>
      )}

      <div className="overflow-x-auto rounded-lg border border-neutral-200 bg-white">
        <table className="w-full min-w-[640px] border-collapse text-sm">
          <thead className="sticky top-0 z-10 bg-neutral-50">
            <tr>
              {hasSelection && (
                <th scope="col" className="w-10 px-3 py-2.5">
                  <input
                    type="checkbox"
                    checked={allSelected}
                    onChange={toggleAll}
                    aria-label="Select all items on this page"
                    className="size-4 rounded border-neutral-300 accent-brand-600"
                  />
                </th>
              )}
              {columns.map((col) => {
                const dir = sortDir(col.key);
                return (
                  <th
                    key={col.key}
                    scope="col"
                    aria-sort={col.sortable ? dir : undefined}
                    className={cn(
                      'px-3 py-2.5 text-start font-medium text-neutral-600',
                      col.className,
                    )}
                  >
                    {col.sortable ? (
                      <button
                        type="button"
                        onClick={() => toggleSort(col.key)}
                        className="inline-flex items-center gap-1 transition-colors hover:text-neutral-900"
                      >
                        {col.header}
                        <span aria-hidden="true" className="text-[10px]">
                          {dir === 'ascending' ? '▲' : dir === 'descending' ? '▼' : ''}
                        </span>
                      </button>
                    ) : (
                      col.header
                    )}
                  </th>
                );
              })}
              {rowActions && <th scope="col" className="px-3 py-2.5 text-start font-medium text-neutral-600">Actions</th>}
            </tr>
          </thead>
          <tbody>
            {isLoading ? (
              Array.from({ length: 5 }).map((_, i) => (
                <tr key={`skeleton-${i}`} className="border-t border-neutral-100">
                  <td colSpan={columns.length + (hasSelection ? 1 : 0) + (rowActions ? 1 : 0)} className="px-3 py-3">
                    <div className="h-4 w-full animate-pulse rounded bg-neutral-100" />
                  </td>
                </tr>
              ))
            ) : rows.length === 0 ? (
              <tr>
                <td colSpan={columns.length + (hasSelection ? 1 : 0) + (rowActions ? 1 : 0)}>
                  <EmptyState title={emptyTitle} description={emptyDescription} className="py-12" />
                </td>
              </tr>
            ) : (
              rows.map((row) => {
                const key = rowKey(row);
                return (
                  <tr key={key} className="border-t border-neutral-100 transition-colors hover:bg-neutral-50">
                    {hasSelection && (
                      <td className="px-3 py-2.5">
                        <input
                          type="checkbox"
                          checked={selected.has(key)}
                          onChange={() => toggleRow(key)}
                          aria-label={`Select row ${key}`}
                          className="size-4 rounded border-neutral-300 accent-brand-600"
                        />
                      </td>
                    )}
                    {columns.map((col) => (
                      <td key={col.key} className={cn('px-3 py-2.5 align-middle text-neutral-800', col.className)}>
                        {col.cell(row)}
                      </td>
                    ))}
                    {rowActions && <td className="px-3 py-2.5 align-middle">{rowActions(row)}</td>}
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>

      {isLoading && (
        <div className="flex items-center gap-2 text-sm text-neutral-500" role="status">
          <Spinner className="size-4" /> Loading…
        </div>
      )}

      {meta && <Pagination currentPage={meta.current_page} lastPage={meta.last_page} />}
    </div>
  );
}

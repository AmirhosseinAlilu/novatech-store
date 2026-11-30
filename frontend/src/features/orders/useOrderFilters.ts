import { useSearchParams } from 'react-router';
import { z } from 'zod';
import type { OrderStatusGroup } from './types';

const GROUPS = ['all', 'open', 'processing', 'shipped', 'delivered', 'cancelled', 'refunded'] as const;
const groupsSchema = z.enum(GROUPS);
const schema = z.object({
  status: groupsSchema.catch('all'),
  q: z.string().trim().max(20).catch(''),
  page: z.coerce.number().int().min(1).catch(1),
});

export interface OrderFilters {
  status: OrderStatusGroup;
  q: string;
  page: number;
}

export function useOrderFilters(): {
  filters: OrderFilters;
  setFilter: (next: Partial<OrderFilters>) => void;
} {
  const [searchParams, setSearchParams] = useSearchParams();

  const parsed = schema.safeParse({
    status: searchParams.get('status') ?? 'all',
    q: searchParams.get('q') ?? '',
    page: searchParams.get('page') ?? '1',
  });

  const filters: OrderFilters = parsed.success
    ? (parsed.data as OrderFilters)
    : { status: 'all', q: '', page: 1 };

  const setFilter = (next: Partial<OrderFilters>) => {
    const merged = { ...filters, ...next };
    if (next.status !== undefined || next.q !== undefined) {
      merged.page = 1;
    }

    const params = new URLSearchParams();
    if (merged.status !== 'all') params.set('status', merged.status);
    if (merged.q) params.set('q', merged.q);
    if (merged.page > 1) params.set('page', String(merged.page));
    setSearchParams(params);
  };

  return { filters, setFilter };
}

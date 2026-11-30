import { useCallback, useMemo } from 'react';
import { useSearchParams } from 'react-router';
import { z } from 'zod';

import { formatPrice } from '@/lib/formatters';

/**
 * The listing's filter state — URL is the single source of truth.
 *
 * A filter the URL does not carry does not exist. That is the whole contract:
 * sharing the link shares the state, the back button undoes a filter, and a
 * refresh lands on the same grid rather than a default.
 *
 * The Zod schema parses numeric URL params safely and normalizes any pasted
 * non-ASCII numerals to ASCII digits.
 */

const normalizeDigits = (s: string): string =>
  s
    .replace(/[۰-۹]/g, (d) => String(d.charCodeAt(0) - 0x06f0))
    .replace(/[٠-٩]/g, (d) => String(d.charCodeAt(0) - 0x0660));

const intParam = (min: number, max: number) =>
  z
    .union([z.string(), z.number()])
    .transform((v) => {
      const s = typeof v === 'number' ? String(v) : normalizeDigits(v);
      const n = Number.parseInt(s, 10);
      return Number.isFinite(n) && n >= min && n <= max ? n : null;
    })
    .nullable()
    .optional();

const schema = z.object({
  q: z.string().min(2).max(100).optional(),
  category: z.string().optional(),
  brand: z.string().optional(),
  price_min: intParam(0, Number.MAX_SAFE_INTEGER),
  price_max: intParam(0, Number.MAX_SAFE_INTEGER),
  min_discount: intParam(1, 99),
  min_rating: intParam(1, 5),
  in_stock: z
    .union([z.string(), z.number(), z.boolean()])
    .transform((v) => {
      if (typeof v === 'boolean') return v;
      return v === '1' || v === 'true' ? true : v === '0' || v === 'false' ? false : null;
    })
    .nullable()
    .optional(),
  sort: z
    .enum(['newest', 'price_asc', 'price_desc', 'popular', 'best_rated', 'biggest_discount', 'relevance'])
    .optional(),
  page: z
    .union([z.string(), z.number()])
    .transform((v) => {
      const n = Number.parseInt(String(v), 10);
      return n >= 1 ? n : 1;
    })
    .catch(1)
    .default(1),
  per_page: intParam(1, 48),
});

export type ProductFilters = z.infer<typeof schema> & {
  attr: Record<string, string[]>;
};

export interface ActiveChip {
  key: string;
  label: string;
  onRemove: () => void;
}

const ATTR_PREFIX = 'attr[';

function parseSearchParams(searchParams: URLSearchParams): ProductFilters {
  const raw: Record<string, unknown> = {};
  const attr: Record<string, string[]> = {};

  for (const [key, value] of searchParams.entries()) {
    if (key.startsWith(ATTR_PREFIX) && key.endsWith(']')) {
      const slug = key.slice(ATTR_PREFIX.length, -1);
      if (slug && value) {
        attr[slug] = value.split(',').filter(Boolean);
      }
      continue;
    }
    raw[key] = value;
  }

  const parsed = schema.safeParse(raw);
  if (!parsed.success) {
    return { attr } as ProductFilters;
  }

  return { ...parsed.data, attr } as ProductFilters;
}

/**
 * The listing's filter state — the URL is the state.
 */
export function useProductFilters() {
  const [searchParams, setSearchParams] = useSearchParams();

  const filters = useMemo(() => parseSearchParams(searchParams), [searchParams]);

  const setParams = useCallback(
    (updates: Record<string, string | number | undefined | null>, resetPage = true) => {
      const next = new URLSearchParams(searchParams);

      for (const [key, value] of Object.entries(updates)) {
        if (value === undefined || value === null || value === '') {
          next.delete(key);
        } else {
          next.set(key, String(value));
        }
      }

      if (resetPage) {
        next.delete('page');
      }

      setSearchParams(next);
    },
    [searchParams, setSearchParams],
  );

  const setFilter = useCallback(
    (key: string, value: string | number | null) => {
      setParams({ [key]: value });
    },
    [setParams],
  );

  const toggleAttrValue = useCallback(
    (axisSlug: string, valueSlug: string) => {
      const current = filters.attr[axisSlug] ?? [];
      const next = current.includes(valueSlug)
        ? current.filter((v) => v !== valueSlug)
        : [...current, valueSlug];

      setParams({ [`attr[${axisSlug}]`]: next.length > 0 ? next.join(',') : null });
    },
    [filters.attr, setParams],
  );

  const clearAll = useCallback(() => {
    setSearchParams(new URLSearchParams());
  }, [setSearchParams]);

  const activeChips = useMemo((): ActiveChip[] => {
    const chips: ActiveChip[] = [];

    if (filters.category) {
      chips.push({ key: 'category', label: 'Category', onRemove: () => setFilter('category', null) });
    }
    if (filters.brand) {
      chips.push({ key: 'brand', label: 'Brand', onRemove: () => setFilter('brand', null) });
    }
    if (filters.price_min != null) {
      chips.push({
        key: 'price_min',
        label: `Min ${formatPrice(filters.price_min)}`,
        onRemove: () => setFilter('price_min', null),
      });
    }
    if (filters.price_max != null) {
      chips.push({
        key: 'price_max',
        label: `Max ${formatPrice(filters.price_max)}`,
        onRemove: () => setFilter('price_max', null),
      });
    }
    if (filters.min_discount) {
      chips.push({ key: 'min_discount', label: 'Discount', onRemove: () => setFilter('min_discount', null) });
    }
    if (filters.min_rating) {
      chips.push({ key: 'min_rating', label: `${filters.min_rating}+ Stars`, onRemove: () => setFilter('min_rating', null) });
    }
    if (filters.in_stock != null) {
      chips.push({
        key: 'in_stock',
        label: filters.in_stock ? 'In Stock' : 'Out of Stock',
        onRemove: () => setFilter('in_stock', null),
      });
    }

    for (const [axis, values] of Object.entries(filters.attr)) {
      for (const value of values) {
        chips.push({
          key: `${axis}:${value}`,
          label: `${axis}: ${value}`,
          onRemove: () => toggleAttrValue(axis, value),
        });
      }
    }

    return chips;
  }, [filters, setFilter, toggleAttrValue]);

  const queryParams = useMemo(() => {
    const { attr, ...rest } = filters;
    const out: Record<string, unknown> = { ...rest };
    if (Object.keys(attr).length > 0) {
      out.attr = attr;
    }
    return out;
  }, [filters]);

  return {
    filters,
    queryParams,
    setFilter,
    toggleAttrValue,
    setParams,
    clearAll,
    activeChips,
  };
}

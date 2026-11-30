/**
 * Serialise the listing's filter object into the shape the API expects.
 *
 * The Phase 5 contract is explicit about what it wants on the wire:
 *
 *   brand        "a,b,c" — comma-joined, never an array
 *   in_stock     1 or 0  — a real boolean, not the string "true"
 *   attr[slug]   "v1,v2" — comma-joined under each attribute's own key
 *   price_min/max, min_discount, min_rating — integer USD cents / percents / stars
 *   q            raw text — the backend normalises it
 *   sort, page, per_page — scalar values
 *
 * Anything empty is dropped — no `attr[color]=` and no `brand=` on the URL,
 * because an empty string filter would constrain to nothing.
 *
 * The output is a plain URLSearchParams so a caller can append it to a fetch
 * or an axios params without knowing which backend it is talking to.
 */
export function serializeProductFilters(filters: Record<string, unknown>): URLSearchParams {
  const params = new URLSearchParams();

  const set = (key: string, value: unknown): void => {
    if (value === undefined || value === null || value === '') {
      return;
    }
    params.set(key, String(value));
  };

  set('q', filters.q);
  set('category', filters.category);

  if (filters.brand !== undefined && filters.brand !== null && filters.brand !== '') {
    const brands = Array.isArray(filters.brand) ? filters.brand : [filters.brand];
    const list = brands.filter((b): b is string => typeof b === 'string' && b !== '');
    if (list.length > 0) {
      params.set('brand', list.join(','));
    }
  }

  set('price_min', filters.price_min);
  set('price_max', filters.price_max);
  set('min_discount', filters.min_discount);
  set('min_rating', filters.min_rating);
  set('sort', filters.sort);
  set('page', filters.page);
  set('per_page', filters.per_page);

  if (filters.in_stock !== undefined && filters.in_stock !== null) {
    params.set('in_stock', filters.in_stock ? '1' : '0');
  }

  if (filters.attr && typeof filters.attr === 'object' && !Array.isArray(filters.attr)) {
    for (const [slug, values] of Object.entries(filters.attr)) {
      if (!slug || !Array.isArray(values)) continue;
      const list = values.filter((v): v is string => typeof v === 'string' && v !== '');
      if (list.length > 0) {
        params.set(`attr[${slug}]`, list.join(','));
      }
    }
  }

  return params;
}

import { http } from '@/lib/http';
import { serializeProductFilters } from '@/lib/serialize';
import type { ProductCard, ProductDetail, ProductFacets, Suggestions } from './types';
import type { ApiResponse } from '@/types/api';

/**
 * The catalogue's read-only API surface.
 *
 * Every call is a GET — the storefront reads the catalogue, never writes it.
 * Filters are serialised through `serializeProductFilters` so the wire format
 * stays the contract's (comma-joined brands, `attr[slug]=a,b`, booleans as
 * `1/0`) no matter what shape the component happens to collect them in.
 */

export const productsApi = {
  list: (filters: Record<string, unknown> = {}) =>
    http
      .get<ApiResponse<ProductCard[]>>('/products', { params: serializeProductFilters(filters) })
      .then((res) => res.data),

  filters: (filters: Record<string, unknown> = {}) =>
    http
      .get<ApiResponse<ProductFacets>>('/products/filters', { params: serializeProductFilters(filters) })
      .then((res) => res.data),

  detail: (slug: string) =>
    http.get<ApiResponse<ProductDetail>>(`/products/${slug}`).then((res) => res.data),

  related: (slug: string) =>
    http.get<ApiResponse<ProductCard[]>>(`/products/${slug}/related`).then((res) => res.data),

  suggestions: (term: string) =>
    http
      .get<ApiResponse<Suggestions>>('/search/suggestions', { params: { q: term } })
      .then((res) => res.data),
};

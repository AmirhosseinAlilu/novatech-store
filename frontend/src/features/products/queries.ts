import { useQuery } from '@tanstack/react-query';
import { productsApi } from './api';
import type { ApiResponse } from '@/types/api';
import type { ProductCard, ProductDetail, ProductFacets, Suggestions } from './types';
import { ApiError } from '@/lib/http';

export const productKeys = {
  all: ['products'] as const,
  lists: () => [...productKeys.all, 'list'] as const,
  list: (filters: Record<string, unknown>) => [...productKeys.lists(), filters] as const,
  filters: () => [...productKeys.all, 'filters'] as const,
  filter: (filters: Record<string, unknown>) => [...productKeys.filters(), filters] as const,
  details: () => [...productKeys.all, 'detail'] as const,
  detail: (slug: string) => [...productKeys.details(), slug] as const,
  related: (slug: string) => [...productKeys.details(), slug, 'related'] as const,
  suggestions: (term: string) => [...productKeys.all, 'suggestions', term] as const,
};

export function useProducts(
  filters: Record<string, unknown> = {},
  options?: { enabled?: boolean }
) {
  return useQuery<ApiResponse<ProductCard[]>, ApiError>({
    queryKey: productKeys.list(filters),
    queryFn: () => productsApi.list(filters),
    placeholderData: (previousData) => previousData,
    ...options,
  });
}

export function useProductFilters(filters: Record<string, unknown> = {}) {
  return useQuery<ApiResponse<ProductFacets>, ApiError>({
    queryKey: productKeys.filter(filters),
    queryFn: () => productsApi.filters(filters),
    placeholderData: (previousData) => previousData,
  });
}

export function useProduct(slug: string) {
  return useQuery<ApiResponse<ProductDetail>, ApiError>({
    queryKey: productKeys.detail(slug),
    queryFn: () => productsApi.detail(slug),
    enabled: slug !== '',
  });
}

export function useRelatedProducts(slug: string) {
  return useQuery<ApiResponse<ProductCard[]>, ApiError>({
    queryKey: productKeys.related(slug),
    queryFn: () => productsApi.related(slug),
    enabled: slug !== '',
  });
}

export function useSearchSuggestions(term: string) {
  return useQuery<ApiResponse<Suggestions>, ApiError>({
    queryKey: productKeys.suggestions(term),
    queryFn: () => productsApi.suggestions(term),
    enabled: term.length >= 2,
  });
}

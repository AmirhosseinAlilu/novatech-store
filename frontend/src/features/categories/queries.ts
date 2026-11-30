import { useQuery } from '@tanstack/react-query';
import { categoriesApi } from './api';
import type { CategoryTreeNode } from './api';
import { ApiError } from '@/lib/http';

export const categoryKeys = {
  all: ['categories'] as const,
  tree: () => [...categoryKeys.all, 'tree'] as const,
  detail: (slug: string) => [...categoryKeys.all, 'detail', slug] as const,
};

/**
 * The whole active category tree.
 *
 * Categories change slowly, so the query is cached longer than a product
 * list — a menu item that was there a minute ago is still there.
 */
export function useCategoryTree() {
  return useQuery<CategoryTreeNode[], ApiError>({
    queryKey: categoryKeys.tree(),
    queryFn: categoriesApi.tree,
    staleTime: 10 * 60_000,
  });
}

/**
 * One category by slug.
 */
export function useCategory(slug: string) {
  return useQuery<CategoryTreeNode, ApiError>({
    queryKey: categoryKeys.detail(slug),
    queryFn: () => categoriesApi.detail(slug),
    enabled: slug !== '',
  });
}

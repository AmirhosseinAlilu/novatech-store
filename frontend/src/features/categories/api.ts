import { http } from '@/lib/http';
import type { Category } from '@/features/products/types';

export interface CategoryTreeNode extends Category {
  children?: CategoryTreeNode[];
}

/**
 * The category tree's read-only API surface.
 */
export const categoriesApi = {
  tree: () => http.get<{ data: CategoryTreeNode[] }>('/categories').then((res) => res.data.data),

  detail: (slug: string) =>
    http.get<{ data: Category }>(`/categories/${slug}`).then((res) => res.data.data),
};

import { useQuery } from '@tanstack/react-query';
import { compareApi } from './api';
import { useCompareStore } from '@/stores/compareStore';
import { toastStore } from '@/stores/toastStore';
import type { CompareResponse } from './types';
import type { ApiResponse } from '@/types/api';
import type { ProductCard } from '@/features/products/types';
import { ApiError } from '@/lib/http';

export const compareKeys = {
  all: ['compare'] as const,
  matrix: (ids: number[]) => [...compareKeys.all, 'matrix', [...ids].sort()] as const,
};

/**
 * Toggle a product in the compare store with category-switch and full-list feedback.
 */
export function toggleProductCompare(
  product: Pick<ProductCard, 'id' | 'name' | 'category' | 'primary_image'>,
): void {
  const categoryId = product.category?.id ?? null;
  const compareState = useCompareStore.getState();

  if (compareState.has(product.id)) {
    compareState.remove(product.id);
    toastStore.getState().info('Removed from compare list.');
    return;
  }

  if (compareState.isFull()) {
    toastStore.getState().info('Compare list is full (maximum 4 products).');
    return;
  }

  const preview = {
    name: product.name,
    imageUrl: product.primary_image?.url ?? null,
  };

  const result = compareState.addOrReplace({ productId: product.id, categoryId }, false);
  if (!result.ok && result.needsConfirm) {
    compareState.clear();
    compareState.add({ productId: product.id, categoryId });
    compareState.setPreview(product.id, preview);
    toastStore.getState().info('Started a new compare list for this category.');
    return;
  }

  if (result.ok) {
    compareState.setPreview(product.id, preview);
    toastStore.getState().success('Added to compare list.');
  }
}

/**
 * The comparison matrix for the current compare list.
 *
 * The ids come from the persisted store; the matrix is what `/compare`
 * answers for them, so a list the user curated in one tab can be read by
 * the query without re-collecting the products.
 */
export function useCompareMatrix() {
  const items = useCompareStore((s) => s.items);
  const ids = items.map((i) => i.productId);

  return useQuery<ApiResponse<CompareResponse>, ApiError>({
    queryKey: compareKeys.matrix(ids),
    queryFn: () => compareApi.compare(ids),
    enabled: ids.length >= 2,
  });
}

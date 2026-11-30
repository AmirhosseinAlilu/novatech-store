import { useQuery } from '@tanstack/react-query';
import { compareApi } from './api';
import { useCompareStore } from '@/stores/compareStore';
import type { CompareResponse } from './types';
import type { ApiResponse } from '@/types/api';
import { ApiError } from '@/lib/http';

export const compareKeys = {
  all: ['compare'] as const,
  matrix: (ids: number[]) => [...compareKeys.all, 'matrix', [...ids].sort()] as const,
};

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

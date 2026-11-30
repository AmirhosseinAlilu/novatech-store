import { http } from '@/lib/http';
import type { CompareResponse } from './types';
import type { ApiResponse } from '@/types/api';

/**
 * The compare API surface.
 */
export const compareApi = {
  /**
   * The comparison matrix for a set of product ids.
   */
  compare: (ids: number[]) =>
    http
      .get<{ data: ApiResponse<CompareResponse> }>('/compare', { params: { ids: ids.join(',') } })
      .then((res) => res.data.data),
};

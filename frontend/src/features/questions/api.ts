import { http } from '@/lib/http';
import type { ApiResponse, PaginationMeta } from '@/types/api';
import type {
  OwnQuestion,
  QuestionListResult,
} from '../reviews/types';

export const questionsApi = {
  list: (slug: string, params: { answered?: boolean; page?: number; per_page?: number }): Promise<QuestionListResult> =>
    http
      .get<ApiResponse<QuestionListResult['items']>>(`/products/${slug}/questions`, {
        params: {
          answered: params.answered ? 1 : undefined,
          page: params.page,
          per_page: params.per_page,
        },
      })
      .then((res) => ({
        items: res.data.success ? res.data.data : [],
        meta: res.data.meta as unknown as QuestionListResult['meta'],
      })),

  submit: (slug: string, body: string) =>
    http
      .post<ApiResponse<{ id: number; body: string; status: string }>>(`/products/${slug}/questions`, { body })
      .then((res) => res.data.data),

  mine: (params: { page?: number }) =>
    http
      .get<ApiResponse<OwnQuestion[]>>('/account/questions', {
        params: { page: params.page },
      })
      .then((res) => ({
        items: res.data.success ? res.data.data : [],
        meta: res.data.meta as PaginationMeta,
      })),

  destroy: (id: number) => http.delete(`/questions/${id}`).then(() => undefined),
};

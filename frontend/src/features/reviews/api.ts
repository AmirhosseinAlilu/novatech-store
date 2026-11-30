import { http } from '@/lib/http';
import type { ApiResponse, PaginationMeta } from '@/types/api';
import type {
  OwnReview,
  Review,
  ReviewEligibility,
  ReviewListResult,
} from './types';

/**
 * The reviews + Q&A API surface — the product page's sections and the
 * account's own-content pages.
 */
export const reviewsApi = {
  /**
   * The approved reviews for a product — the public list.
   */
  list: (slug: string, params: {
    sort?: 'newest' | 'rating_desc' | 'rating_asc';
    rating?: number;
    with_images?: boolean;
    verified?: boolean;
    page?: number;
    per_page?: number;
  }): Promise<ReviewListResult> =>
    http
      .get<ApiResponse<Review[]>>(`/products/${slug}/reviews`, {
        params: {
          sort: params.sort === 'newest' ? undefined : params.sort,
          rating: params.rating,
          with_images: params.with_images ? 1 : undefined,
          verified: params.verified ? 1 : undefined,
          page: params.page,
          per_page: params.per_page,
        },
      })
      .then((res) => ({
        items: res.data.success ? res.data.data : [],
        meta: res.data.meta as unknown as ReviewListResult['meta'],
      })),

  /**
   * Whether the caller may review the product — the gate the WriteReview
   * card asks before it renders a form.
   */
  eligibility: (slug: string) =>
    http
      .get<ApiResponse<ReviewEligibility>>(`/products/${slug}/review-eligibility`)
      .then((res) => res.data.data),

  /**
   * Submit a review — multipart for the images.
   */
  submit: (slug: string, form: FormData) =>
    http
      .post<ApiResponse<Review>>(`/products/${slug}/reviews`, form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      .then((res) => res.data.data),

  /**
   * The caller's own reviews — every status.
   */
  mine: (params: { page?: number }) =>
    http
      .get<ApiResponse<OwnReview[]>>('/account/reviews', {
        params: { page: params.page },
      })
      .then((res) => ({
        items: res.data.success ? res.data.data : [],
        meta: res.data.meta as PaginationMeta,
      })),

  /**
   * Edit an existing review — rating, title, body only.
   */
  update: (id: number, payload: { rating?: number; title?: string | null; body?: string }) =>
    http
      .patch<ApiResponse<OwnReview>>(`/reviews/${id}`, payload)
      .then((res) => res.data.data),

  /**
   * Delete a review — hard delete, so the customer may review again.
   */
  destroy: (id: number) => http.delete(`/reviews/${id}`).then(() => undefined),
};

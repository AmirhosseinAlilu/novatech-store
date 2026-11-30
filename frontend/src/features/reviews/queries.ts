import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { reviewsApi } from './api';
import type { ReviewEligibility } from './types';

/**
 * The review feature's query surface — server state only, no Zustand.
 */

export const reviewKeys = {
  all: ['reviews'] as const,
  list: (slug: string, params: { sort?: string; rating?: number; with_images?: boolean; verified?: boolean }) =>
    [...reviewKeys.all, 'list', slug, params] as const,
  eligibility: (slug: string) => [...reviewKeys.all, 'eligibility', slug] as const,
  mine: (page: number) => [...reviewKeys.all, 'mine', page] as const,
};

/**
 * The public list — infinite, because the section loads pages the customer
 * scrolls toward rather than a paginated table.
 */
export function useProductReviews(
  slug: string | undefined,
  params: { sort?: 'newest' | 'rating_desc' | 'rating_asc'; rating?: number; with_images?: boolean; verified?: boolean } = {},
) {
  return useInfiniteQuery({
    queryKey: reviewKeys.list(slug ?? '', params),
    queryFn: ({ pageParam }) => reviewsApi.list(slug!, { ...params, page: pageParam as number, per_page: 10 }),
    initialPageParam: 1,
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined,
    enabled: !!slug,
  });
}

/**
 * Whether the caller may review — the WriteReview card's gate.
 */
export function useReviewEligibility(slug: string | undefined) {
  return useQuery<ReviewEligibility | null>({
    queryKey: reviewKeys.eligibility(slug ?? ''),
    queryFn: () => reviewsApi.eligibility(slug!),
    enabled: !!slug,
  });
}

/**
 * The caller's own reviews.
 */
export function useOwnReviews(page: number) {
  return useQuery({
    queryKey: reviewKeys.mine(page),
    queryFn: () => reviewsApi.mine({ page }),
    placeholderData: (previous) => previous,
  });
}

/**
 * Submit a review — the mutation invalidates eligibility and the public
 * list, because a pending review changes what the WriteReview card says and
 * an approved one changes what the list shows.
 */
export function useSubmitReview(slug: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (form: FormData) => reviewsApi.submit(slug, form),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: reviewKeys.eligibility(slug) });
      queryClient.invalidateQueries({ queryKey: reviewKeys.all });
      queryClient.invalidateQueries({ queryKey: reviewKeys.list(slug, {}) });
    },
  });
}

/**
 * Edit an own review.
 */
export function useUpdateReview() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, ...payload }: { id: number; rating?: number; title?: string | null; body?: string }) =>
      reviewsApi.update(id, payload),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: reviewKeys.all });
    },
  });
}

/**
 * Delete an own review.
 */
export function useDeleteReview() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => reviewsApi.destroy(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: reviewKeys.all });
    },
  });
}

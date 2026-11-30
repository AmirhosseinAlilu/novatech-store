import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { questionsApi } from './api';

/**
 * The Q&A section's query surface — server state only.
 */

export const questionKeys = {
  all: ['questions'] as const,
  list: (slug: string, params: { answered?: boolean }) => [...questionKeys.all, 'list', slug, params] as const,
  mine: (page: number) => [...questionKeys.all, 'mine', page] as const,
};

/**
 * The approved questions for a product — infinite scroll.
 */
export function useProductQuestions(slug: string | undefined, params: { answered?: boolean } = {}) {
  return useInfiniteQuery({
    queryKey: questionKeys.list(slug ?? '', params),
    queryFn: ({ pageParam }) =>
      questionsApi.list(slug!, { ...params, page: pageParam as number, per_page: 10 }),
    initialPageParam: 1,
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined,
    enabled: !!slug,
  });
}

/**
 * The caller's own questions.
 */
export function useOwnQuestions(page: number) {
  return useQuery({
    queryKey: questionKeys.mine(page),
    queryFn: () => questionsApi.mine({ page }),
    placeholderData: (previous) => previous,
  });
}

/**
 * Ask a question.
 */
export function useAskQuestion(slug: string) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (body: string) => questionsApi.submit(slug, body),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: questionKeys.mine(1) });
    },
  });
}

/**
 * Delete an own question — cascades its answers.
 */
export function useDeleteQuestion() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => questionsApi.destroy(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: questionKeys.all });
    },
  });
}

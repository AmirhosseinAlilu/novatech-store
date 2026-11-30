import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { blogApi } from './api';
import type { BlogListParams } from './types';

export const blogKeys = {
  all: ['blog'] as const,
  lists: () => [...blogKeys.all, 'list'] as const,
  list: (params: BlogListParams) => [...blogKeys.lists(), params] as const,
  details: () => [...blogKeys.all, 'detail'] as const,
  detail: (slug: string) => [...blogKeys.details(), slug] as const,
  categories: () => [...blogKeys.all, 'categories'] as const,
  tags: () => [...blogKeys.all, 'tags'] as const,
  comments: (slug: string) => [...blogKeys.detail(slug), 'comments'] as const,
  commentsPage: (slug: string, page: number) => [...blogKeys.comments(slug), page] as const,
  accountComments: () => [...blogKeys.all, 'account-comments'] as const,
  accountCommentsPage: (page: number) => [...blogKeys.accountComments(), page] as const,
};

export function useBlogPosts(
  params: BlogListParams = {},
  options?: { enabled?: boolean }
) {
  return useQuery({
    queryKey: blogKeys.list(params),
    queryFn: () => blogApi.listPosts(params),
    staleTime: 60 * 1000,
    ...options,
  });
}

export function useBlogPost(slug: string) {
  return useQuery({
    queryKey: blogKeys.detail(slug),
    queryFn: () => blogApi.getPost(slug),
    enabled: Boolean(slug),
    staleTime: 60 * 1000,
  });
}

export function useBlogCategories() {
  return useQuery({
    queryKey: blogKeys.categories(),
    queryFn: () => blogApi.listCategories(),
    staleTime: 5 * 60 * 1000,
  });
}

export function useBlogTags() {
  return useQuery({
    queryKey: blogKeys.tags(),
    queryFn: () => blogApi.listTags(),
    staleTime: 5 * 60 * 1000,
  });
}

export function useBlogComments(slug: string, page = 1) {
  return useQuery({
    queryKey: blogKeys.commentsPage(slug, page),
    queryFn: () => blogApi.listComments(slug, page),
    enabled: Boolean(slug),
  });
}

export function useCreateBlogComment(slug: string) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (body: string) => blogApi.storeComment(slug, body),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: blogKeys.comments(slug) });
    },
  });
}

export function useAccountComments(page = 1) {
  return useQuery({
    queryKey: blogKeys.accountCommentsPage(page),
    queryFn: () => blogApi.listOwnComments(page),
  });
}

export function useDeleteOwnComment() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number) => blogApi.deleteComment(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: blogKeys.accountComments() });
    },
  });
}

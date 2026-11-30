import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { adminBlogApi, type AdminBlogPostParams, type SaveBlogPostPayload } from './adminApi';

export const adminBlogKeys = {
  all: ['admin', 'blog'] as const,
  posts: (params: AdminBlogPostParams) => [...adminBlogKeys.all, 'posts', params] as const,
  post: (id: number | string) => [...adminBlogKeys.all, 'post', id] as const,
  categories: () => [...adminBlogKeys.all, 'categories'] as const,
  tags: () => [...adminBlogKeys.all, 'tags'] as const,
  comments: (params: { status?: string; page?: number }) => ['admin', 'comments', params] as const,
  redirects: (params: { q?: string; page?: number }) => ['admin', 'seo', 'redirects', params] as const,
};

export function useAdminBlogPosts(params: AdminBlogPostParams = {}) {
  return useQuery({
    queryKey: adminBlogKeys.posts(params),
    queryFn: () => adminBlogApi.listPosts(params),
  });
}

export function useAdminBlogPost(id: number | string) {
  return useQuery({
    queryKey: adminBlogKeys.post(id),
    queryFn: () => adminBlogApi.getPost(id),
    enabled: Boolean(id) && id !== 'create',
  });
}

export function useAdminBlogCategories() {
  return useQuery({
    queryKey: adminBlogKeys.categories(),
    queryFn: () => adminBlogApi.listCategories(),
  });
}

export function useAdminBlogTags() {
  return useQuery({
    queryKey: adminBlogKeys.tags(),
    queryFn: () => adminBlogApi.listTags(),
  });
}

export function useAdminComments(params: { status?: string; page?: number } = {}) {
  return useQuery({
    queryKey: adminBlogKeys.comments(params),
    queryFn: () => adminBlogApi.listComments(params),
  });
}

export function useAdminRedirects(params: { q?: string; page?: number } = {}) {
  return useQuery({
    queryKey: adminBlogKeys.redirects(params),
    queryFn: () => adminBlogApi.listRedirects(params),
  });
}

export function useSaveBlogPost() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ id, payload }: { id?: number | string; payload: SaveBlogPostPayload }) => {
      if (id && id !== 'create') {
        return adminBlogApi.updatePost(id, payload);
      }
      return adminBlogApi.createPost(payload);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: adminBlogKeys.all });
    },
  });
}

export function useDeleteBlogPost() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number | string) => adminBlogApi.deletePost(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: adminBlogKeys.all });
    },
  });
}

export function usePublishBlogPost() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number | string) => adminBlogApi.publishPost(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: adminBlogKeys.all });
    },
  });
}

export function useUnpublishBlogPost() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: (id: number | string) => adminBlogApi.unpublishPost(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: adminBlogKeys.all });
    },
  });
}

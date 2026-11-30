import { http } from '@/lib/http';
import type { ApiResponse } from '@/types/api';
import type {
  BlogCategory,
  BlogComment,
  BlogCommentListResult,
  BlogListParams,
  BlogPostDetail,
  BlogPostItem,
  BlogPostListResult,
  BlogTag,
} from './types';

export const blogApi = {
  listPosts: (params: BlogListParams = {}): Promise<BlogPostListResult> =>
    http
      .get<ApiResponse<BlogPostItem[]>>('/blog/posts', {
        params: {
          category: params.category,
          tag: params.tag,
          q: params.q,
          page: params.page,
          per_page: params.per_page,
        },
      })
      .then((res) => {
        const payload = res.data as any;
        const items = Array.isArray(payload.data) ? payload.data : Array.isArray(payload) ? payload : [];
        const meta = payload.meta ?? {
          current_page: 1,
          per_page: params.per_page ?? 12,
          total: items.length,
          last_page: 1,
        };
        return {
          items,
          meta: meta as unknown as BlogPostListResult['meta'],
        };
      }),

  getPost: (slug: string): Promise<BlogPostDetail> =>
    http
      .get<ApiResponse<BlogPostDetail>>(`/blog/posts/${slug}`)
      .then((res) => {
        const payload = res.data as any;
        return payload.data ?? payload;
      }),

  listCategories: (): Promise<BlogCategory[]> =>
    http
      .get<ApiResponse<BlogCategory[]>>('/blog/categories')
      .then((res) => {
        const payload = res.data as any;
        return Array.isArray(payload.data) ? payload.data : Array.isArray(payload) ? payload : [];
      }),

  listTags: (): Promise<BlogTag[]> =>
    http
      .get<ApiResponse<BlogTag[]>>('/blog/tags')
      .then((res) => {
        const payload = res.data as any;
        return Array.isArray(payload.data) ? payload.data : Array.isArray(payload) ? payload : [];
      }),

  listComments: (slug: string, page = 1): Promise<BlogCommentListResult> =>
    http
      .get<ApiResponse<BlogComment[]>>(`/blog/posts/${slug}/comments`, {
        params: { page },
      })
      .then((res) => {
        const payload = res.data as any;
        const items = Array.isArray(payload.data) ? payload.data : Array.isArray(payload) ? payload : [];
        const meta = payload.meta ?? {
          current_page: 1,
          per_page: 10,
          total: items.length,
          last_page: 1,
        };
        return {
          items,
          meta: meta as unknown as BlogPostListResult['meta'],
        };
      }),

  storeComment: (slug: string, body: string): Promise<BlogComment> =>
    http
      .post<ApiResponse<BlogComment>>(`/blog/posts/${slug}/comments`, { body })
      .then((res) => {
        const payload = res.data as any;
        return payload.data ?? payload;
      }),

  listOwnComments: (page = 1): Promise<BlogCommentListResult> =>
    http
      .get<ApiResponse<BlogComment[]>>('/account/comments', {
        params: { page },
      })
      .then((res) => {
        const payload = res.data as any;
        const items = Array.isArray(payload.data) ? payload.data : Array.isArray(payload) ? payload : [];
        const meta = payload.meta ?? {
          current_page: 1,
          per_page: 10,
          total: items.length,
          last_page: 1,
        };
        return {
          items,
          meta: meta as unknown as BlogPostListResult['meta'],
        };
      }),

  deleteComment: (id: number): Promise<{ deleted: boolean }> =>
    http
      .delete<ApiResponse<{ deleted: boolean }>>(`/comments/${id}`)
      .then((res) => {
        const payload = res.data as any;
        return payload.data ?? payload ?? { deleted: true };
      }),
};

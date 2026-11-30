import { http } from '@/lib/http';
import type { ApiResponse, PaginationMeta } from '@/types/api';
import type {
  BlogCategory,
  BlogPostDetail,
  BlogPostItem,
  BlogTag,
  ContentBlock,
} from './types';

export interface AdminBlogPostListResult {
  items: BlogPostItem[];
  meta: PaginationMeta;
}

export interface AdminBlogPostParams {
  q?: string;
  category_id?: number | string;
  tag_id?: number | string;
  status?: 'draft' | 'published' | 'archived' | 'all';
  page?: number;
  per_page?: number;
}

export interface SaveBlogPostPayload {
  title: string;
  slug?: string;
  excerpt?: string;
  blocks: ContentBlock[];
  category_id?: number | null;
  tag_ids?: number[];
  status: 'draft' | 'published' | 'archived';
  published_at?: string | null;
  comments_enabled?: boolean;
  meta_title?: string | null;
  meta_description?: string | null;
}

export interface AdminCommentItem {
  id: number;
  blog_post_id: number;
  user_id: number;
  user_name: string;
  body: string;
  status: 'pending' | 'approved' | 'rejected';
  rejection_reason?: string | null;
  post_title: string;
  post_slug: string;
  created_at: string;
}

export interface AdminCommentListResult {
  items: AdminCommentItem[];
  meta: PaginationMeta;
}

export interface AdminRedirectItem {
  id: number;
  from_path: string;
  to_path: string;
  status_code: number;
  created_at: string;
}

export interface AdminRedirectListResult {
  items: AdminRedirectItem[];
  meta: PaginationMeta;
}

export const adminBlogApi = {
  // Posts
  listPosts: (params: AdminBlogPostParams = {}): Promise<AdminBlogPostListResult> =>
    http
      .get<ApiResponse<BlogPostItem[]>>('/admin/blog/posts', {
        params: {
          q: params.q,
          category_id: params.category_id,
          tag_id: params.tag_id,
          status: params.status === 'all' ? undefined : params.status,
          page: params.page,
          per_page: params.per_page,
        },
      })
      .then((res) => {
        if (!res.data.success) throw new Error('Failed to load admin blog posts');
        return {
          items: res.data.data,
          meta: res.data.meta as unknown as PaginationMeta,
        };
      }),

  getPost: (id: number | string): Promise<BlogPostDetail> =>
    http
      .get<ApiResponse<BlogPostDetail>>(`/admin/blog/posts/${id}`)
      .then((res) => {
        if (!res.data.success) throw new Error('Post not found');
        return res.data.data;
      }),

  createPost: (payload: SaveBlogPostPayload): Promise<BlogPostDetail> =>
    http
      .post<ApiResponse<BlogPostDetail>>('/admin/blog/posts', payload)
      .then((res) => {
        if (!res.data.success) throw new Error('Failed to create post');
        return res.data.data;
      }),

  updatePost: (id: number | string, payload: Partial<SaveBlogPostPayload>): Promise<BlogPostDetail> =>
    http
      .put<ApiResponse<BlogPostDetail>>(`/admin/blog/posts/${id}`, payload)
      .then((res) => {
        if (!res.data.success) throw new Error('Failed to update post');
        return res.data.data;
      }),

  deletePost: (id: number | string): Promise<void> =>
    http.delete(`/admin/blog/posts/${id}`).then(() => undefined),

  restorePost: (id: number | string): Promise<BlogPostDetail> =>
    http
      .post<ApiResponse<BlogPostDetail>>(`/admin/blog/posts/${id}/restore`)
      .then((res) => {
        if (!res.data.data) throw new Error('Failed to restore post');
        return res.data.data;
      }),

  publishPost: (id: number | string): Promise<BlogPostDetail> =>
    http
      .post<ApiResponse<BlogPostDetail>>(`/admin/blog/posts/${id}/publish`)
      .then((res) => {
        if (!res.data.data) throw new Error('Failed to publish post');
        return res.data.data;
      }),

  unpublishPost: (id: number | string): Promise<BlogPostDetail> =>
    http
      .post<ApiResponse<BlogPostDetail>>(`/admin/blog/posts/${id}/unpublish`)
      .then((res) => {
        if (!res.data.data) throw new Error('Failed to unpublish post');
        return res.data.data;
      }),

  uploadFeaturedImage: (id: number | string, file: File): Promise<{ url: string }> => {
    const formData = new FormData();
    formData.append('image', file);
    return http
      .post<ApiResponse<{ url: string }>>(`/admin/blog/posts/${id}/featured-image`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      .then((res) => {
        if (!res.data.data) throw new Error('Failed to upload image');
        return res.data.data;
      });
  },

  // Categories
  listCategories: (): Promise<BlogCategory[]> =>
    http
      .get<ApiResponse<BlogCategory[]>>('/admin/blog/categories')
      .then((res) => (res.data.success && res.data.data ? res.data.data : [])),

  createCategory: (data: { name: string; slug?: string; description?: string }): Promise<BlogCategory> =>
    http
      .post<ApiResponse<BlogCategory>>('/admin/blog/categories', data)
      .then((res) => {
        if (!res.data.data) throw new Error('Failed to create category');
        return res.data.data;
      }),

  updateCategory: (id: number, data: { name?: string; slug?: string; description?: string }): Promise<BlogCategory> =>
    http
      .put<ApiResponse<BlogCategory>>(`/admin/blog/categories/${id}`, data)
      .then((res) => {
        if (!res.data.data) throw new Error('Failed to update category');
        return res.data.data;
      }),

  deleteCategory: (id: number): Promise<void> =>
    http.delete(`/admin/blog/categories/${id}`).then(() => undefined),

  reorderCategories: (order: Array<{ id: number; sort_order: number }>): Promise<void> =>
    http.post('/admin/blog/categories/reorder', { order }).then(() => undefined),

  // Tags
  listTags: (): Promise<BlogTag[]> =>
    http
      .get<ApiResponse<BlogTag[]>>('/admin/blog/tags')
      .then((res) => (res.data.success && res.data.data ? res.data.data : [])),

  createTag: (data: { name: string; slug?: string }): Promise<BlogTag> =>
    http.post<ApiResponse<BlogTag>>('/admin/blog/tags', data).then((res) => {
      if (!res.data.data) throw new Error('Failed to create tag');
      return res.data.data;
    }),

  updateTag: (id: number, data: { name?: string; slug?: string }): Promise<BlogTag> =>
    http.put<ApiResponse<BlogTag>>(`/admin/blog/tags/${id}`, data).then((res) => {
      if (!res.data.data) throw new Error('Failed to update tag');
      return res.data.data;
    }),

  deleteTag: (id: number): Promise<void> =>
    http.delete(`/admin/blog/tags/${id}`).then(() => undefined),

  // Comments Moderation
  listComments: (params: { status?: string; page?: number; per_page?: number } = {}): Promise<AdminCommentListResult> =>
    http
      .get<ApiResponse<AdminCommentItem[]>>('/admin/comments', {
        params: {
          status: params.status === 'all' ? undefined : params.status,
          page: params.page,
          per_page: params.per_page,
        },
      })
      .then((res) => ({
        items: res.data.data ?? [],
        meta: res.data.meta as unknown as PaginationMeta,
      })),

  approveComment: (id: number): Promise<void> =>
    http.post(`/admin/comments/${id}/approve`).then(() => undefined),

  rejectComment: (id: number, reason: string): Promise<void> =>
    http.post(`/admin/comments/${id}/reject`, { reason }).then(() => undefined),

  deleteComment: (id: number): Promise<void> =>
    http.delete(`/admin/comments/${id}`).then(() => undefined),

  bulkModerateComments: (payload: { action: 'approve' | 'reject' | 'delete'; ids: number[]; reason?: string }): Promise<void> =>
    http.post('/admin/comments/bulk', payload).then(() => undefined),

  // SEO Redirects
  listRedirects: (params: { q?: string; page?: number; per_page?: number } = {}): Promise<AdminRedirectListResult> =>
    http
      .get<ApiResponse<AdminRedirectItem[]>>('/admin/seo/redirects', { params })
      .then((res) => ({
        items: res.data.data ?? [],
        meta: res.data.meta as unknown as PaginationMeta,
      })),

  createRedirect: (payload: { from_path: string; to_path: string; status_code?: number }): Promise<AdminRedirectItem> =>
    http
      .post<ApiResponse<AdminRedirectItem>>('/admin/seo/redirects', payload)
      .then((res) => {
        if (!res.data.data) throw new Error('Failed to create redirect');
        return res.data.data;
      }),

  deleteRedirect: (id: number): Promise<void> =>
    http.delete(`/admin/seo/redirects/${id}`).then(() => undefined),
};

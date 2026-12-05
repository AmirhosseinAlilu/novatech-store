import { http } from '@/lib/http';
import type { ApiResponse, PaginationMeta } from '@/types/api';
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

interface BlogEnvelope<T> {
  data?: T;
  meta?: PaginationMeta;
}

function extractBlogList<T>(
  raw: ApiResponse<T[]> | BlogEnvelope<T[]> | T[],
  defaultPerPage: number,
): { items: T[]; meta: PaginationMeta } {
  if (Array.isArray(raw)) {
    return {
      items: raw,
      meta: {
        current_page: 1,
        per_page: defaultPerPage,
        total: raw.length,
        last_page: 1,
      },
    };
  }

  const envelope = raw as BlogEnvelope<T[]>;
  const items = Array.isArray(envelope.data) ? envelope.data : [];
  const meta = envelope.meta ?? {
    current_page: 1,
    per_page: defaultPerPage,
    total: items.length,
    last_page: 1,
  };

  return { items, meta };
}

function extractBlogItem<T>(raw: ApiResponse<T> | BlogEnvelope<T> | T): T {
  if (typeof raw === 'object' && raw !== null && 'data' in raw && raw.data !== undefined) {
    return raw.data as T;
  }
  return raw as T;
}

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
      .then((res) => extractBlogList(res.data, params.per_page ?? 12)),

  getPost: (slug: string): Promise<BlogPostDetail> =>
    http
      .get<ApiResponse<BlogPostDetail>>(`/blog/posts/${slug}`)
      .then((res) => extractBlogItem<BlogPostDetail>(res.data)),

  listCategories: (): Promise<BlogCategory[]> =>
    http
      .get<ApiResponse<BlogCategory[]>>('/blog/categories')
      .then((res) => extractBlogList(res.data, 50).items),

  listTags: (): Promise<BlogTag[]> =>
    http
      .get<ApiResponse<BlogTag[]>>('/blog/tags')
      .then((res) => extractBlogList(res.data, 50).items),

  listComments: (slug: string, page = 1): Promise<BlogCommentListResult> =>
    http
      .get<ApiResponse<BlogComment[]>>(`/blog/posts/${slug}/comments`, {
        params: { page },
      })
      .then((res) => extractBlogList(res.data, 10)),

  storeComment: (slug: string, body: string): Promise<BlogComment> =>
    http
      .post<ApiResponse<BlogComment>>(`/blog/posts/${slug}/comments`, { body })
      .then((res) => extractBlogItem<BlogComment>(res.data)),

  listOwnComments: (page = 1): Promise<BlogCommentListResult> =>
    http
      .get<ApiResponse<BlogComment[]>>('/account/comments', {
        params: { page },
      })
      .then((res) => extractBlogList(res.data, 10)),

  deleteComment: (id: number): Promise<{ deleted: boolean }> =>
    http
      .delete<ApiResponse<{ deleted: boolean }>>(`/comments/${id}`)
      .then((res) => extractBlogItem<{ deleted: boolean }>(res.data) ?? { deleted: true }),
};

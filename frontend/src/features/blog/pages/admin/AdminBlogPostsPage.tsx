import React, { useState } from 'react';
import { paths } from '@/routes/paths';
import { LinkButton, Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Spinner } from '@/components/ui/Spinner';
import {
  useAdminBlogPosts,
  useAdminBlogCategories,
  usePublishBlogPost,
  useUnpublishBlogPost,
  useDeleteBlogPost,
} from '../../adminQueries';
import { formatDate, formatNumber } from '@/lib/formatters';

export const AdminBlogPostsPage: React.FC = () => {
  const [status, setStatus] = useState<'all' | 'published' | 'draft' | 'archived'>('all');
  const [searchTerm, setSearchTerm] = useState('');
  const [categoryId, setCategoryId] = useState<string>('');
  const [page, setPage] = useState(1);

  const { data, isLoading, refetch } = useAdminBlogPosts({
    status,
    q: searchTerm || undefined,
    category_id: categoryId || undefined,
    page,
    per_page: 15,
  });

  const { data: categories = [] } = useAdminBlogCategories();
  const publishMutation = usePublishBlogPost();
  const unpublishMutation = useUnpublishBlogPost();
  const deleteMutation = useDeleteBlogPost();

  const handleTogglePublish = async (id: number, currentStatus: string) => {
    if (currentStatus === 'published') {
      await unpublishMutation.mutateAsync(id);
    } else {
      await publishMutation.mutateAsync(id);
    }
    refetch();
  };

  const handleDelete = async (id: number, title: string) => {
    if (!window.confirm(`Are you sure you want to delete post "${title}"?`)) return;
    await deleteMutation.mutateAsync(id);
    refetch();
  };

  return (
    <div className="space-y-6 p-4 md:p-6 max-w-7xl mx-auto">
      {/* Page Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-neutral-200 pb-5">
        <div>
          <h1 className="text-xl md:text-2xl font-bold text-neutral-900">Blog Posts</h1>
          <p className="text-xs md:text-sm text-neutral-500 mt-1">
            Manage, edit, and publish articles and buying guides
          </p>
        </div>
        <div className="flex items-center gap-2">
          <LinkButton to={paths.adminBlogPostCreate()} variant="primary" size="sm">
            + New Post
          </LinkButton>
        </div>
      </div>

      {/* Filters Bar */}
      <div className="bg-white rounded-xl border border-neutral-200/80 p-4 shadow-2xs space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          {/* Status Tabs */}
          <div className="flex items-center gap-1 bg-neutral-100 p-1 rounded-xl text-xs font-medium">
            <button
              type="button"
              onClick={() => {
                setStatus('all');
                setPage(1);
              }}
              className={`px-3 py-1.5 rounded-lg transition-colors cursor-pointer ${
                status === 'all' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
              }`}
            >
              All
            </button>
            <button
              type="button"
              onClick={() => {
                setStatus('published');
                setPage(1);
              }}
              className={`px-3 py-1.5 rounded-lg transition-colors cursor-pointer ${
                status === 'published' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
              }`}
            >
              Published
            </button>
            <button
              type="button"
              onClick={() => {
                setStatus('draft');
                setPage(1);
              }}
              className={`px-3 py-1.5 rounded-lg transition-colors cursor-pointer ${
                status === 'draft' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
              }`}
            >
              Draft
            </button>
            <button
              type="button"
              onClick={() => {
                setStatus('archived');
                setPage(1);
              }}
              className={`px-3 py-1.5 rounded-lg transition-colors cursor-pointer ${
                status === 'archived' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
              }`}
            >
              Archived
            </button>
          </div>

          {/* Search and Category Filter */}
          <div className="flex items-center gap-2 w-full sm:w-auto">
            <select
              value={categoryId}
              onChange={(e) => {
                setCategoryId(e.target.value);
                setPage(1);
              }}
              className="rounded-lg border border-neutral-300 px-3 py-1.5 text-xs bg-white text-neutral-700 focus:border-brand-500 focus:outline-hidden"
            >
              <option value="">All categories</option>
              {categories.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>

            <div className="relative flex-1 sm:w-64">
              <input
                type="text"
                placeholder="Search by title or content..."
                value={searchTerm}
                onChange={(e) => {
                  setSearchTerm(e.target.value);
                  setPage(1);
                }}
                className="w-full rounded-lg border border-neutral-300 pe-8 ps-3 py-1.5 text-xs focus:border-brand-500 focus:outline-hidden"
              />
              <svg
                className="size-4 text-neutral-400 absolute end-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
              >
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
              </svg>
            </div>
          </div>
        </div>
      </div>

      {/* Table / Content */}
      <div className="bg-white rounded-xl border border-neutral-200/80 shadow-2xs overflow-hidden">
        {isLoading ? (
          <div className="p-12 flex justify-center items-center">
            <Spinner className="size-8 text-brand-600" />
          </div>
        ) : !data?.items.length ? (
          <div className="p-12 text-center text-neutral-500">
            <p className="text-sm">No articles match these filters.</p>
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-end text-xs text-neutral-700">
              <thead className="bg-neutral-50/80 text-neutral-500 border-b border-neutral-200">
                <tr>
                  <th className="px-4 py-3 font-semibold text-start">Post Title</th>
                  <th className="px-4 py-3 font-semibold text-center">Category</th>
                  <th className="px-4 py-3 font-semibold text-center">Status</th>
                  <th className="px-4 py-3 font-semibold text-center">Published</th>
                  <th className="px-4 py-3 font-semibold text-center">Views</th>
                  <th className="px-4 py-3 font-semibold text-end">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-neutral-100">
                {data.items.map((post) => (
                  <tr key={post.id} className="hover:bg-neutral-50/60 transition-colors">
                    <td className="px-4 py-3.5 text-start">
                      <div className="flex items-center gap-3">
                        {post.featured_image ? (
                          <img
                            src={typeof post.featured_image === 'string' ? post.featured_image : post.featured_image.url}
                            alt=""
                            className="size-10 rounded-lg object-cover shrink-0 border border-neutral-200"
                          />
                        ) : (
                          <div className="size-10 rounded-lg bg-neutral-100 flex items-center justify-center text-neutral-400 shrink-0">
                            <svg className="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                          </div>
                        )}
                        <div className="min-w-0">
                          <p className="font-semibold text-neutral-900 truncate max-w-xs md:max-w-md">
                            {post.title}
                          </p>
                          <p className="text-2xs text-neutral-400 truncate max-w-xs font-mono mt-0.5">
                            /blog/{post.slug}
                          </p>
                        </div>
                      </div>
                    </td>
                    <td className="px-4 py-3.5 text-center">
                      {post.category ? (
                        <Badge variant="neutral">{post.category.name}</Badge>
                      ) : (
                        <span className="text-neutral-400">—</span>
                      )}
                    </td>
                    <td className="px-4 py-3.5 text-center">
                      {post.status === 'published' && <Badge variant="success">Published</Badge>}
                      {post.status === 'draft' && <Badge variant="warning">Draft</Badge>}
                      {post.status === 'archived' && <Badge variant="danger">Archived</Badge>}
                    </td>
                    <td className="px-4 py-3.5 text-center text-neutral-500">
                      {formatDate(post.published_at)}
                    </td>
                    <td className="px-4 py-3.5 text-center font-mono text-neutral-600">
                      {formatNumber(post.views_count ?? 0)}
                    </td>
                    <td className="px-4 py-3.5 text-end">
                      <div className="flex items-center justify-end gap-1.5">
                        <LinkButton
                          to={paths.adminBlogPostEdit(post.id)}
                          variant="secondary"
                          size="sm"
                          className="px-2.5 py-1 text-2xs"
                        >
                          Edit
                        </LinkButton>
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          onClick={() => handleTogglePublish(post.id, post.status ?? 'draft')}
                          className="px-2 py-1 text-2xs"
                        >
                          {post.status === 'published' ? 'Unpublish' : 'Publish'}
                        </Button>
                        <Button
                          type="button"
                          variant="danger"
                          size="sm"
                          onClick={() => handleDelete(post.id, post.title)}
                          className="px-2 py-1 text-2xs"
                        >
                          Delete
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        {/* Pagination */}
        {data && data.meta.last_page > 1 && (
          <div className="flex items-center justify-between p-4 border-t border-neutral-100 text-xs text-neutral-600">
            <div>
              Page {formatNumber(data.meta.current_page)} of {formatNumber(data.meta.last_page)}
            </div>
            <div className="flex items-center gap-1">
              <button
                type="button"
                onClick={() => setPage((p) => Math.max(1, p - 1))}
                disabled={data.meta.current_page <= 1}
                className="px-3 py-1.5 rounded-lg border border-neutral-200 disabled:opacity-40 cursor-pointer hover:bg-neutral-50"
              >
                Previous page
              </button>
              <button
                type="button"
                onClick={() => setPage((p) => Math.min(data.meta.last_page, p + 1))}
                disabled={data.meta.current_page >= data.meta.last_page}
                className="px-3 py-1.5 rounded-lg border border-neutral-200 disabled:opacity-40 cursor-pointer hover:bg-neutral-50"
              >
                Next page
              </button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
};
export default AdminBlogPostsPage;

import React, { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button } from '@/components/ui/Button';
import { Spinner } from '@/components/ui/Spinner';
import {
  useAdminBlogCategories,
  useAdminBlogTags,
  adminBlogKeys,
} from '../../adminQueries';
import { adminBlogApi } from '../../adminApi';
import { formatNumber } from '@/lib/formatters';

export const AdminBlogCategoriesPage: React.FC = () => {
  const [activeTab, setActiveTab] = useState<'categories' | 'tags'>('categories');
  const queryClient = useQueryClient();

  const { data: categories = [], isLoading: catLoading } = useAdminBlogCategories();
  const { data: tags = [], isLoading: tagLoading } = useAdminBlogTags();

  // Category Form State
  const [catName, setCatName] = useState('');
  const [catSlug, setCatSlug] = useState('');
  const [catDesc, setCatDesc] = useState('');
  const [catSubmitting, setCatSubmitting] = useState(false);
  const [catError, setCatError] = useState<string | null>(null);

  // Tag Form State
  const [tagName, setTagName] = useState('');
  const [tagSlug, setTagSlug] = useState('');
  const [tagSubmitting, setTagSubmitting] = useState(false);
  const [tagError, setTagError] = useState<string | null>(null);

  const handleCreateCategory = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!catName.trim()) return;

    try {
      setCatSubmitting(true);
      setCatError(null);
      await adminBlogApi.createCategory({
        name: catName,
        slug: catSlug || undefined,
        description: catDesc || undefined,
      });
      setCatName('');
      setCatSlug('');
      setCatDesc('');
      queryClient.invalidateQueries({ queryKey: adminBlogKeys.categories() });
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to create category';
      setCatError(msg);
    } finally {
      setCatSubmitting(false);
    }
  };

  const handleDeleteCategory = async (id: number, name: string) => {
    if (!window.confirm(`Are you sure you want to delete category "${name}"?`)) return;
    try {
      setCatError(null);
      await adminBlogApi.deleteCategory(id);
      queryClient.invalidateQueries({ queryKey: adminBlogKeys.categories() });
    } catch (err: unknown) {
      const msg =
        err instanceof Error ? err.message : 'Category contains posts and cannot be deleted.';
      setCatError(msg);
    }
  };

  const handleCreateTag = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!tagName.trim()) return;

    try {
      setTagSubmitting(true);
      setTagError(null);
      await adminBlogApi.createTag({
        name: tagName,
        slug: tagSlug || undefined,
      });
      setTagName('');
      setTagSlug('');
      queryClient.invalidateQueries({ queryKey: adminBlogKeys.tags() });
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to create tag';
      setTagError(msg);
    } finally {
      setTagSubmitting(false);
    }
  };

  const handleDeleteTag = async (id: number, name: string) => {
    if (!window.confirm(`Are you sure you want to delete tag "${name}"?`)) return;
    try {
      setTagError(null);
      await adminBlogApi.deleteTag(id);
      queryClient.invalidateQueries({ queryKey: adminBlogKeys.tags() });
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to delete tag';
      setTagError(msg);
    }
  };

  return (
    <div className="space-y-6 p-4 md:p-6 max-w-7xl mx-auto">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-neutral-200 pb-5">
        <div>
          <h1 className="text-xl md:text-2xl font-bold text-neutral-900">Blog Categories & Tags</h1>
          <p className="text-xs md:text-sm text-neutral-500 mt-1">
            Organize blog content for reader navigation and search engine indexing
          </p>
        </div>

        {/* Tab Switcher */}
        <div className="flex items-center gap-1 bg-neutral-100 p-1 rounded-xl text-xs font-medium">
          <button
            type="button"
            onClick={() => setActiveTab('categories')}
            className={`px-4 py-2 rounded-lg transition-colors cursor-pointer ${
              activeTab === 'categories' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
            }`}
          >
            Categories ({formatNumber(categories.length)})
          </button>
          <button
            type="button"
            onClick={() => setActiveTab('tags')}
            className={`px-4 py-2 rounded-lg transition-colors cursor-pointer ${
              activeTab === 'tags' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
            }`}
          >
            Tags ({formatNumber(tags.length)})
          </button>
        </div>
      </div>

      {/* Categories View */}
      {activeTab === 'categories' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Create Form */}
          <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs h-fit space-y-4">
            <h3 className="text-sm font-bold text-neutral-800 border-b border-neutral-100 pb-2">
              Add New Category
            </h3>

            {catError && (
              <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
                {catError}
              </div>
            )}

            <form onSubmit={handleCreateCategory} className="space-y-3 text-xs">
              <div>
                <label className="block font-semibold text-neutral-700 mb-1">Category Name *</label>
                <input
                  type="text"
                  placeholder="e.g. Tech News"
                  value={catName}
                  onChange={(e) => setCatName(e.target.value)}
                  required
                  className="w-full rounded-xl border border-neutral-300 px-3 py-2 focus:border-brand-500 focus:outline-hidden"
                />
              </div>

              <div>
                <label className="block font-semibold text-neutral-700 mb-1">Unique Slug</label>
                <input
                  type="text"
                  dir="ltr"
                  placeholder="Optional - auto-generated"
                  value={catSlug}
                  onChange={(e) => setCatSlug(e.target.value)}
                  className="w-full rounded-xl border border-neutral-300 px-3 py-2 font-mono focus:border-brand-500 focus:outline-hidden"
                />
              </div>

              <div>
                <label className="block font-semibold text-neutral-700 mb-1">Description</label>
                <textarea
                  rows={3}
                  placeholder="Description for category page & SEO..."
                  value={catDesc}
                  onChange={(e) => setCatDesc(e.target.value)}
                  className="w-full rounded-xl border border-neutral-300 p-2.5 focus:border-brand-500 focus:outline-hidden"
                />
              </div>

              <Button
                type="submit"
                variant="primary"
                size="sm"
                fullWidth
                loading={catSubmitting}
                disabled={catSubmitting || !catName.trim()}
              >
                Create Category
              </Button>
            </form>
          </div>

          {/* List Table */}
          <div className="lg:col-span-2 bg-white rounded-2xl border border-neutral-200/80 shadow-2xs overflow-hidden">
            {catLoading ? (
              <div className="p-12 flex justify-center items-center">
                <Spinner className="size-8 text-brand-600" />
              </div>
            ) : categories.length === 0 ? (
              <div className="p-12 text-center text-neutral-500 text-xs">
                No categories have been created yet.
              </div>
            ) : (
              <table className="w-full text-end text-xs text-neutral-700">
                <thead className="bg-neutral-50/80 text-neutral-500 border-b border-neutral-200">
                  <tr>
                    <th className="px-4 py-3 font-semibold text-start">Category Name</th>
                    <th className="px-4 py-3 font-semibold text-center">Slug</th>
                    <th className="px-4 py-3 font-semibold text-center">Posts</th>
                    <th className="px-4 py-3 font-semibold text-end">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-neutral-100">
                  {categories.map((c) => (
                    <tr key={c.id} className="hover:bg-neutral-50/60">
                      <td className="px-4 py-3.5 text-start font-medium text-neutral-900">
                        {c.name}
                      </td>
                      <td className="px-4 py-3.5 text-center font-mono text-neutral-500">
                        {c.slug}
                      </td>
                      <td className="px-4 py-3.5 text-center font-mono text-neutral-600">
                        {formatNumber(c.posts_count || 0)}
                      </td>
                      <td className="px-4 py-3.5 text-end">
                        <button
                          type="button"
                          onClick={() => handleDeleteCategory(c.id, c.name)}
                          className="text-rose-600 hover:text-rose-800 text-xs font-medium cursor-pointer p-1"
                        >
                          Delete
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        </div>
      )}

      {/* Tags View */}
      {activeTab === 'tags' && (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Create Form */}
          <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs h-fit space-y-4">
            <h3 className="text-sm font-bold text-neutral-800 border-b border-neutral-100 pb-2">
              Add New Tag
            </h3>

            {tagError && (
              <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
                {tagError}
              </div>
            )}

            <form onSubmit={handleCreateTag} className="space-y-3 text-xs">
              <div>
                <label className="block font-semibold text-neutral-700 mb-1">Tag Name *</label>
                <input
                  type="text"
                  placeholder="e.g. Smartphone Comparison"
                  value={tagName}
                  onChange={(e) => setTagName(e.target.value)}
                  required
                  className="w-full rounded-xl border border-neutral-300 px-3 py-2 focus:border-brand-500 focus:outline-hidden"
                />
              </div>

              <div>
                <label className="block font-semibold text-neutral-700 mb-1">Unique Slug</label>
                <input
                  type="text"
                  dir="ltr"
                  placeholder="Optional"
                  value={tagSlug}
                  onChange={(e) => setTagSlug(e.target.value)}
                  className="w-full rounded-xl border border-neutral-300 px-3 py-2 font-mono focus:border-brand-500 focus:outline-hidden"
                />
              </div>

              <Button
                type="submit"
                variant="primary"
                size="sm"
                fullWidth
                loading={tagSubmitting}
                disabled={tagSubmitting || !tagName.trim()}
              >
                Create Tag
              </Button>
            </form>
          </div>

          {/* List Table */}
          <div className="lg:col-span-2 bg-white rounded-2xl border border-neutral-200/80 shadow-2xs overflow-hidden">
            {tagLoading ? (
              <div className="p-12 flex justify-center items-center">
                <Spinner className="size-8 text-brand-600" />
              </div>
            ) : tags.length === 0 ? (
              <div className="p-12 text-center text-neutral-500 text-xs">
                No tags have been created yet.
              </div>
            ) : (
              <table className="w-full text-end text-xs text-neutral-700">
                <thead className="bg-neutral-50/80 text-neutral-500 border-b border-neutral-200">
                  <tr>
                    <th className="px-4 py-3 font-semibold text-start">Tag Name</th>
                    <th className="px-4 py-3 font-semibold text-center">Slug</th>
                    <th className="px-4 py-3 font-semibold text-center">Posts</th>
                    <th className="px-4 py-3 font-semibold text-end">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-neutral-100">
                  {tags.map((t) => (
                    <tr key={t.id} className="hover:bg-neutral-50/60">
                      <td className="px-4 py-3.5 text-start font-medium text-neutral-900">
                        {t.name}
                      </td>
                      <td className="px-4 py-3.5 text-center font-mono text-neutral-500">
                        {t.slug}
                      </td>
                      <td className="px-4 py-3.5 text-center font-mono text-neutral-600">
                        {formatNumber(t.posts_count || 0)}
                      </td>
                      <td className="px-4 py-3.5 text-end">
                        <button
                          type="button"
                          onClick={() => handleDeleteTag(t.id, t.name)}
                          className="text-rose-600 hover:text-rose-800 text-xs font-medium cursor-pointer p-1"
                        >
                          Delete
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        </div>
      )}
    </div>
  );
};
export default AdminBlogCategoriesPage;

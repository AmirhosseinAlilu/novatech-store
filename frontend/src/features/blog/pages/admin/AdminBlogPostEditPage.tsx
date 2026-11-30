import React, { useState, useEffect } from 'react';
import { useParams, useNavigate } from 'react-router';
import { paths } from '@/routes/paths';
import { Button, LinkButton } from '@/components/ui/Button';
import { Spinner } from '@/components/ui/Spinner';
import {
  useAdminBlogPost,
  useAdminBlogCategories,
  useAdminBlogTags,
  useSaveBlogPost,
} from '../../adminQueries';
import { adminBlogApi, type SaveBlogPostPayload } from '../../adminApi';
import { BlockEditor } from '../../components/admin/BlockEditor';
import { SerpPreview } from '../../components/admin/SerpPreview';
import type { ContentBlock } from '../../types';

export const AdminBlogPostEditPage: React.FC = () => {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const isCreate = !id || id === 'create';

  const { data: post, isLoading: postLoading } = useAdminBlogPost(id || '');
  const { data: categories = [] } = useAdminBlogCategories();
  const { data: tags = [] } = useAdminBlogTags();

  const saveMutation = useSaveBlogPost();

  const [title, setTitle] = useState('');
  const [slug, setSlug] = useState('');
  const [excerpt, setExcerpt] = useState('');
  const [categoryId, setCategoryId] = useState<number | ''>('');
  const [selectedTagIds, setSelectedTagIds] = useState<number[]>([]);
  const [status, setStatus] = useState<'draft' | 'published' | 'archived'>('draft');
  const [commentsEnabled, setCommentsEnabled] = useState(true);
  const [metaTitle, setMetaTitle] = useState('');
  const [metaDescription, setMetaDescription] = useState('');
  const [blocks, setBlocks] = useState<ContentBlock[]>([]);
  const [featuredImageUrl, setFeaturedImageUrl] = useState<string | null>(null);
  const [uploadingImage, setUploadingImage] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  useEffect(() => {
    if (post) {
      setTitle(post.title || '');
      setSlug(post.slug || '');
      setExcerpt(post.excerpt || '');
      setCategoryId(post.category?.id || '');
      setSelectedTagIds(post.tags?.map((t) => t.id) || []);
      setStatus(post.status || 'draft');
      setCommentsEnabled(post.comments_enabled ?? true);
      setBlocks(post.blocks || []);
      setFeaturedImageUrl(typeof post.featured_image === 'string' ? post.featured_image : post.featured_image?.url || null);
      setMetaTitle(post.meta_title || '');
      setMetaDescription(post.meta_description || '');
    }
  }, [post]);

  const generateSlugFromTitle = () => {
    if (!title) return;
    const generated = title
      .trim()
      .toLowerCase()
      .replace(/[\s\-_]+/g, '-')
      .replace(/[^a-z0-9-]/g, '')
      .replace(/-+/g, '-')
      .replace(/^-|-$/g, '');
    setSlug(generated);
  };

  const handleFeaturedImageChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    if (isCreate) {
      alert('Please save the post first, then upload the featured image.');
      return;
    }

    try {
      setUploadingImage(true);
      setErrorMessage(null);
      const res = await adminBlogApi.uploadFeaturedImage(id!, file);
      setFeaturedImageUrl(res.url);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to upload featured image';
      setErrorMessage(msg);
    } finally {
      setUploadingImage(false);
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setErrorMessage(null);

    if (!title.trim()) {
      setErrorMessage('Post title is required.');
      return;
    }

    const payload: SaveBlogPostPayload = {
      title,
      slug: slug || undefined,
      excerpt: excerpt || undefined,
      category_id: categoryId ? Number(categoryId) : null,
      tag_ids: selectedTagIds,
      status,
      comments_enabled: commentsEnabled,
      blocks,
      meta_title: metaTitle || undefined,
      meta_description: metaDescription || undefined,
    };

    try {
      await saveMutation.mutateAsync({
        id: isCreate ? undefined : id,
        payload,
      });
      navigate(paths.adminBlogPosts());
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to save post';
      setErrorMessage(msg);
    }
  };

  if (!isCreate && postLoading) {
    return (
      <div className="p-16 flex justify-center items-center">
        <Spinner className="size-8 text-brand-600" />
      </div>
    );
  }

  return (
    <form onSubmit={handleSubmit} className="p-4 md:p-6 max-w-7xl mx-auto space-y-6">
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-neutral-200 pb-5">
        <div>
          <h1 className="text-xl md:text-2xl font-bold text-neutral-900">
            {isCreate ? 'Create New Post' : `Edit Post: ${post?.title || ''}`}
          </h1>
          <p className="text-xs md:text-sm text-neutral-500 mt-1">
            Configure article details, structured content blocks, and SEO metadata
          </p>
        </div>
        <div className="flex items-center gap-2">
          <LinkButton to={paths.adminBlogPosts()} variant="ghost" size="sm">
            Cancel
          </LinkButton>
          <Button
            type="submit"
            variant="primary"
            size="sm"
            loading={saveMutation.isPending}
            disabled={saveMutation.isPending}
          >
            {isCreate ? 'Create Post' : 'Save Changes'}
          </Button>
        </div>
      </div>

      {errorMessage && (
        <div className="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium">
          {errorMessage}
        </div>
      )}

      {/* Grid Layout: Main editor on start, Sidebar settings on end */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Main Column */}
        <div className="lg:col-span-2 space-y-6">
          {/* Basic Details Card */}
          <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs space-y-4">
            <div>
              <label className="block text-xs font-semibold text-neutral-700 mb-1.5">
                Post Title *
              </label>
              <input
                type="text"
                placeholder="e.g. Top 10 Factors When Choosing Your Next Laptop"
                value={title}
                onChange={(e) => setTitle(e.target.value)}
                required
                className="w-full rounded-xl border border-neutral-300 px-3.5 py-2.5 text-sm focus:border-brand-500 focus:outline-hidden"
              />
            </div>

            <div>
              <div className="flex justify-between items-center mb-1.5">
                <label className="block text-xs font-semibold text-neutral-700">
                  Unique Slug
                </label>
                <button
                  type="button"
                  onClick={generateSlugFromTitle}
                  className="text-2xs text-brand-600 hover:text-brand-700 cursor-pointer font-medium"
                >
                  Generate from title
                </button>
              </div>
              <input
                type="text"
                dir="ltr"
                placeholder="slug-example"
                value={slug}
                onChange={(e) => setSlug(e.target.value)}
                className="w-full rounded-xl border border-neutral-300 px-3.5 py-2 text-xs font-mono focus:border-brand-500 focus:outline-hidden"
              />
              <p className="text-2xs text-neutral-400 mt-1">
                Public article URL: /blog/{slug || '...'}
              </p>
            </div>

            <div>
              <label className="block text-xs font-semibold text-neutral-700 mb-1.5">
                Excerpt / Summary
              </label>
              <textarea
                rows={3}
                placeholder="Short summary displayed on blog cards and social shares..."
                value={excerpt}
                onChange={(e) => setExcerpt(e.target.value)}
                className="w-full rounded-xl border border-neutral-300 p-3 text-xs leading-relaxed focus:border-brand-500 focus:outline-hidden"
              />
            </div>
          </div>

          {/* Structured Content Blocks Card */}
          <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs">
            <BlockEditor blocks={blocks} onChange={setBlocks} />
          </div>

          {/* SEO & Meta Tags Card */}
          <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs space-y-4">
            <h3 className="text-sm font-bold text-neutral-800 border-b border-neutral-100 pb-2">
              SEO & Metadata Settings
            </h3>

            <div className="space-y-3">
              <div>
                <label className="block text-xs font-semibold text-neutral-700 mb-1">
                  Custom Meta Title (Optional)
                </label>
                <input
                  type="text"
                  placeholder={title || 'Page meta title'}
                  value={metaTitle}
                  onChange={(e) => setMetaTitle(e.target.value)}
                  className="w-full rounded-xl border border-neutral-300 px-3.5 py-2 text-xs focus:border-brand-500 focus:outline-hidden"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-neutral-700 mb-1">
                  Custom Meta Description (Optional)
                </label>
                <textarea
                  rows={2}
                  placeholder={excerpt || 'Short description shown in search engine results...'}
                  value={metaDescription}
                  onChange={(e) => setMetaDescription(e.target.value)}
                  className="w-full rounded-xl border border-neutral-300 p-2.5 text-xs focus:border-brand-500 focus:outline-hidden"
                />
              </div>
            </div>

            {/* Live SERP Preview */}
            <div className="pt-3">
              <SerpPreview
                title={metaTitle || title}
                slug={slug}
                description={metaDescription || excerpt}
              />
            </div>
          </div>
        </div>

        {/* Sidebar Settings Column */}
        <div className="space-y-6">
          {/* Publication Status Card */}
          <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs space-y-4">
            <h3 className="text-sm font-bold text-neutral-800 border-b border-neutral-100 pb-2">
              Publication Status
            </h3>

            <div>
              <label className="block text-xs text-neutral-600 mb-1">Status</label>
              <select
                value={status}
                onChange={(e) => setStatus(e.target.value as 'draft' | 'published' | 'archived')}
                className="w-full rounded-xl border border-neutral-300 px-3 py-2 text-xs bg-white text-neutral-800 focus:border-brand-500 focus:outline-hidden"
              >
                <option value="draft">Draft (hidden from public)</option>
                <option value="published">Published (live on site & indexed)</option>
                <option value="archived">Archived</option>
              </select>
            </div>

            <div className="pt-2 border-t border-neutral-100">
              <label className="flex items-center gap-2 cursor-pointer text-xs text-neutral-700">
                <input
                  type="checkbox"
                  checked={commentsEnabled}
                  onChange={(e) => setCommentsEnabled(e.target.checked)}
                  className="rounded border-neutral-300 text-brand-600 focus:ring-brand-500"
                />
                <span>Allow user comments on this post</span>
              </label>
            </div>
          </div>

          {/* Featured Image Card */}
          <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs space-y-3">
            <h3 className="text-sm font-bold text-neutral-800 border-b border-neutral-100 pb-2">
              Featured Image
            </h3>

            {featuredImageUrl ? (
              <div className="relative rounded-xl overflow-hidden border border-neutral-200">
                <img src={featuredImageUrl} alt="Featured" className="w-full h-40 object-cover" />
                <button
                  type="button"
                  onClick={() => setFeaturedImageUrl(null)}
                  className="absolute top-2 end-2 bg-rose-600 text-white rounded-full p-1 shadow-md hover:bg-rose-700 cursor-pointer"
                  title="Remove image"
                >
                  <svg className="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                  </svg>
                </button>
              </div>
            ) : (
              <div className="border-2 border-dashed border-neutral-300 rounded-xl p-4 text-center">
                <svg className="size-8 text-neutral-400 mx-auto mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <p className="text-2xs text-neutral-500">Maximum 3 MB (WebP / JPEG / PNG)</p>
              </div>
            )}

            {!isCreate && (
              <label className="block">
                <span className="sr-only">Choose image</span>
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  onChange={handleFeaturedImageChange}
                  disabled={uploadingImage}
                  className="block w-full text-xs text-neutral-500 file:me-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-medium file:bg-neutral-100 file:text-neutral-700 hover:file:bg-neutral-200 cursor-pointer"
                />
              </label>
            )}
            {uploadingImage && <p className="text-2xs text-brand-600">Processing and uploading image...</p>}
          </div>

          {/* Taxonomy: Category & Tags Card */}
          <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs space-y-4">
            <h3 className="text-sm font-bold text-neutral-800 border-b border-neutral-100 pb-2">
              Category & Tags
            </h3>

            <div>
              <label className="block text-xs text-neutral-600 mb-1">Primary Category</label>
              <select
                value={categoryId}
                onChange={(e) => setCategoryId(e.target.value ? Number(e.target.value) : '')}
                className="w-full rounded-xl border border-neutral-300 px-3 py-2 text-xs bg-white text-neutral-800 focus:border-brand-500 focus:outline-hidden"
              >
                <option value="">Uncategorized</option>
                {categories.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label className="block text-xs text-neutral-600 mb-1.5">Related Tags</label>
              <div className="flex flex-wrap gap-1.5 max-h-48 overflow-y-auto p-1">
                {tags.map((t) => {
                  const selected = selectedTagIds.includes(t.id);
                  return (
                    <button
                      key={t.id}
                      type="button"
                      onClick={() => {
                        if (selected) {
                          setSelectedTagIds(selectedTagIds.filter((x) => x !== t.id));
                        } else {
                          setSelectedTagIds([...selectedTagIds, t.id]);
                        }
                      }}
                      className={`text-2xs px-2.5 py-1 rounded-lg border transition-colors cursor-pointer ${
                        selected
                          ? 'bg-brand-50 border-brand-300 text-brand-700 font-semibold'
                          : 'bg-white border-neutral-200 text-neutral-600 hover:bg-neutral-50'
                      }`}
                    >
                      {selected ? `✓ ${t.name}` : `+ ${t.name}`}
                    </button>
                  );
                })}
              </div>
            </div>
          </div>
        </div>
      </div>
    </form>
  );
};
export default AdminBlogPostEditPage;

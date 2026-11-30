import React, { useMemo } from 'react';
import { Link, useParams, useSearchParams } from 'react-router';
import { Container } from '@/components/layout/Container';
import { paths } from '@/routes/paths';
import { useBlogCategories, useBlogPosts } from '../queries';
import { BlogPostCard } from '../components/BlogPostCard';
import { formatNumber } from '@/lib/formatters';
import { Seo } from '@/components/common/Seo';
import { buildListingSeo } from '@/lib/seo';

export const BlogListPage: React.FC = () => {
  const { slug } = useParams<{ slug?: string }>();
  const [searchParams, setSearchParams] = useSearchParams();

  // Determine if on category or tag route based on window/path
  const pathname = window.location.pathname;
  const isCategory = pathname.includes('/blog/category/');
  const isTag = pathname.includes('/blog/tag/');

  const categorySlug = isCategory ? slug : searchParams.get('category') || undefined;
  const tagSlug = isTag ? slug : searchParams.get('tag') || undefined;
  const searchQuery = searchParams.get('q') || undefined;
  const page = parseInt(searchParams.get('page') || '1', 10);

  const queryParams = useMemo(
    () => ({
      category: categorySlug,
      tag: tagSlug,
      q: searchQuery,
      page,
      per_page: 9,
    }),
    [categorySlug, tagSlug, searchQuery, page],
  );

  const { data: postsData, isLoading: isPostsLoading, error } = useBlogPosts(queryParams);
  const { data: categories = [] } = useBlogCategories();

  const posts = postsData?.items || [];
  const meta = postsData?.meta;

  const currentCategory = useMemo(() => {
    if (!categorySlug) return null;
    return categories.find((c) => c.slug === categorySlug);
  }, [categories, categorySlug]);

  const pageTitle = currentCategory
    ? `${currentCategory.name} Articles`
    : tagSlug
      ? `Tagged: ${tagSlug}`
      : 'Blog & Guides';
  const pageDescription =
    currentCategory?.description ||
    'Latest tech news, buying guides, and hands-on product reviews';
  const seoListing = buildListingSeo(window.location.href);

  const handleSearchSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const formData = new FormData(e.currentTarget);
    const q = (formData.get('q') as string)?.trim();
    const nextParams = new URLSearchParams(searchParams);
    if (q) {
      nextParams.set('q', q);
    } else {
      nextParams.delete('q');
    }
    nextParams.delete('page');
    setSearchParams(nextParams);
  };

  const handlePageChange = (newPage: number) => {
    const nextParams = new URLSearchParams(searchParams);
    if (newPage > 1) {
      nextParams.set('page', newPage.toString());
    } else {
      nextParams.delete('page');
    }
    setSearchParams(nextParams);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  return (
    <div className="py-8 md:py-12 bg-neutral-50/50 min-h-screen">
      <Seo
        title={pageTitle}
        description={pageDescription}
        canonical={seoListing.canonical}
        robots={seoListing.robots}
      />
      <Container>
        {/* Header section */}
        <header className="mb-8 md:mb-12 text-center max-w-2xl mx-auto">
          <nav aria-label="Breadcrumb" className="flex items-center justify-center gap-2 text-xs text-neutral-500 mb-4">
            <Link to={paths.home()} className="hover:text-brand-600 transition-colors">Home</Link>
            <span>/</span>
            <Link to={paths.blog()} className="hover:text-brand-600 transition-colors">Blog</Link>
            {currentCategory && (
              <>
                <span>/</span>
                <span className="text-neutral-800 font-medium">{currentCategory.name}</span>
              </>
            )}
            {tagSlug && (
              <>
                <span>/</span>
                <span className="text-neutral-800 font-medium">Tag: {tagSlug}</span>
              </>
            )}
          </nav>

          <h1 className="text-2xl md:text-4xl font-extrabold text-neutral-900 mb-3 tracking-tight">
            {currentCategory ? `${currentCategory.name} Articles` : tagSlug ? `Tagged: ${tagSlug}` : 'Blog & Guides'}
          </h1>
          <p className="text-neutral-600 text-sm md:text-base leading-relaxed">
            {currentCategory?.description || 'Latest tech news, buying guides, and hands-on product reviews'}
          </p>
        </header>

        {/* Filter bar & Search */}
        <div className="mb-8 flex flex-col md:flex-row items-center justify-between gap-4 bg-white p-4 rounded-2xl border border-neutral-200/80 shadow-2xs">
          {/* Categories pills */}
          <div className="flex items-center gap-2 overflow-x-auto w-full md:w-auto pb-2 md:pb-0 scrollbar-none">
            <Link
              to={paths.blog()}
              className={`px-4 py-2 rounded-xl text-xs font-semibold whitespace-nowrap transition-colors ${
                !categorySlug && !tagSlug
                  ? 'bg-brand-600 text-white'
                  : 'bg-neutral-100 hover:bg-neutral-200 text-neutral-700'
              }`}
            >
              All Posts
            </Link>
            {categories.map((cat) => (
              <Link
                key={cat.id}
                to={paths.blogCategory(cat.slug)}
                className={`px-4 py-2 rounded-xl text-xs font-semibold whitespace-nowrap transition-colors ${
                  categorySlug === cat.slug
                    ? 'bg-brand-600 text-white'
                    : 'bg-neutral-100 hover:bg-neutral-200 text-neutral-700'
                }`}
              >
                {cat.name}
              </Link>
            ))}
          </div>

          {/* Search box */}
          <form onSubmit={handleSearchSubmit} className="relative w-full md:w-72">
            <input
              type="search"
              name="q"
              defaultValue={searchQuery || ''}
              placeholder="Search articles..."
              className="w-full bg-neutral-50 rounded-xl border border-neutral-200 ps-4 pe-9 py-2 text-xs text-neutral-800 placeholder:text-neutral-400 focus:outline-hidden focus:border-brand-500 focus:bg-white transition-all"
            />
            <button
              type="submit"
              className="absolute end-2.5 top-1/2 -translate-y-1/2 text-neutral-400 hover:text-brand-600"
              aria-label="Search"
            >
              <svg className="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
              </svg>
            </button>
          </form>
        </div>

        {/* Posts grid */}
        {isPostsLoading ? (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            {[1, 2, 3, 4, 5, 6].map((i) => (
              <div key={i} className="animate-pulse bg-white rounded-2xl border border-neutral-200 p-4 h-96 flex flex-col">
                <div className="bg-neutral-100 rounded-xl aspect-16/10 mb-4" />
                <div className="h-6 bg-neutral-100 rounded-md w-3/4 mb-3" />
                <div className="h-4 bg-neutral-100 rounded-md w-full mb-2" />
                <div className="h-4 bg-neutral-100 rounded-md w-2/3" />
              </div>
            ))}
          </div>
        ) : error ? (
          <div className="text-center py-16 bg-white rounded-2xl border border-neutral-200">
            <p className="text-rose-600 font-medium mb-2">Error loading blog articles</p>
            <p className="text-neutral-500 text-sm">Please check your internet connection and try again.</p>
          </div>
        ) : posts.length === 0 ? (
          <div className="text-center py-16 bg-white rounded-2xl border border-neutral-200">
            <svg className="size-16 text-neutral-300 mx-auto mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z" />
            </svg>
            <h3 className="font-bold text-neutral-900 text-lg mb-1">No articles found</h3>
            <p className="text-neutral-500 text-sm">
              {searchQuery ? `No articles matched "${searchQuery}".` : 'No posts have been published in this category yet.'}
            </p>
          </div>
        ) : (
          <>
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
              {posts.map((post) => (
                <BlogPostCard key={post.id} post={post} />
              ))}
            </div>

            {/* Pagination */}
            {meta && meta.last_page > 1 && (
              <div className="flex items-center justify-center gap-2 pt-10">
                <button
                  type="button"
                  onClick={() => handlePageChange(Math.max(1, page - 1))}
                  disabled={page <= 1}
                  className="px-4 py-2 rounded-xl border border-neutral-200 bg-white text-sm font-medium text-neutral-700 hover:bg-neutral-50 disabled:opacity-40 transition-colors shadow-2xs"
                >
                  Previous page
                </button>
                <span className="text-sm text-neutral-600 px-3">
                  Page {formatNumber(page)} of {formatNumber(meta.last_page)}
                </span>
                <button
                  type="button"
                  onClick={() => handlePageChange(Math.min(meta.last_page, page + 1))}
                  disabled={page >= meta.last_page}
                  className="px-4 py-2 rounded-xl border border-neutral-200 bg-white text-sm font-medium text-neutral-700 hover:bg-neutral-50 disabled:opacity-40 transition-colors shadow-2xs"
                >
                  Next page
                </button>
              </div>
            )}
          </>
        )}
      </Container>
    </div>
  );
};

export default BlogListPage;

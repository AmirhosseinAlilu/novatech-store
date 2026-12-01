import React, { useState } from 'react';
import { Link, useParams } from 'react-router';
import { Container } from '@/components/layout/Container';
import { paths } from '@/routes/paths';
import { useBlogPost } from '../queries';
import { ContentBlockRenderer } from '../components/ContentBlockRenderer';
import { TableOfContents } from '../components/TableOfContents';
import { BlogCommentsSection } from '../components/BlogCommentsSection';
import { formatDate, formatNumber } from '@/lib/formatters';
import { getBlogImageUrl } from '../types';
import { Seo } from '@/components/common/Seo';
import { SmartImage } from '@/components/common/SmartImage';

export const BlogPostPage: React.FC = () => {
  const { slug = '' } = useParams<{ slug: string }>();
  const { data: post, isLoading, error } = useBlogPost(slug);
  const [copied, setCopied] = useState(false);

  const handleShare = () => {
    if (navigator.clipboard) {
      navigator.clipboard.writeText(window.location.href);
      setCopied(true);
      setTimeout(() => setCopied(false), 2500);
    }
  };

  if (isLoading) {
    return (
      <div className="py-12 bg-white min-h-screen">
        <Container className="max-w-4xl">
          <div className="animate-pulse space-y-6">
            <div className="h-4 bg-neutral-100 rounded-md w-1/4" />
            <div className="h-10 bg-neutral-100 rounded-lg w-3/4" />
            <div className="h-6 bg-neutral-100 rounded-md w-1/3" />
            <div className="aspect-16/9 bg-neutral-100 rounded-2xl" />
            <div className="space-y-3 pt-6">
              <div className="h-4 bg-neutral-100 rounded-md w-full" />
              <div className="h-4 bg-neutral-100 rounded-md w-5/6" />
              <div className="h-4 bg-neutral-100 rounded-md w-4/6" />
            </div>
          </div>
        </Container>
      </div>
    );
  }

  if (error || !post) {
    return (
      <div className="py-24 bg-white min-h-screen text-center">
        <Container className="max-w-md">
          <svg className="size-16 text-neutral-300 mx-auto mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={1.5} d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
          </svg>
          <h2 className="text-xl font-bold text-neutral-900 mb-2">Article not found</h2>
          <p className="text-neutral-500 text-sm mb-6">This article may have been removed or its URL has changed.</p>
          <Link
            to={paths.blog()}
            className="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-medium text-sm transition-colors shadow-xs"
          >
            Back to Blog
          </Link>
        </Container>
      </div>
    );
  }

  return (
    <article className="py-8 md:py-12 bg-white min-h-screen">
      <Seo
        seo={post.seo}
        title={post.seo?.title || post.title}
        description={post.seo?.description || post.excerpt}
        canonical={post.seo?.canonical}
        ogImage={getBlogImageUrl(post.featured_image)}
      />
      <Container className="max-w-4xl">
        {/* Breadcrumb */}
        <nav aria-label="Breadcrumb" className="flex items-center gap-2 text-xs text-neutral-500 mb-6 flex-wrap">
          <Link to={paths.home()} className="hover:text-brand-600 transition-colors">Home</Link>
          <span>/</span>
          <Link to={paths.blog()} className="hover:text-brand-600 transition-colors">Blog</Link>
          {post.category && (
            <>
              <span>/</span>
              <Link to={paths.blogCategory(post.category.slug)} className="hover:text-brand-600 transition-colors">
                {post.category.name}
              </Link>
            </>
          )}
          <span>/</span>
          <span className="text-neutral-800 font-medium truncate max-w-xs">{post.title}</span>
        </nav>

        {/* Title */}
        <h1 className="text-2xl md:text-4xl font-extrabold text-neutral-900 mb-6 leading-tight tracking-tight">
          {post.title}
        </h1>

        {/* Meta strip */}
        <div className="flex flex-wrap items-center justify-between gap-4 pb-6 mb-8 border-b border-neutral-100 text-xs text-neutral-500">
          <div className="flex items-center gap-4 flex-wrap">
            {(() => {
              const authorName = typeof post.author === 'string' ? post.author : post.author?.name;
              if (!authorName) return null;
              return (
                <div className="flex items-center gap-2">
                  <span className="size-6 rounded-full bg-brand-100 text-brand-700 flex items-center justify-center font-bold text-2xs">
                    {authorName.slice(0, 1)}
                  </span>
                  <span className="font-medium text-neutral-700">{authorName}</span>
                </div>
              );
            })()}
            <span>•</span>
            <time dateTime={post.published_at || ''}>{formatDate(post.published_at)}</time>
            <span>•</span>
            <span>{formatNumber(post.reading_minutes)} min read</span>
            {post.category && (
              <>
                <span>•</span>
                <Link
                  to={paths.blogCategory(post.category.slug)}
                  className="bg-neutral-100 hover:bg-neutral-200 text-neutral-700 px-2.5 py-1 rounded-full font-medium transition-colors"
                >
                  {post.category.name}
                </Link>
              </>
            )}
          </div>

          {/* Share button */}
          <button
            type="button"
            onClick={handleShare}
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-neutral-200 hover:bg-neutral-50 text-neutral-700 font-medium transition-colors cursor-pointer"
            aria-label="Share article"
          >
            <svg className="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z" />
            </svg>
            <span>{copied ? 'Link copied!' : 'Share'}</span>
          </button>
        </div>

        {/* Featured image */}
        {(() => {
          const featuredImageUrl = getBlogImageUrl(post.featured_image);
          if (!featuredImageUrl) return null;
          return (
            <div className="mb-8 rounded-2xl overflow-hidden aspect-16/9 bg-neutral-100 border border-neutral-200/80 shadow-xs">
              <SmartImage
                src={featuredImageUrl}
                alt={post.featured_image_alt || (typeof post.featured_image === 'object' ? post.featured_image?.alt : null) || post.title}
                aspectRatio="16/9"
                className="size-full"
              />
            </div>
          );
        })()}

        {/* Excerpt callout */}
        {post.excerpt && (
          <div className="p-5 mb-8 bg-neutral-50 rounded-2xl border-s-4 border-brand-500 text-neutral-700 text-base md:text-lg leading-relaxed font-normal">
            {post.excerpt}
          </div>
        )}

        {/* Table of contents */}
        <TableOfContents blocks={post.blocks || []} />

        {/* Content blocks */}
        <ContentBlockRenderer blocks={post.blocks || []} />

        {/* Tags */}
        {post.tags && post.tags.length > 0 && (
          <div className="mt-10 pt-6 border-t border-neutral-100 flex items-center gap-2 flex-wrap">
            <span className="text-xs font-semibold text-neutral-400 ms-1">Tags:</span>
            {post.tags.map((tag) => (
              <Link
                key={tag.id}
                to={paths.blogTag(tag.slug)}
                className="text-xs font-medium bg-neutral-100 hover:bg-neutral-200 text-neutral-700 px-3 py-1.5 rounded-lg transition-colors"
              >
                #{tag.name}
              </Link>
            ))}
          </div>
        )}

        {/* Comments Section */}
        <BlogCommentsSection
          postSlug={post.slug}
          commentsEnabled={post.comments_enabled}
          commentsCount={post.comments_count}
        />
      </Container>
    </article>
  );
};

export default BlogPostPage;

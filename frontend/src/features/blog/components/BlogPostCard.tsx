import React from 'react';
import { Link } from 'react-router';
import { paths } from '@/routes/paths';
import { formatDate, formatNumber } from '@/lib/formatters';
import { SmartImage } from '@/components/common/SmartImage';
import { getBlogImageUrl, type BlogPostItem } from '../types';

interface BlogPostCardProps {
  post: BlogPostItem;
}

export const BlogPostCard: React.FC<BlogPostCardProps> = ({ post }) => {
  const imageUrl = getBlogImageUrl(post.featured_image);
  const imageAlt =
    post.featured_image_alt ||
    (typeof post.featured_image === 'object' && post.featured_image ? post.featured_image.alt : null) ||
    post.title;

  return (
    <article className="group bg-white rounded-2xl border border-neutral-200/80 overflow-hidden hover:shadow-lg hover:border-neutral-300 transition-all duration-300 flex flex-col h-full">
      <Link
        to={paths.blogPost(post.slug)}
        className="block relative aspect-16/10 overflow-hidden bg-neutral-100"
      >
        {imageUrl ? (
          <SmartImage
            src={imageUrl}
            alt={imageAlt}
            aspectRatio="16/10"
            className="size-full"
            imgClassName="group-hover:scale-105 transition-transform duration-500"
          />
        ) : (
          <div className="w-full h-full flex items-center justify-center text-neutral-300">
            <svg className="size-12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path
                strokeLinecap="round"
                strokeLinejoin="round"
                strokeWidth={1.5}
                d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"
              />
            </svg>
          </div>
        )}
        {post.category && (
          <span className="absolute top-3 end-3 bg-white/90 backdrop-blur-sm text-neutral-800 text-xs font-semibold px-2.5 py-1 rounded-full shadow-sm">
            {post.category.name}
          </span>
        )}
      </Link>

      <div className="p-5 flex flex-col flex-1">
        <h3 className="font-bold text-neutral-900 text-lg mb-2 line-clamp-2 group-hover:text-brand-600 transition-colors">
          <Link to={paths.blogPost(post.slug)}>{post.title}</Link>
        </h3>

        {post.excerpt && (
          <p className="text-neutral-600 text-sm line-clamp-3 leading-relaxed mb-4 flex-1">
            {post.excerpt}
          </p>
        )}

        <div className="flex items-center justify-between text-xs text-neutral-500 pt-4 border-t border-neutral-100 mt-auto">
          <div className="flex items-center gap-3">
            <span>{formatDate(post.published_at)}</span>
            <span>•</span>
            <span>{formatNumber(post.reading_minutes)} min read</span>
          </div>

          {post.comments_count > 0 && (
            <div className="flex items-center gap-1">
              <svg className="size-3.5 text-neutral-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={2}
                  d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"
                />
              </svg>
              <span>{formatNumber(post.comments_count)}</span>
            </div>
          )}
        </div>
      </div>
    </article>
  );
};

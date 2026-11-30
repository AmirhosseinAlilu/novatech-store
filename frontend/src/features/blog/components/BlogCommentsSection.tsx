import React, { useState } from 'react';
import { useBlogComments } from '../queries';
import { CommentForm } from './CommentForm';
import { formatDate, formatNumber } from '@/lib/formatters';

interface BlogCommentsSectionProps {
  postSlug: string;
  commentsEnabled: boolean;
  commentsCount: number;
}

export const BlogCommentsSection: React.FC<BlogCommentsSectionProps> = ({
  postSlug,
  commentsEnabled,
  commentsCount,
}) => {
  const [page, setPage] = useState(1);
  const { data, isLoading } = useBlogComments(postSlug, page);

  const comments = data?.items || [];
  const meta = data?.meta;

  return (
    <section aria-label="Post comments" className="mt-12 pt-8 border-t border-neutral-200">
      <div className="flex items-center justify-between mb-8">
        <h3 className="text-xl font-bold text-neutral-900 flex items-center gap-2">
          <span>Comments</span>
          <span className="text-sm font-normal text-neutral-500 bg-neutral-100 px-2.5 py-0.5 rounded-full">
            {formatNumber(commentsCount)}
          </span>
        </h3>
      </div>

      {commentsEnabled ? (
        <CommentForm postSlug={postSlug} />
      ) : (
        <div className="p-4 bg-neutral-50 border border-neutral-200/80 rounded-xl text-neutral-600 text-sm mb-8 text-center">
          Comments are disabled for this post.
        </div>
      )}

      {isLoading ? (
        <div className="space-y-4">
          {[1, 2].map((i) => (
            <div key={i} className="animate-pulse bg-neutral-100 rounded-xl h-24" />
          ))}
        </div>
      ) : comments.length === 0 ? (
        <div className="text-center py-10 bg-neutral-50/50 rounded-2xl border border-dashed border-neutral-200">
          <p className="text-neutral-500 text-sm">
            No comments on this post yet. Be the first to share your thoughts!
          </p>
        </div>
      ) : (
        <div className="space-y-4">
          {comments.map((comment) => (
            <div
              key={comment.id}
              className="bg-white border border-neutral-200/80 rounded-2xl p-5 shadow-2xs"
            >
              <div className="flex items-center justify-between mb-3">
                <div className="flex items-center gap-2">
                  <div className="size-8 rounded-full bg-brand-100 text-brand-700 flex items-center justify-center font-bold text-xs">
                    {(comment.user?.name || 'U').slice(0, 1)}
                  </div>
                  <span className="font-semibold text-sm text-neutral-900">
                    {comment.user?.name || 'User'}
                  </span>
                </div>
                <time className="text-xs text-neutral-400">
                  {formatDate(comment.created_at)}
                </time>
              </div>

              <p className="text-neutral-700 text-sm leading-relaxed whitespace-pre-line">
                {comment.body}
              </p>
            </div>
          ))}

          {meta && meta.last_page > 1 && (
            <div className="flex items-center justify-center gap-2 pt-6">
              <button
                type="button"
                onClick={() => setPage((p) => Math.max(1, p - 1))}
                disabled={page <= 1}
                className="px-3 py-1.5 rounded-lg border border-neutral-200 text-sm text-neutral-600 disabled:opacity-40"
              >
                Previous page
              </button>
              <span className="text-sm text-neutral-500">
                Page {formatNumber(page)} of {formatNumber(meta.last_page)}
              </span>
              <button
                type="button"
                onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
                disabled={page >= meta.last_page}
                className="px-3 py-1.5 rounded-lg border border-neutral-200 text-sm text-neutral-600 disabled:opacity-40"
              >
                Next page
              </button>
            </div>
          )}
        </div>
      )}
    </section>
  );
};

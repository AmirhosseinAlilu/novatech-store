import React, { useState } from 'react';
import { Link } from 'react-router';
import { paths } from '@/routes/paths';
import { useAccountComments, useDeleteOwnComment } from '../queries';
import { formatDate, formatNumber } from '@/lib/formatters';

export const AccountCommentsPage: React.FC = () => {
  const [page, setPage] = useState(1);
  const { data, isLoading, error } = useAccountComments(page);
  const deleteMutation = useDeleteOwnComment();
  const [deletingId, setDeletingId] = useState<number | null>(null);

  const comments = data?.items || [];
  const meta = data?.meta;

  const handleDelete = (id: number) => {
    if (window.confirm('Are you sure you want to delete this comment?')) {
      setDeletingId(id);
      deleteMutation.mutate(id, {
        onSettled: () => setDeletingId(null),
      });
    }
  };

  const getStatusBadge = (status?: string) => {
    switch (status) {
      case 'approved':
        return (
          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
            Approved
          </span>
        );
      case 'rejected':
        return (
          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-rose-100 text-rose-800">
            Rejected
          </span>
        );
      case 'pending':
      default:
        return (
          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">
            Pending Review
          </span>
        );
    }
  };

  return (
    <div className="bg-white rounded-2xl border border-neutral-200/80 p-6 shadow-2xs">
      <div className="flex items-center justify-between pb-6 mb-6 border-b border-neutral-100">
        <div>
          <h1 className="text-xl font-bold text-neutral-900 mb-1">My Comments</h1>
          <p className="text-xs text-neutral-500">
            Comments and feedback you have posted on blog articles
          </p>
        </div>
      </div>

      {isLoading ? (
        <div className="space-y-4">
          {[1, 2, 3].map((i) => (
            <div key={i} className="animate-pulse bg-neutral-100 rounded-xl h-24" />
          ))}
        </div>
      ) : error ? (
        <div className="text-center py-12 text-rose-600 text-sm">
          Failed to load comments. Please try again.
        </div>
      ) : comments.length === 0 ? (
        <div className="text-center py-16">
          <svg
            className="size-16 text-neutral-300 mx-auto mb-4"
            fill="none"
            viewBox="0 0 24 24"
            stroke="currentColor"
          >
            <path
              strokeLinecap="round"
              strokeLinejoin="round"
              strokeWidth={1.5}
              d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"
            />
          </svg>
          <h3 className="font-bold text-neutral-900 text-base mb-1">
            You haven&apos;t posted any comments yet
          </h3>
          <p className="text-neutral-500 text-xs mb-6">
            Explore our blog articles and share your thoughts on tech reviews and buying guides.
          </p>
          <Link
            to={paths.blog()}
            className="inline-flex items-center justify-center px-4 py-2 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-medium text-xs transition-colors shadow-2xs"
          >
            Browse Blog
          </Link>
        </div>
      ) : (
        <div className="space-y-4">
          {comments.map((comment) => (
            <div
              key={comment.id}
              className="border border-neutral-200/80 rounded-xl p-5 hover:border-neutral-300 transition-colors"
            >
              <div className="flex items-center justify-between gap-3 mb-3 flex-wrap">
                <div className="flex items-center gap-3">
                  {getStatusBadge(comment.status)}
                  <time className="text-xs text-neutral-400">
                    {formatDate(comment.created_at)}
                  </time>
                </div>

                <button
                  type="button"
                  onClick={() => handleDelete(comment.id)}
                  disabled={deletingId === comment.id}
                  className="text-xs text-rose-600 hover:text-rose-700 font-medium transition-colors cursor-pointer disabled:opacity-50"
                >
                  {deletingId === comment.id ? 'Deleting...' : 'Delete comment'}
                </button>
              </div>

              {comment.post && (
                <div className="mb-2">
                  <span className="text-xs text-neutral-400 me-1">On article:</span>
                  <Link
                    to={paths.blogPost(comment.post.slug)}
                    className="text-xs font-semibold text-brand-600 hover:underline"
                  >
                    {comment.post.title}
                  </Link>
                </div>
              )}

              <p className="text-neutral-700 text-sm leading-relaxed whitespace-pre-line bg-neutral-50 p-3.5 rounded-lg border border-neutral-100">
                {comment.body}
              </p>

              {comment.status === 'rejected' && comment.rejection_reason && (
                <div className="mt-3 p-3 bg-rose-50 border border-rose-200 rounded-lg text-xs text-rose-800">
                  <span className="font-semibold me-1">Rejection reason:</span>
                  {comment.rejection_reason}
                </div>
              )}
            </div>
          ))}

          {meta && meta.last_page > 1 && (
            <div className="flex items-center justify-center gap-2 pt-6">
              <button
                type="button"
                onClick={() => setPage((p) => Math.max(1, p - 1))}
                disabled={page <= 1}
                className="px-3 py-1.5 rounded-lg border border-neutral-200 text-xs text-neutral-600 disabled:opacity-40"
              >
                Previous page
              </button>
              <span className="text-xs text-neutral-500">
                Page {formatNumber(page)} of {formatNumber(meta.last_page)}
              </span>
              <button
                type="button"
                onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
                disabled={page >= meta.last_page}
                className="px-3 py-1.5 rounded-lg border border-neutral-200 text-xs text-neutral-600 disabled:opacity-40"
              >
                Next page
              </button>
            </div>
          )}
        </div>
      )}
    </div>
  );
};

export default AccountCommentsPage;

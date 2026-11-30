import React, { useState } from 'react';
import { Link } from 'react-router';
import { paths } from '@/routes/paths';
import { useCurrentUser } from '@/features/auth/queries';
import { useCreateBlogComment } from '../queries';
import { formatNumber } from '@/lib/formatters';

interface CommentFormProps {
  postSlug: string;
}

export const CommentForm: React.FC<CommentFormProps> = ({ postSlug }) => {
  const { data: user, isLoading: isAuthLoading } = useCurrentUser();
  const createComment = useCreateBlogComment(postSlug);
  const [body, setBody] = useState('');
  const [submitted, setSubmitted] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const maxLength = 1000;
  const remaining = maxLength - body.length;

  if (isAuthLoading) {
    return <div className="animate-pulse h-32 bg-neutral-100 rounded-xl mb-8" />;
  }

  if (!user) {
    return (
      <div className="bg-neutral-50 border border-neutral-200/80 rounded-2xl p-6 text-center mb-8">
        <p className="text-neutral-700 text-sm mb-4">
          Please sign in to your account to post a comment.
        </p>
        <Link
          to={paths.login()}
          className="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 text-white font-medium text-sm transition-colors shadow-sm"
        >
          Sign In
        </Link>
      </div>
    );
  }

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!body.trim() || createComment.isPending) {
      return;
    }

    setErrorMessage(null);
    createComment.mutate(body.trim(), {
      onSuccess: () => {
        setBody('');
        setSubmitted(true);
      },
      onError: (err: unknown) => {
        let msg = 'Failed to submit comment. Please try again.';
        if (err && typeof err === 'object' && 'response' in err) {
          const res = (err as { response?: { data?: { errors?: Array<{ message?: string }> } } }).response;
          if (res?.data?.errors?.[0]?.message) {
            msg = res.data.errors[0].message;
          }
        }
        setErrorMessage(msg);
      },
    });
  };

  return (
    <form onSubmit={handleSubmit} className="bg-white border border-neutral-200/80 rounded-2xl p-6 mb-8 shadow-xs">
      <h4 className="font-bold text-neutral-900 mb-4 text-base">Leave a comment</h4>

      {submitted && (
        <div className="mb-4 p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-sm flex items-center gap-2">
          <svg className="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
          </svg>
          <span>Your comment has been submitted and will appear once approved by a moderator.</span>
        </div>
      )}

      {errorMessage && (
        <div className="mb-4 p-4 bg-rose-50 border border-rose-200 rounded-xl text-rose-800 text-sm">
          {errorMessage}
        </div>
      )}

      <div className="relative mb-3">
        <textarea
          value={body}
          onChange={(e) => setBody(e.target.value.slice(0, maxLength))}
          placeholder="Share your thoughts on this article..."
          rows={4}
          required
          className="w-full rounded-xl border border-neutral-200 p-4 text-sm text-neutral-900 placeholder:text-neutral-400 focus:outline-hidden focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 transition-all resize-y"
        />
      </div>

      <div className="flex items-center justify-between text-xs text-neutral-500">
        <span>{formatNumber(remaining)} characters remaining</span>

        <button
          type="submit"
          disabled={!body.trim() || createComment.isPending}
          className="px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-700 disabled:opacity-50 text-white font-medium text-sm transition-colors cursor-pointer shadow-xs disabled:cursor-not-allowed"
        >
          {createComment.isPending ? 'Submitting...' : 'Post Comment'}
        </button>
      </div>
    </form>
  );
};

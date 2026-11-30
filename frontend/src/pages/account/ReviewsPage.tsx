import { useState } from 'react';
import { useSearchParams } from 'react-router';
import { useDeleteReview, useOwnReviews, useUpdateReview } from '@/features/reviews/queries';
import { Seo } from '@/components/common/Seo';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { Skeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Pagination } from '@/components/common/Pagination';
import { Rating } from '@/components/common/Rating';
import { StarInput } from '@/features/reviews/components/StarInput';
import { Input } from '@/components/ui/Input';
import { FormField } from '@/components/ui/FormField';
import { toastStore } from '@/stores/toastStore';
import { formatDateTime, formatNumber } from '@/lib/formatters';
import { ApiError } from '@/lib/http';
import { cn } from '@/lib/cn';
import { Edit3, MessageSquare, Trash2 } from 'lucide-react';
import type { OwnReview } from '@/features/reviews/types';

/**
 * The account's own reviews — the customer's words with their moderation
 * status, edit and delete.
 */
export default function ReviewsPage() {
  const [searchParams] = useSearchParams();
  const page = Math.max(1, Number(searchParams.get('page')) || 1);

  const { data, isPending, isError, refetch } = useOwnReviews(page);
  const update = useUpdateReview();
  const destroy = useDeleteReview();
  const [editing, setEditing] = useState<OwnReview | null>(null);
  const [deleting, setDeleting] = useState<OwnReview | null>(null);
  const [editValues, setEditValues] = useState({ rating: 0, title: '', body: '' });
  const [serverErrors, setServerErrors] = useState<Record<string, string[]>>({});

  const reviews = data?.items ?? [];
  const meta = data?.meta;

  const statusLabels = {
    pending: { label: 'Pending Review', tone: 'bg-warning-100 text-warning-800' },
    approved: { label: 'Published', tone: 'bg-success-100 text-success-800' },
    rejected: { label: 'Rejected', tone: 'bg-danger-100 text-danger-800' },
  };

  const startEdit = (review: OwnReview) => {
    setEditing(review);
    setEditValues({ rating: review.rating, title: review.title ?? '', body: review.body });
    setServerErrors({});
  };

  const saveEdit = () => {
    if (!editing) return;
    update.mutate(
      { id: editing.id, ...editValues },
      {
        onSuccess: () => {
          setEditing(null);
          toastStore.getState().success('Review updated.');
        },
        onError: (error) => {
          if (error instanceof ApiError && error.status === 422) {
            setServerErrors(error.fieldErrors);
          } else {
            toastStore.getState().error('Failed to update review.');
          }
        },
      },
    );
  };

  const deleteReview = () => {
    if (!deleting) return;
    destroy.mutate(deleting.id, {
      onSuccess: () => {
        setDeleting(null);
        toastStore.getState().success('Review deleted.');
      },
      onError: () => toastStore.getState().error('Failed to delete review.'),
    });
  };

  return (
    <>
      <Seo title="My Reviews" noindex />
      <div className="flex flex-col gap-4">
        <h1 className="text-xl font-bold">My Reviews</h1>

        {isPending ? (
          <div className="flex flex-col gap-3">
            {Array.from({ length: 3 }).map((_, i) => (
              <Skeleton key={i} className="h-28 w-full rounded-lg" />
            ))}
          </div>
        ) : isError ? (
          <ErrorState title="Failed to load reviews" onRetry={() => refetch()} />
        ) : reviews.length === 0 ? (
          <EmptyState
            icon={<MessageSquare className="size-10" />}
            title="You haven't written any reviews yet"
            description="Your product reviews will appear here."
          />
        ) : (
          <>
            <ul className="flex flex-col gap-3">
              {reviews.map((review) => {
                const status = statusLabels[review.status] ?? statusLabels.pending;
                return (
                  <li key={review.id}>
                    <Card className="p-4">
                      <div className="flex items-start justify-between gap-4">
                        <div className="min-w-0 flex-1">
                          <div className="flex items-center gap-2">
                            <span className="text-sm font-medium">{review.product.name}</span>
                            <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium', status.tone)}>
                              {status.label}
                            </span>
                          </div>
                          <div className="mt-1 flex items-center gap-2 text-xs text-neutral-500">
                            <Rating average={review.rating} size="sm" />
                            <time dateTime={review.updated_at}>{formatDateTime(review.updated_at)}</time>
                          </div>
                          {review.title && <p className="mt-2 font-medium">{review.title}</p>}
                          <p className="mt-1 line-clamp-3 text-sm leading-6 text-neutral-700">{review.body}</p>
                          {review.moderation_reason && (
                            <p className="mt-2 rounded bg-danger-50 px-3 py-2 text-sm text-danger-700">
                              Rejection reason: {review.moderation_reason.label}
                            </p>
                          )}
                        </div>
                        <div className="flex shrink-0 gap-1">
                          <button
                            type="button"
                            onClick={() => startEdit(review)}
                            className="rounded p-1.5 text-neutral-500 hover:bg-neutral-100"
                            aria-label="Edit review"
                          >
                            <Edit3 className="size-4" aria-hidden="true" />
                          </button>
                          <button
                            type="button"
                            onClick={() => setDeleting(review)}
                            className="rounded p-1.5 text-neutral-500 hover:bg-danger-50 hover:text-danger-600"
                            aria-label="Delete review"
                          >
                            <Trash2 className="size-4" aria-hidden="true" />
                          </button>
                        </div>
                      </div>
                    </Card>
                  </li>
                );
              })}
            </ul>

            {meta && meta.last_page > 1 && (
              <div className="mt-4">
                <Pagination currentPage={meta.current_page} lastPage={meta.last_page} />
              </div>
            )}
          </>
        )}
      </div>

      {/* Edit dialog */}
      <Dialog open={editing !== null} onClose={() => setEditing(null)} title="Edit Review">
        <div className="flex flex-col gap-4">
          <FormField label="Rating" required>
            <StarInput value={editValues.rating} onChange={(v) => setEditValues({ ...editValues, rating: v })} />
          </FormField>
          <FormField label="Title (Optional)">
            <Input
              value={editValues.title}
              onChange={(e) => setEditValues({ ...editValues, title: e.target.value })}
              maxLength={120}
            />
          </FormField>
          <FormField label="Review Body" required error={serverErrors.body?.[0]}>
            <textarea
              value={editValues.body}
              onChange={(e) => setEditValues({ ...editValues, body: e.target.value })}
              rows={4}
              className="w-full rounded-md border border-neutral-300 px-3 py-2 text-sm outline-none focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
            />
            <p className="mt-1 text-end text-xs text-neutral-400">
              {formatNumber(editValues.body.length)} / {formatNumber(2000)}
            </p>
          </FormField>
          <div className="flex justify-end gap-3">
            <Button variant="ghost" onClick={() => setEditing(null)}>Cancel</Button>
            <Button loading={update.isPending} onClick={saveEdit} disabled={editValues.body.trim().length < 10}>
              Save Changes
            </Button>
          </div>
        </div>
      </Dialog>

      {/* Delete confirm */}
      <Dialog open={deleting !== null} onClose={() => setDeleting(null)} title="Delete Review">
        <p className="text-sm text-neutral-600">Are you sure you want to delete this review? You can always write a new one later.</p>
        <div className="mt-4 flex justify-end gap-3">
          <Button variant="ghost" onClick={() => setDeleting(null)}>Cancel</Button>
          <Button variant="danger" loading={destroy.isPending} onClick={deleteReview}>
            Delete Review
          </Button>
        </div>
      </Dialog>
    </>
  );
}

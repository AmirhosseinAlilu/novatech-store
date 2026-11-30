import { useEffect, useMemo, useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useNavigate } from 'react-router';
import { useSubmitReview, useUpdateReview, useDeleteReview } from '../queries';
import { useCurrentUser } from '@/features/auth/queries';
import { StarInput } from './StarInput';
import { ImagePicker } from './ImagePicker';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { FormField } from '@/components/ui/FormField';
import { Dialog } from '@/components/ui/Dialog';
import { Badge } from '@/components/ui/Badge';
import { toastStore } from '@/stores/toastStore';
import { paths } from '@/routes/paths';
import { ApiError } from '@/lib/http';
import { formatNumber } from '@/lib/formatters';
import { cn } from '@/lib/cn';
import { Edit3, Lock, ShoppingBag, Trash2 } from 'lucide-react';
import type { OwnReview, ReviewEligibility } from '../types';

interface ReviewFormValues {
  rating: number;
  title: string;
  body: string;
}

/**
 * The card that decides what the customer can do about their own review —
 * login prompt, purchase explanation, edit/delete their existing one, or
 * the form.
 */
export function WriteReviewCard({ slug, eligibility }: { slug: string; eligibility: ReviewEligibility }) {
  const { data: user } = useCurrentUser();
  const navigate = useNavigate();
  const submit = useSubmitReview(slug);
  const update = useUpdateReview();
  const destroy = useDeleteReview();
  const [editing, setEditing] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [serverErrors, setServerErrors] = useState<Record<string, string[]>>({});
  const [images, setImages] = useState<File[]>([]);

  const limits = eligibility.limits;

  const schema = useMemo(
    () =>
      z.object({
        rating: z.number().int().min(1, 'Rating is required').max(5),
        title: z.string().max(limits.title_max).or(z.literal('')),
        body: z
          .string()
          .min(limits.body_min, `At least ${formatNumber(limits.body_min)} characters required`)
          .max(limits.body_max),
      }),
    [limits],
  );

  const form = useForm<ReviewFormValues>({
    resolver: zodResolver(schema),
    defaultValues: { rating: 0, title: '', body: '' },
  });

  const bodyValue = form.watch('body') ?? '';

  // Pre-fill the edit form from the existing review when it opens.
  useEffect(() => {
    if (editing && eligibility.my_review) {
      form.reset({
        rating: eligibility.my_review.rating,
        title: eligibility.my_review.title ?? '',
        body: eligibility.my_review.body,
      });
    }
  }, [editing, eligibility.my_review, form]);

  if (eligibility.reason === 'not_authenticated' || !user) {
    return (
      <Card className="border-neutral-200 p-6 text-center">
        <Lock className="mx-auto size-10 text-neutral-400" aria-hidden="true" />
        <h3 className="mt-3 font-medium">Sign in to write a review</h3>
        <p className="mt-1 text-sm text-neutral-600">
          Please sign in to your account to submit a product review.
        </p>
        <Button
          className="mt-4"
          onClick={() => navigate(`${paths.login()}?redirect=${encodeURIComponent(`/products/${slug}#reviews`)}`)}
        >
          Sign In
        </Button>
      </Card>
    );
  }

  if (eligibility.reason === 'not_purchased') {
    return (
      <Card className="border-neutral-200 p-6 text-center">
        <ShoppingBag className="mx-auto size-10 text-neutral-400" aria-hidden="true" />
        <h3 className="mt-3 font-medium">Verified purchase required</h3>
        <p className="mt-1 text-sm text-neutral-600">
          Only customers who have purchased this item can leave a review.
        </p>
      </Card>
    );
  }

  if (eligibility.reason === 'already_reviewed' && eligibility.my_review && !editing) {
    return <MyReviewCard review={eligibility.my_review} onEdit={() => setEditing(true)} onDelete={() => setDeleteOpen(true)} />;
  }

  const onSubmit = (values: ReviewFormValues) => {
    setServerErrors({});

    const data = new FormData();
    data.set('rating', String(values.rating));
    if (values.title) data.set('title', values.title);
    data.set('body', values.body);
    images.forEach((file, i) => data.append(`images.${i}`, file));

    submit.mutate(data, {
      onSuccess: () => {
        toastStore.getState().success('Your review has been submitted and will appear after moderation.');
        form.reset();
        setImages([]);
        document.getElementById('reviews')?.scrollIntoView({ behavior: 'smooth' });
      },
      onError: (error) => {
        if (error instanceof ApiError && error.status === 422) {
          setServerErrors(error.fieldErrors);
        } else if (error instanceof ApiError && error.status === 409) {
          toastStore.getState().error('You have already reviewed this product.');
        } else if (error instanceof ApiError && error.status === 403) {
          toastStore.getState().error('You must purchase this item before submitting a review.');
        } else {
          toastStore.getState().error('Failed to submit review.');
        }
      },
    });
  };

  const editReview = (values: ReviewFormValues) => {
    if (!eligibility.my_review) return;
    update.mutate(
      { id: eligibility.my_review.id, ...values },
      {
        onSuccess: () => {
          setEditing(false);
          toastStore.getState().success('Review updated and queued for moderation.');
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
    if (!eligibility.my_review) return;
    destroy.mutate(eligibility.my_review.id, {
      onSuccess: () => {
        setDeleteOpen(false);
        toastStore.getState().success('Review deleted.');
      },
      onError: () => toastStore.getState().error('Failed to delete review.'),
    });
  };

  return (
    <>
      <Card className="border-neutral-200 p-6">
        <h3 className="mb-4 font-medium">
          {eligibility.my_review ? 'Edit Your Review' : 'Write a Review'}
        </h3>
        {eligibility.my_review && (
          <p className="mb-4 text-sm text-warning-700">
            Editing your review returns it to moderation and hides it publicly until re-approved.
          </p>
        )}

        <form onSubmit={form.handleSubmit(editing ? editReview : onSubmit)} className="flex flex-col gap-4">
          <FormField label="Rating" required error={form.formState.errors.rating?.message}>
            <StarInput
              value={form.watch('rating')}
              onChange={(v) => form.setValue('rating', v)}
              disabled={submit.isPending || update.isPending}
            />
          </FormField>

          <FormField label="Title (Optional)" error={form.formState.errors.title?.message}>
            <Input
              {...form.register('title')}
              placeholder="Short summary headline for your review"
              maxLength={limits.title_max}
              disabled={submit.isPending || update.isPending}
            />
          </FormField>

          <FormField
            label="Review"
            required
            error={form.formState.errors.body?.message}
            hint={`${formatNumber(limits.body_min)} to ${formatNumber(limits.body_max)} characters`}
          >
            <div>
              <textarea
                {...form.register('body')}
                rows={5}
                placeholder="Share your experience with this product…"
                className="w-full rounded-md border border-neutral-300 px-3 py-2 text-sm outline-none transition-colors focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
                disabled={submit.isPending || update.isPending}
              />
              <p className={cn('mt-1 text-start text-xs', bodyValue.length > limits.body_max ? 'text-danger-600' : 'text-neutral-400')}>
                {formatNumber(bodyValue.length)} / {formatNumber(limits.body_max)}
              </p>
            </div>
          </FormField>

          {!editing && (
            <FormField label="Photos (Optional)" error={serverErrors['images.0']?.[0] ?? serverErrors['images']?.[0]}>
              <ImagePicker
                maxImages={limits.max_images}
                maxKb={limits.max_image_kb}
                onChange={setImages}
                disabled={submit.isPending}
              />
            </FormField>
          )}

          <div className="flex gap-3">
            <Button type="submit" loading={submit.isPending || update.isPending}>
              {eligibility.my_review ? 'Save Changes' : 'Submit Review'}
            </Button>
            {eligibility.my_review && (
              <Button type="button" variant="ghost" onClick={() => setEditing(false)} disabled={update.isPending}>
                Cancel
              </Button>
            )}
          </div>
        </form>
      </Card>

      <Dialog open={deleteOpen} onClose={() => setDeleteOpen(false)} title="Delete Review">
        <p className="text-sm text-neutral-600">Are you sure you want to delete your review? You can submit a new one later.</p>
        <div className="mt-4 flex justify-end gap-3">
          <Button variant="ghost" onClick={() => setDeleteOpen(false)}>Cancel</Button>
          <Button variant="danger" loading={destroy.isPending} onClick={deleteReview}>
            Delete Review
          </Button>
        </div>
      </Dialog>
    </>
  );
}

/**
 * The customer's own review card — with its moderation status.
 */
function MyReviewCard({ review, onEdit, onDelete }: { review: OwnReview; onEdit: () => void; onDelete: () => void }) {
  const statusLabels = {
    pending: { label: 'Pending Review', tone: 'bg-warning-100 text-warning-800' },
    approved: { label: 'Published', tone: 'bg-success-100 text-success-800' },
    rejected: { label: 'Rejected', tone: 'bg-danger-100 text-danger-800' },
  };
  const status = statusLabels[review.status] ?? statusLabels.pending;

  return (
    <Card className="border-neutral-200 p-6">
      <div className="flex items-start justify-between gap-4">
        <div className="flex items-center gap-2">
          <span className="text-sm font-medium">Your Review</span>
          <Badge className={status.tone}>{status.label}</Badge>
        </div>
        <div className="flex gap-1">
          <button
            type="button"
            onClick={onEdit}
            className="rounded p-1.5 text-neutral-500 hover:bg-neutral-100"
            aria-label="Edit review"
          >
            <Edit3 className="size-4" aria-hidden="true" />
          </button>
          <button
            type="button"
            onClick={onDelete}
            className="rounded p-1.5 text-neutral-500 hover:bg-danger-50 hover:text-danger-600"
            aria-label="Delete review"
          >
            <Trash2 className="size-4" aria-hidden="true" />
          </button>
        </div>
      </div>

      <div className="mt-3">
        <div className="flex items-center gap-2">
          <span className="text-lg font-bold">{review.rating}</span>
          <span className="text-xs text-neutral-500">out of 5</span>
        </div>
        {review.title && <p className="mt-1 font-medium">{review.title}</p>}
        <p className="mt-2 whitespace-pre-line text-sm leading-7 text-neutral-700">{review.body}</p>
        {review.images.length > 0 && (
          <div className="mt-3 flex flex-wrap gap-2">
            {review.images.map((img, i) => (
              <img key={i} src={img.thumb_url} alt="" className="size-16 rounded-md object-cover" />
            ))}
          </div>
        )}
        {review.moderation_reason && (
          <p className="mt-3 rounded bg-danger-50 px-3 py-2 text-sm text-danger-700">
            Rejection reason: {review.moderation_reason.label}
          </p>
        )}
      </div>
    </Card>
  );
}

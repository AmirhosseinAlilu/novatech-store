import { Rating } from '@/components/common/Rating';
import { SmartImage } from '@/components/common/SmartImage';
import { BadgeCheck } from 'lucide-react';
import { formatDate } from '@/lib/formatters';
import type { Review } from '../types';

/**
 * One review in the public list — the customer's words plus the metadata
 * that makes them trustworthy.
 *
 * The "Verified Purchase" badge is icon + text, never colour alone — a
 * colour-blind reader must be able to tell a verified purchase from a
 * random comment.
 */
export function ReviewCard({ review, onImageClick }: { review: Review; onImageClick?: (index: number) => void }) {
  return (
    <article className="border-b border-neutral-100 py-4 last:border-0">
      <div className="flex items-center justify-between gap-3">
        <div className="flex items-center gap-2">
          <span className="text-sm font-medium">{review.author.display_name}</span>
          {review.is_verified_purchase && (
            <span className="inline-flex items-center gap-1 rounded-full bg-success-50 px-2 py-0.5 text-xs font-medium text-success-700">
              <BadgeCheck className="size-3" aria-hidden="true" />
              Verified Purchase
            </span>
          )}
        </div>
        <time dateTime={review.created_at} className="text-xs text-neutral-500">
          {formatDate(review.created_at)}
        </time>
      </div>

      <div className="mt-2 flex items-center gap-2">
        <Rating average={review.rating} size="sm" />
        <span className="text-xs text-neutral-500">{review.rating} out of 5</span>
      </div>

      {review.title && <p className="mt-2 font-medium">{review.title}</p>}
      <p className="mt-1 whitespace-pre-line text-sm leading-7 text-neutral-700">{review.body}</p>

      {review.images.length > 0 && (
        <div className="mt-3 flex flex-wrap gap-2">
          {review.images.map((img, i) => (
            <button
              key={i}
              type="button"
              onClick={() => onImageClick?.(i)}
              className="overflow-hidden rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
              aria-label={`Enlarge photo ${i + 1}`}
            >
              <SmartImage
                src={img.thumb_url}
                alt=""
                className="size-16 object-cover"
              />
            </button>
          ))}
        </div>
      )}
    </article>
  );
}

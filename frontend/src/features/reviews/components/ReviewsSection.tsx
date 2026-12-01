import { useEffect, useRef, useState } from 'react';
import { useReviewEligibility, useProductReviews } from '../queries';
import { ReviewCard } from './ReviewCard';
import { WriteReviewCard } from './WriteReviewCard';
import { Rating } from '@/components/common/Rating';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Skeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { Dialog } from '@/components/ui/Dialog';
import { formatNumber } from '@/lib/formatters';
import { resolveMediaUrl } from '@/lib/media';
import { cn } from '@/lib/cn';
import { Star } from 'lucide-react';
import type { Review } from '../types';

/**
 * The product page's reviews section — the summary card, the write card,
 * and the public list.
 *
 * Each part has its own loading state: the summary is cheap and arrives
 * fast, the list streams in pages, and the write card waits for the
 * eligibility check before it knows which of its four faces to show.
 */
export function ReviewsSection({ slug }: { slug: string }) {
  const { data: eligibility } = useReviewEligibility(slug);
  const [filters, setFilters] = useState<{ rating?: number; with_images?: boolean; verified?: boolean; sort: 'newest' | 'rating_desc' | 'rating_asc' }>({
    sort: 'newest',
  });
  const [lightbox, setLightbox] = useState<{ images: NonNullable<Review['images']>; index: number } | null>(null);

  const {
    data,
    isPending,
    isError,
    refetch,
    fetchNextPage,
    hasNextPage,
    isFetchingNextPage,
  } = useProductReviews(slug, filters);

  const summary = data?.pages[0]?.meta.summary;
  const reviews = data?.pages.flatMap((p) => p.items) ?? [];

  const loadMoreRef = useRef<HTMLDivElement>(null);

  // Load more when the trigger scrolls into view — same pattern as the
  // product listing.
  useEffect(() => {
    if (!loadMoreRef.current || !hasNextPage) return;
    const observer = new IntersectionObserver(
      (entries) => {
        if (entries[0]?.isIntersecting) {
          fetchNextPage();
        }
      },
      { rootMargin: '200px' },
    );
    observer.observe(loadMoreRef.current);
    return () => observer.disconnect();
  }, [hasNextPage, fetchNextPage]);

  const applyFilter = (next: typeof filters) => {
    setFilters(next);
    // Focus stays in the section — the list changes, not the page.
    document.getElementById('reviews')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };

  return (
    <section id="reviews" aria-labelledby="reviews-heading" className="scroll-mt-20">
      <h2 id="reviews-heading" className="mb-4 text-xl font-semibold">
        Customer Reviews
      </h2>

      <div className="grid gap-6 lg:grid-cols-3">
        {/* Summary card */}
        <Card className="h-fit p-6 lg:col-span-1">
          {summary ? (
            <>
              <div className="flex items-center gap-4">
                <div className="text-center">
                  <p className="text-3xl font-bold">{formatNumber(summary.average ?? 0)}</p>
                  <Rating average={summary.average} size="sm" className="mt-1" />
                  <p className="mt-1 text-xs text-neutral-500">{formatNumber(summary.count)} {summary.count === 1 ? 'review' : 'reviews'}</p>
                </div>
                <div className="flex-1">
                  {[5, 4, 3, 2, 1].map((stars) => {
                    const count = summary.distribution[String(stars)] ?? 0;
                    const percent = summary.count > 0 ? (count / summary.count) * 100 : 0;
                    return (
                      <button
                        key={stars}
                        type="button"
                        onClick={() => applyFilter({ ...filters, rating: filters.rating === stars ? undefined : stars })}
                        className={cn(
                          'mb-1.5 flex w-full items-center gap-2 rounded p-1 transition-colors',
                          filters.rating === stars && 'bg-brand-50',
                        )}
                        aria-pressed={filters.rating === stars}
                        aria-label={`Filter ${stars} stars: ${formatNumber(count)} reviews`}
                      >
                        <span className="w-6 text-xs">{formatNumber(stars)}</span>
                        <Star className="size-3 fill-warning-500 text-warning-500" aria-hidden="true" />
                        <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-neutral-200">
                          <div className="h-full bg-warning-500" style={{ width: `${percent}%` }} />
                        </div>
                        <span className="w-6 text-end text-xs text-neutral-500">{formatNumber(count)}</span>
                      </button>
                    );
                  })}
                </div>
              </div>
            </>
          ) : (
            <p className="text-sm text-neutral-500">No reviews yet — be the first to review this item.</p>
          )}
        </Card>

        {/* The write card — eligibility decides which face it shows. */}
        <div className="lg:col-span-2">
          {eligibility ? <WriteReviewCard slug={slug} eligibility={eligibility} /> : <Skeleton className="h-40 w-full rounded-lg" />}
        </div>
      </div>

      {/* Filters + sort */}
      <div className="mt-6 flex flex-wrap items-center gap-2">
        <button
          type="button"
          onClick={() => applyFilter({ ...filters, with_images: !filters.with_images })}
          aria-pressed={!!filters.with_images}
          className={cn(
            'rounded-full px-3 py-1.5 text-sm transition-colors',
            filters.with_images ? 'bg-brand-600 text-white' : 'bg-neutral-100 text-neutral-700 hover:bg-neutral-200',
          )}
        >
          With Photos
        </button>
        <button
          type="button"
          onClick={() => applyFilter({ ...filters, verified: !filters.verified })}
          aria-pressed={!!filters.verified}
          className={cn(
            'rounded-full px-3 py-1.5 text-sm transition-colors',
            filters.verified ? 'bg-brand-600 text-white' : 'bg-neutral-100 text-neutral-700 hover:bg-neutral-200',
          )}
        >
          Verified Buyers
        </button>
        <select
          value={filters.sort}
          onChange={(e) => applyFilter({ ...filters, sort: e.target.value as typeof filters.sort })}
          aria-label="Sort reviews"
          className="ms-auto rounded-md border border-neutral-300 bg-white px-3 py-1.5 text-sm outline-none focus:border-brand-500"
        >
          <option value="newest">Newest</option>
          <option value="rating_desc">Highest Rating</option>
          <option value="rating_asc">Lowest Rating</option>
        </select>
      </div>

      {/* The list */}
      {isPending ? (
        <div className="mt-4 flex flex-col gap-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <Skeleton key={i} className="h-32 w-full rounded-lg" />
          ))}
        </div>
      ) : isError ? (
        <ErrorState title="Unable to load reviews" onRetry={() => refetch()} />
      ) : reviews.length === 0 ? (
        <Card className="mt-4 p-6 text-center">
          <p className="text-sm text-neutral-600">No reviews match this filter.</p>
          <Button variant="ghost" className="mt-3" onClick={() => applyFilter({ sort: 'newest' })}>
            Clear Filter
          </Button>
        </Card>
      ) : (
        <div className="mt-4">
          {reviews.map((review) => (
            <ReviewCard
              key={review.id}
              review={review}
              onImageClick={(index) => setLightbox({ images: review.images, index })}
            />
          ))}
          {hasNextPage && (
            <div ref={loadMoreRef} className="py-4 text-center">
              {isFetchingNextPage && <Skeleton className="mx-auto h-20 w-full max-w-2xl rounded-lg" />}
            </div>
          )}
        </div>
      )}

      {/* Lightbox */}
      {lightbox && lightbox.images[lightbox.index] && (
        <Dialog open onClose={() => setLightbox(null)} title={`Photo ${lightbox.index + 1}`}>
          <img
            src={resolveMediaUrl(lightbox.images[lightbox.index]!.url)}
            alt=""
            className="max-h-[70vh] w-full rounded object-contain"
          />
          <div className="mt-3 flex justify-center gap-3">
            <Button
              variant="ghost"
              disabled={lightbox.index === 0}
              onClick={() => setLightbox({ ...lightbox, index: lightbox.index - 1 })}
            >
              Previous
            </Button>
            <Button
              variant="ghost"
              disabled={lightbox.index === lightbox.images.length - 1}
              onClick={() => setLightbox({ ...lightbox, index: lightbox.index + 1 })}
            >
              Next
            </Button>
          </div>
        </Dialog>
      )}
    </section>
  );
}

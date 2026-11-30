import { Skeleton } from '@/components/ui/Skeleton';
import { Card } from '@/components/ui/Card';

/**
 * The card's loading shape.
 *
 * Exactly mirrors the real ProductCard's synchronized slots so the grid does not
 * shift or jump when data finishes loading:
 * - Square 1:1 image
 * - h-11 sm:h-12 title
 * - h-4 brand
 * - h-5 rating
 * - min-h-[3rem] price block
 */
export function ProductCardSkeleton() {
  return (
    <Card className="flex h-full flex-col overflow-hidden">
      <Skeleton className="aspect-square w-full rounded-none" />
      <div className="flex flex-1 flex-col justify-between p-3.5 sm:p-4">
        <div className="flex flex-col gap-1">
          <Skeleton className="h-11 sm:h-12 w-full rounded" />
          <Skeleton className="h-4 w-1/3 rounded" />
        </div>
        <div className="mt-3 flex flex-col gap-2 pt-2 border-t border-neutral-100">
          <Skeleton className="h-5 w-1/2 rounded" />
          <div className="flex flex-col gap-1 min-h-[3rem] justify-end">
            <Skeleton className="h-4 w-1/3 rounded" />
            <Skeleton className="h-6 w-2/3 rounded" />
          </div>
        </div>
      </div>
    </Card>
  );
}

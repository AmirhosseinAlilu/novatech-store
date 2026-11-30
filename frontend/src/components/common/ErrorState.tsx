import { cn } from '@/lib/cn';
import { TriangleAlert } from 'lucide-react';
import { Button } from '@/components/ui/Button';

/**
 * The error state — what a page shows when the API failed.
 *
 * A failure is not a blank screen: the user is told what went wrong,
 * given a retry, and the retry is a real button so the keyboard and
 * the screen reader can reach it. `error` is optional so a caller can show
 * the raw message when it has one and a generic one when it does not.
 */

export interface ErrorStateProps {
  title?: string;
  description?: string;
  onRetry?: () => void;
  retryLabel?: string;
  className?: string;
}

export function ErrorState({
  title = 'Something went wrong',
  description = 'Please try again.',
  onRetry,
  retryLabel = 'Try again',
  className,
}: ErrorStateProps) {
  return (
    <div className={cn('flex flex-col items-center justify-center gap-4 py-16 text-center', className)}>
      <div className="text-danger-300">
        <TriangleAlert className="size-16" aria-hidden="true" />
      </div>
      <div>
        <h2 className="text-lg font-semibold text-neutral-700">{title}</h2>
        <p className="mt-1 text-sm text-neutral-500">{description}</p>
      </div>
      {onRetry && (
        <Button variant="secondary" onClick={onRetry}>
          {retryLabel}
        </Button>
      )}
    </div>
  );
}

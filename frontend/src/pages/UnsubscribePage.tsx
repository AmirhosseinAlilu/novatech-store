import { useState } from 'react';
import { useParams, Link } from 'react-router';
import { useUnsubscribeStatus, useConfirmUnsubscribe } from '@/features/messaging/queries';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Seo } from '@/components/common/Seo';
import { paths } from '@/routes/paths';

export default function UnsubscribePage() {
  const { token } = useParams<{ token: string }>();
  const { data: status, isLoading, isError } = useUnsubscribeStatus(token || '');
  const confirmMutation = useConfirmUnsubscribe();
  const [isSuccess, setIsSuccess] = useState(false);

  const handleUnsubscribe = async () => {
    if (!token) return;
    try {
      await confirmMutation.mutateAsync(token);
      setIsSuccess(true);
    } catch {
      // Error handled by mutation
    }
  };

  return (
    <Container size="sm" className="py-16">
      <Seo title="Unsubscribe from Promotional Messages" />
      <Card className="p-8 text-center">
        <div className="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-primary-50 text-2xl text-primary-600 dark:bg-primary-950/40 dark:text-primary-400">
          ✉
        </div>

        <h1 className="mb-2 text-2xl font-bold tracking-tight text-foreground">
          Unsubscribe from Promotional Messages
        </h1>

        {isLoading ? (
          <p className="py-8 text-sm text-muted-foreground">Verifying unsubscribe link...</p>
        ) : isError || !status ? (
          <div className="flex flex-col items-center gap-4 py-6">
            <p className="text-sm font-medium text-red-600 dark:text-red-400">
              This unsubscribe link is invalid, expired, or malformed.
            </p>
            <Link to={paths.home()}>
              <Button variant="secondary">Back to Store</Button>
            </Link>
          </div>
        ) : isSuccess || !status.granted ? (
          <div className="flex flex-col items-center gap-4 py-6">
            <div className="rounded-full bg-emerald-100 p-2 text-emerald-600 dark:bg-emerald-950/40 dark:text-emerald-400">
              <svg className="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
              </svg>
            </div>
            <p className="text-sm font-semibold text-foreground">
              Subscription for {status.recipient_masked} has been cancelled.
            </p>
            <p className="text-xs text-muted-foreground">
              You will no longer receive promotional SMS messages or special offers on this number. Essential order updates and security codes will still be delivered.
            </p>
            <Link to={paths.home()} className="mt-2">
              <Button variant="secondary">Back to Store</Button>
            </Link>
          </div>
        ) : (
          <div className="flex flex-col items-center gap-6 py-4">
            <p className="text-sm text-muted-foreground">
              You are unsubscribing from promotional SMS offers and store announcements for:
            </p>

            <div className="rounded-lg border border-border bg-muted/40 px-6 py-3 font-mono text-base font-semibold text-foreground">
              {status.recipient_masked}
            </div>

            <p className="text-xs text-muted-foreground">
              By unsubscribing, you won&apos;t receive promotional deals, while transactional order notifications and verification codes remain active.
            </p>

            <Button
              className="w-full bg-red-600 text-white hover:bg-red-700"
              onClick={handleUnsubscribe}
              loading={confirmMutation.isPending}
            >
              Confirm Unsubscribe
            </Button>
          </div>
        )}
      </Card>
    </Container>
  );
}

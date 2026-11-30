import { useEffect,  useRef, useState } from 'react';
import { useNavigate } from 'react-router';
import { useProductQuestions, useAskQuestion } from '../queries';
import { useCurrentUser } from '@/features/auth/queries';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Skeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { EmptyState } from '@/components/common/EmptyState';
import { toastStore } from '@/stores/toastStore';
import { paths } from '@/routes/paths';
import { ApiError } from '@/lib/http';
import { formatNumber, formatDateTime } from '@/lib/formatters';
import { cn } from '@/lib/cn';
import { HelpCircle, Lock, MessageSquare } from 'lucide-react';
import type { Question } from '@/features/reviews/types';

/**
 * The product page's Q&A section — the approved questions, the answers,
 * and the ask form gated by auth.
 */
export function QuestionsSection({ slug }: { slug: string }) {
  const navigate = useNavigate();
  const { data: user } = useCurrentUser();
  const [answeredOnly, setAnsweredOnly] = useState(false);
  const [body, setBody] = useState('');

  const { data, isPending, isError, refetch, fetchNextPage, hasNextPage, isFetchingNextPage } =
    useProductQuestions(slug, { answered: answeredOnly });

  const ask = useAskQuestion(slug);
  const questions = data?.pages.flatMap((p) => p.items) ?? [];
  const limits = data?.pages[0]?.meta.limits;

  const loadMoreRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!loadMoreRef.current || !hasNextPage) return;
    const observer = new IntersectionObserver(
      (entries) => { if (entries[0]?.isIntersecting) fetchNextPage(); },
      { rootMargin: '200px' },
    );
    observer.observe(loadMoreRef.current);
    return () => observer.disconnect();
  }, [hasNextPage, fetchNextPage]);

  const submit = () => {
    const trimmed = body.trim();
    if (trimmed.length < (limits?.body_min ?? 10)) {
      toastStore.getState().error(`Please enter at least ${formatNumber(limits?.body_min ?? 10)} characters.`);
      return;
    }

    ask.mutate(trimmed, {
      onSuccess: () => {
        setBody('');
        toastStore.getState().success('Your question has been submitted and will appear once approved.');
      },
      onError: (error) => {
        if (error instanceof ApiError && error.status === 409) {
          toastStore.getState().error('You have already submitted this question.');
        } else if (error instanceof ApiError && error.status === 422) {
          toastStore.getState().error('Question text is invalid.');
        } else {
          toastStore.getState().error('Failed to submit question.');
        }
      },
    });
  };

  return (
    <section id="questions" aria-labelledby="questions-heading" className="scroll-mt-20">
      <h2 id="questions-heading" className="mb-4 flex items-center gap-2 text-xl font-semibold">
        <HelpCircle className="size-5" aria-hidden="true" />
        Q&amp;A
      </h2>

      {/* Ask form */}
      {!user ? (
        <Card className="border-neutral-200 p-4">
          <div className="flex items-center gap-3">
            <Lock className="size-5 shrink-0 text-neutral-400" aria-hidden="true" />
            <p className="flex-1 text-sm text-neutral-600">Sign in to ask a question about this product.</p>
            <Button
              variant="secondary"
              size="sm"
              onClick={() => navigate(`${paths.login()}?redirect=${encodeURIComponent(`/products/${slug}#questions`)}`)}
            >
              Sign In
            </Button>
          </div>
        </Card>
      ) : (
        <Card className="border-neutral-200 p-4">
          <div className="flex gap-2">
            <textarea
              value={body}
              onChange={(e) => setBody(e.target.value)}
              placeholder={`Ask a question (minimum ${formatNumber(limits?.body_min ?? 10)} characters)…`}
              rows={2}
              maxLength={limits?.body_max ?? 500}
              className="flex-1 rounded-md border border-neutral-300 px-3 py-2 text-sm outline-none transition-colors focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
            />
            <div className="flex flex-col justify-between">
              <Button
                size="sm"
                loading={ask.isPending}
                disabled={body.trim().length < (limits?.body_min ?? 10)}
                onClick={submit}
              >
                Submit
              </Button>
              <p className={cn('text-end text-xs', body.length > (limits?.body_max ?? 500) ? 'text-danger-600' : 'text-neutral-400')}>
                {formatNumber(body.length)} / {formatNumber(limits?.body_max ?? 500)}
              </p>
            </div>
          </div>
        </Card>
      )}

      {/* Filter */}
      <label className="mt-4 flex items-center gap-2 text-sm text-neutral-700">
        <input
          type="checkbox"
          checked={answeredOnly}
          onChange={(e) => setAnsweredOnly(e.target.checked)}
          className="size-4 rounded border-neutral-300 text-brand-600 focus:ring-brand-500"
        />
        Answered only
      </label>

      {/* The list */}
      {isPending ? (
        <div className="mt-4 flex flex-col gap-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <Skeleton key={i} className="h-24 w-full rounded-lg" />
          ))}
        </div>
      ) : isError ? (
        <ErrorState title="Failed to load questions" onRetry={() => refetch()} />
      ) : questions.length === 0 ? (
        <EmptyState
          icon={<MessageSquare className="size-10" />}
          title="No questions yet"
          description="Be the first to ask a question."
        />
      ) : (
        <div className="mt-4 flex flex-col gap-4">
          {questions.map((q) => (
            <QuestionCard key={q.id} question={q} />
          ))}
          {hasNextPage && (
            <div ref={loadMoreRef} className="py-4 text-center">
              {isFetchingNextPage && <Skeleton className="mx-auto h-20 w-full max-w-2xl rounded-lg" />}
            </div>
          )}
        </div>
      )}
    </section>
  );
}

function QuestionCard({ question }: { question: Question }) {
  return (
    <Card className="p-4">
      <p className="text-sm leading-7 text-neutral-800">{question.body}</p>
      <div className="mt-1 flex items-center justify-between text-xs text-neutral-500">
        <span>{question.author.display_name}</span>
        <time dateTime={question.created_at}>{formatDateTime(question.created_at)}</time>
      </div>

      {question.answers.length > 0 && (
        <div className="mt-3 border-s-2 border-brand-200 ps-3">
          {question.answers.map((answer) => (
            <div key={answer.id} className="mt-3 first:mt-0">
              <p className="text-xs font-medium text-brand-700">Store Answer</p>
              <p className="mt-1 text-sm leading-7 text-neutral-700">{answer.body}</p>
              <time dateTime={answer.created_at} className="mt-0.5 text-xs text-neutral-500">
                {formatDateTime(answer.created_at)}
              </time>
            </div>
          ))}
        </div>
      )}
    </Card>
  );
}

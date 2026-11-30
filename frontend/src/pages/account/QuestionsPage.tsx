import { useState } from 'react';
import { useSearchParams } from 'react-router';
import { useDeleteQuestion, useOwnQuestions } from '@/features/questions/queries';
import { Seo } from '@/components/common/Seo';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { Skeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Pagination } from '@/components/common/Pagination';
import { toastStore } from '@/stores/toastStore';
import { formatDateTime } from '@/lib/formatters';
import { cn } from '@/lib/cn';
import { HelpCircle, Trash2 } from 'lucide-react';
import type { OwnQuestion } from '@/features/reviews/types';

/**
 * The account's own questions — with their answers and moderation status.
 */
export default function QuestionsPage() {
  const [searchParams] = useSearchParams();
  const page = Math.max(1, Number(searchParams.get('page')) || 1);

  const { data, isPending, isError, refetch } = useOwnQuestions(page);
  const destroy = useDeleteQuestion();
  const [deleting, setDeleting] = useState<OwnQuestion | null>(null);

  const questions = data?.items ?? [];
  const meta = data?.meta;

  const statusLabels = {
    pending: { label: 'Pending Review', tone: 'bg-warning-100 text-warning-800' },
    approved: { label: 'Published', tone: 'bg-success-100 text-success-800' },
    rejected: { label: 'Rejected', tone: 'bg-danger-100 text-danger-800' },
  };

  const deleteQuestion = () => {
    if (!deleting) return;
    destroy.mutate(deleting.id, {
      onSuccess: () => {
        setDeleting(null);
        toastStore.getState().success('Question deleted.');
      },
      onError: () => toastStore.getState().error('Failed to delete question.'),
    });
  };

  return (
    <>
      <Seo title="My Questions" noindex />
      <div className="flex flex-col gap-4">
        <h1 className="text-xl font-bold">My Questions</h1>

        {isPending ? (
          <div className="flex flex-col gap-3">
            {Array.from({ length: 3 }).map((_, i) => (
              <Skeleton key={i} className="h-24 w-full rounded-lg" />
            ))}
          </div>
        ) : isError ? (
          <ErrorState title="Failed to load questions" onRetry={() => refetch()} />
        ) : questions.length === 0 ? (
          <EmptyState
            icon={<HelpCircle className="size-10" />}
            title="You haven't asked any questions yet"
            description="Your product questions will appear here."
          />
        ) : (
          <>
            <ul className="flex flex-col gap-3">
              {questions.map((question) => {
                const status = statusLabels[question.status] ?? statusLabels.pending;
                return (
                  <li key={question.id}>
                    <Card className="p-4">
                      <div className="flex items-start justify-between gap-4">
                        <div className="min-w-0 flex-1">
                          <div className="flex items-center gap-2">
                            <span className="text-sm font-medium">{question.product.name}</span>
                            <span className={cn('inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium', status.tone)}>
                              {status.label}
                            </span>
                            {question.answered && (
                              <span className="inline-flex items-center gap-1 rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700">
                                Answered
                              </span>
                            )}
                          </div>
                          <p className="mt-2 text-sm leading-6 text-neutral-800">{question.body}</p>
                          <p className="mt-1 text-xs text-neutral-500">
                            <time dateTime={question.created_at}>{formatDateTime(question.created_at)}</time>
                          </p>

                          {question.answers.length > 0 && (
                            <div className="mt-3 border-s-2 border-brand-200 ps-3">
                              {question.answers.map((answer) => (
                                <div key={answer.id} className="mt-2 first:mt-0">
                                  <p className="text-xs font-medium text-brand-700">Store Reply</p>
                                  <p className="mt-1 text-sm leading-6 text-neutral-700">{answer.body}</p>
                                </div>
                              ))}
                            </div>
                          )}

                          {question.moderation_reason && (
                            <p className="mt-2 rounded bg-danger-50 px-3 py-2 text-sm text-danger-700">
                              Rejection reason: {question.moderation_reason.label}
                            </p>
                          )}
                        </div>
                        <button
                          type="button"
                          onClick={() => setDeleting(question)}
                          className="shrink-0 rounded p-1.5 text-neutral-500 hover:bg-danger-50 hover:text-danger-600"
                          aria-label="Delete question"
                        >
                          <Trash2 className="size-4" aria-hidden="true" />
                        </button>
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

      <Dialog open={deleting !== null} onClose={() => setDeleting(null)} title="Delete Question">
        <p className="text-sm text-neutral-600">
          Are you sure you want to delete this question? Any answers to it will also be deleted.
        </p>
        <div className="mt-4 flex justify-end gap-3">
          <Button variant="ghost" onClick={() => setDeleting(null)}>Cancel</Button>
          <Button variant="danger" loading={destroy.isPending} onClick={deleteQuestion}>
            Delete Question
          </Button>
        </div>
      </Dialog>
    </>
  );
}

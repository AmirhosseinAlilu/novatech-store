import { useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router';
import {
  useDeleteNotification,
  useMarkAllNotificationsRead,
  useMarkNotificationRead,
  useNotifications,
} from '@/features/notifications/queries';
import { isSafeInternalUrl } from '@/features/notifications/safeUrl';
import { Seo } from '@/components/common/Seo';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Skeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Pagination } from '@/components/common/Pagination';
import { formatDateTime } from '@/lib/formatters';
import { toastStore } from '@/stores/toastStore';
import { cn } from '@/lib/cn';
import { Bell, Check, CheckCheck, Trash2 } from 'lucide-react';
import type { ShopNotification } from '@/features/notifications/types';

/**
 * The bell's page — the customer's own notifications.
 *
 * A notification's `url` only navigates if `isSafeInternalUrl` says it is a
 * relative shop path — a notification's job is to bring the customer back
 * inside the store, never to send them somewhere else.
 */
export default function NotificationsPage() {
  const navigate = useNavigate();
  const [searchParams, setSearchParams] = useSearchParams();
  const unreadOnly = searchParams.get('unread') === '1';
  const page = Math.max(1, Number(searchParams.get('page')) || 1);

  const { data, isPending, isError, refetch, isFetching } = useNotifications({ page, unread: unreadOnly });
  const markRead = useMarkNotificationRead();
  const markAll = useMarkAllNotificationsRead();
  const destroy = useDeleteNotification();
  const [deletingId, setDeletingId] = useState<string | null>(null);

  const notifications = data?.items ?? [];
  const meta = data?.meta;

  const setUnreadOnly = (value: boolean) => {
    const params = new URLSearchParams(searchParams);
    if (value) params.set('unread', '1');
    else params.delete('unread');
    params.delete('page');
    setSearchParams(params, { replace: true });
  };

  const open = (notification: ShopNotification) => {
    if (notification.read_at === null) {
      markRead.mutate(notification.id);
    }
    if (notification.url && isSafeInternalUrl(notification.url)) {
      navigate(notification.url);
    }
  };

  return (
    <>
      <Seo title="Notifications" noindex />
      <div className="flex flex-col gap-4">
        <div className="flex items-center justify-between">
          <h1 className="text-xl font-bold">Notifications</h1>
          <div className="flex gap-2">
            <Button
              variant={unreadOnly ? 'primary' : 'ghost'}
              size="sm"
              onClick={() => setUnreadOnly(!unreadOnly)}
              aria-pressed={unreadOnly}
            >
              Unread only
            </Button>
            {notifications.some((n) => n.read_at === null) && (
              <Button
                variant="secondary"
                size="sm"
                loading={markAll.isPending}
                onClick={() => markAll.mutate()}
              >
                <CheckCheck className="size-4" aria-hidden="true" />
                Mark all as read
              </Button>
            )}
          </div>
        </div>

        {isPending ? (
          <div className="flex flex-col gap-3">
            {Array.from({ length: 4 }).map((_, i) => (
              <Skeleton key={i} className="h-20 w-full rounded-lg" />
            ))}
          </div>
        ) : isError ? (
          <ErrorState title="Failed to load notifications" onRetry={() => refetch()} />
        ) : notifications.length === 0 ? (
          <EmptyState
            icon={<Bell className="size-10" />}
            title={unreadOnly ? 'No unread notifications' : 'No notifications yet'}
            description="Order and payment updates will appear here."
          />
        ) : (
          <>
            <ul className="flex flex-col gap-3" aria-busy={isFetching}>
              {notifications.map((n) => (
                <NotificationRow
                  key={n.id}
                  notification={n}
                  onOpen={() => open(n)}
                  onDelete={() => {
                    setDeletingId(n.id);
                    destroy.mutate(n.id, {
                      onSettled: () => setDeletingId(null),
                      onError: () => toastStore.getState().error('Failed to delete notification.'),
                    });
                  }}
                  deleting={deletingId === n.id}
                />
              ))}
            </ul>

            {meta && meta.last_page > 1 && (
              <div className="mt-4">
                <Pagination currentPage={meta.current_page} lastPage={meta.last_page} />
              </div>
            )}
          </>
        )}
      </div>
    </>
  );
}

function NotificationRow({
  notification,
  onOpen,
  onDelete,
  deleting,
}: {
  notification: ShopNotification;
  onOpen: () => void;
  onDelete: () => void;
  deleting: boolean;
}) {
  const unread = notification.read_at === null;
  const canOpen = !!notification.url;

  return (
    <li>
      <Card
        className={cn(
          'flex items-start gap-3 p-4 transition-colors',
          unread && 'border-brand-300 bg-brand-50',
          canOpen && 'cursor-pointer hover:shadow-sm',
        )}
        role={canOpen ? 'button' : undefined}
        tabIndex={canOpen ? 0 : undefined}
        onClick={canOpen ? onOpen : undefined}
        onKeyDown={canOpen ? (e) => { if (e.key === 'Enter') onOpen(); } : undefined}
      >
        {unread && (
          <span
            className="mt-1.5 flex size-2.5 shrink-0 rounded-full bg-brand-600"
            aria-label="Unread notification"
            role="img"
          />
        )}
        <div className="min-w-0 flex-1">
          <p className={cn('text-sm', unread && 'font-medium')}>
            {notification.title}
          </p>
          <p className="mt-1 text-sm text-neutral-600">{notification.body}</p>
          <p className="mt-1.5 flex items-center gap-2 text-xs text-neutral-500">
            <time dateTime={notification.created_at}>{formatDateTime(notification.created_at)}</time>
            {notification.data.order_number && (
              <span className="text-neutral-400">· {notification.data.order_number}</span>
            )}
          </p>
        </div>
        <div className="flex shrink-0 gap-1">
          {unread && (
            <span className="mt-1 flex items-center gap-1 rounded-full bg-brand-100 px-2 py-0.5 text-xs font-medium text-brand-700">
              <Check className="size-3" aria-hidden="true" />
              New
            </span>
          )}
          <button
            type="button"
            onClick={(e) => {
              e.stopPropagation();
              onDelete();
            }}
            disabled={deleting}
            className="rounded p-1.5 text-neutral-400 hover:bg-danger-50 hover:text-danger-600 disabled:opacity-50"
            aria-label="Delete notification"
          >
            <Trash2 className="size-4" aria-hidden="true" />
          </button>
        </div>
      </Card>
    </li>
  );
}

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { notificationsApi } from './api';
import { useCurrentUser } from '@/features/auth/queries';

/**
 * The bell's query surface — the badge's count and the list page's data.
 */

export const notificationKeys = {
  all: ['notifications'] as const,
  list: (params: { page?: number; unread?: boolean }) => [...notificationKeys.all, 'list', params] as const,
  unreadCount: () => [...notificationKeys.all, 'unread-count'] as const,
};

/**
 * The unread count — polled every 60s ONLY while the tab is visible, and
 * refetched on focus. A guest gets no polling at all (their count is 0).
 */
export function useUnreadCount() {
  const { data: user } = useCurrentUser();

  return useQuery({
    queryKey: notificationKeys.unreadCount(),
    queryFn: notificationsApi.unreadCount,
    enabled: !!user,
    refetchInterval: 60_000,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: true,
    retry: (failureCount, error: unknown) => {
      if (error instanceof Error && 'status' in error && (error as { status?: number }).status === 401) {
        return false;
      }
      return failureCount < 2;
    },
  });
}

/**
 * The notification list — paginated and filterable by unread.
 */
export function useNotifications(params: { page?: number; unread?: boolean }) {
  return useQuery({
    queryKey: notificationKeys.list(params),
    queryFn: () => notificationsApi.list(params),
    placeholderData: (previous) => previous,
  });
}

/** Mark one notification read. */
export function useMarkNotificationRead() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => notificationsApi.markRead(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: notificationKeys.all });
    },
  });
}

/** Mark all notifications read. */
export function useMarkAllNotificationsRead() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: () => notificationsApi.markAllRead(),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: notificationKeys.all });
    },
  });
}

/** Delete a notification — optimistically removes, rolls back on error. */
export function useDeleteNotification() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => notificationsApi.destroy(id),
    onMutate: async (id) => {
      await queryClient.cancelQueries({ queryKey: notificationKeys.all });
      const previous = queryClient.getQueriesData({ queryKey: notificationKeys.list({}) });
      queryClient.setQueriesData(
        { queryKey: notificationKeys.list({}) },
        (old: { items: Array<{ id: string }> } | undefined) =>
          old ? { ...old, items: old.items.filter((n) => n.id !== id) } : old,
      );
      return { previous };
    },
    onError: (_err, _id, context) => {
      context?.previous?.forEach(([key, data]) => queryClient.setQueryData(key, data));
    },
    onSettled: () => {
      queryClient.invalidateQueries({ queryKey: notificationKeys.all });
    },
  });
}

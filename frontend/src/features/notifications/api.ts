import { http } from '@/lib/http';
import type { ApiResponse, PaginationMeta } from '@/types/api';
import type { ShopNotification } from './types';

export interface NotificationListResult {
  items: ShopNotification[];
  meta: PaginationMeta;
}

/**
 * The bell's API surface — the caller's own notifications only.
 */
export const notificationsApi = {
  list: (params: { page?: number; unread?: boolean }): Promise<NotificationListResult> =>
    http
      .get<ApiResponse<ShopNotification[]>>('/notifications', {
        params: { page: params.page, unread: params.unread ? 1 : undefined },
      })
      .then((res) => ({
        items: res.data.data ?? [],
        meta: res.data.meta as PaginationMeta,
      })),

  unreadCount: () =>
    http
      .get<ApiResponse<{ count: number }>>('/notifications/unread-count')
      .then((res) => res.data.data?.count ?? 0),

  markRead: (id: string) => http.post(`/notifications/${id}/read`).then(() => undefined),

  markAllRead: () => http.post('/notifications/read-all').then(() => undefined),

  destroy: (id: string) => http.delete(`/notifications/${id}`).then(() => undefined),
};

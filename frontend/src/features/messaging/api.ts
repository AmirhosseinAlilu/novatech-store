import { http, requestWithCsrf } from '@/lib/http';
import type { User } from '@/features/auth/types';
import type {
  AdminOverviewKpi,
  AdminSmsMessage,
  AdminSuppression,
  PreferenceItem,
  StockAlertItem,
  UnsubscribeStatus,
} from './types';

export const messagingApi = {
  // Account Preferences
  getPreferences: () =>
    http.get<{ data: PreferenceItem[] | { preferences: PreferenceItem[] } }>('/account/preferences').then((res) => {
      const data = res.data.data;
      if (Array.isArray(data)) return data;
      if (data && typeof data === 'object' && 'preferences' in data && Array.isArray((data as { preferences: PreferenceItem[] }).preferences)) {
        return (data as { preferences: PreferenceItem[] }).preferences;
      }
      return [] as PreferenceItem[];
    }),

  updatePreferences: (preferences: Array<{ channel: string; purpose: string; granted: boolean }>) =>
    requestWithCsrf<{ data: PreferenceItem[] | { preferences: PreferenceItem[] } }>({
      method: 'PUT',
      url: '/account/preferences',
      data: { preferences },
    }).then((res) => {
      const data = res.data.data;
      if (Array.isArray(data)) return data;
      if (data && typeof data === 'object' && 'preferences' in data && Array.isArray((data as { preferences: PreferenceItem[] }).preferences)) {
        return (data as { preferences: PreferenceItem[] }).preferences;
      }
      return [] as PreferenceItem[];
    }),

  // Phone Management
  requestPhoneOtp: (phone: string) =>
    requestWithCsrf<{ data: { session_id: string; message: string; resend_available_in: number } }>({
      method: 'POST',
      url: '/account/phone/otp',
      data: { phone },
    }).then((res) => res.data.data),

  confirmPhoneChange: (data: {
    code: string;
    step_up_method?: 'password' | 'old_otp';
    password?: string;
    old_code?: string;
  }) =>
    requestWithCsrf<{ data: { user: User; message: string } }>({
      method: 'POST',
      url: '/account/phone/confirm',
      data,
    }).then((res) => res.data.data),

  unlinkPhone: () =>
    requestWithCsrf<{ data: { message: string } }>({
      method: 'DELETE',
      url: '/account/phone',
    }).then((res) => res.data.data),

  updateCredentials: (data: {
    name?: string;
    email?: string;
    password?: string;
    current_password?: string;
    code?: string;
  }) =>
    requestWithCsrf<{ data: { user: User; message: string } | User }>({
      method: 'PUT',
      url: '/account/credentials',
      data,
    }).then((res) => {
      const d = res.data.data;
      if (d && typeof d === 'object' && 'user' in d) {
        return (d as { user: User }).user;
      }
      return d as User;
    }),

  // Back-in-Stock Alerts
  subscribeStockAlert: (productId: number, phone?: string, variantId?: number) =>
    requestWithCsrf<{ data: StockAlertItem }>({
      method: 'POST',
      url: '/stock-alerts',
      data: {
        product_id: productId,
        ...(phone ? { phone } : {}),
        ...(variantId ? { variant_id: variantId } : {}),
      },
    }).then((res) => res.data.data),

  getStockAlerts: () =>
    http.get<{ data: StockAlertItem[] }>('/stock-alerts').then((res) => res.data.data),

  deleteStockAlert: (id: number) =>
    requestWithCsrf<{ data: { id: number; status: string } }>({
      method: 'DELETE',
      url: `/stock-alerts/${id}`,
    }).then((res) => res.data.data),

  // Public Unsubscribe
  getUnsubscribeStatus: (token: string) =>
    http.get<{ data: UnsubscribeStatus }>(`/unsubscribe/${token}`).then((res) => res.data.data),

  confirmUnsubscribe: (token: string) =>
    requestWithCsrf<{ data: { message: string; channel: string; recipient_masked: string } }>({
      method: 'POST',
      url: `/unsubscribe/${token}`,
    }).then((res) => res.data.data),

  // Admin Messaging
  getAdminOverview: () =>
    http.get<{ data: AdminOverviewKpi }>('/admin/messaging/overview').then((res) => res.data.data),

  getAdminSettings: () =>
    http.get<{ data: Record<string, unknown> }>('/admin/messaging/settings').then((res) => res.data.data),

  updateAdminSettings: (settings: Record<string, unknown>) =>
    requestWithCsrf<{ data: Record<string, unknown> }>({
      method: 'PUT',
      url: '/admin/messaging/settings',
      data: { settings },
    }).then((res) => res.data.data),

  getAdminOutbox: (params?: Record<string, unknown>) =>
    http.get<{ data: AdminSmsMessage[]; meta?: Record<string, unknown> }>('/admin/messaging/sms', { params }).then((res) => res.data),

  resendSms: (id: number) =>
    requestWithCsrf<{ data: AdminSmsMessage }>({
      method: 'POST',
      url: `/admin/messaging/sms/${id}/resend`,
    }).then((res) => res.data.data),

  getAdminSuppressions: (params?: Record<string, unknown>) =>
    http.get<{ data: AdminSuppression[]; meta?: Record<string, unknown> }>('/admin/messaging/suppressions', { params }).then((res) => res.data),

  storeAdminSuppression: (channel: string, recipient: string, reason = 'verbal_staff_request') =>
    requestWithCsrf<{ data: AdminSuppression }>({
      method: 'POST',
      url: '/admin/messaging/suppressions',
      data: { channel, recipient, reason },
    }).then((res) => res.data.data),

  deleteAdminSuppression: (id: number) =>
    requestWithCsrf<{ data: { message: string } }>({
      method: 'DELETE',
      url: `/admin/messaging/suppressions/${id}`,
    }).then((res) => res.data.data),

  adminUnlinkUserPhone: (userId: number, reason: string) =>
    requestWithCsrf<{ data: { message: string } }>({
      method: 'POST',
      url: `/admin/users/${userId}/unlink-phone`,
      data: { reason },
    }).then((res) => res.data.data),
};

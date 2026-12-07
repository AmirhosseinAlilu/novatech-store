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

interface RawAdminOverviewPayload extends Partial<AdminOverviewKpi> {
  enabled?: boolean;
  driver?: string;
  sent_today?: number;
  daily_cap?: number;
  sent_24h?: number;
  failed_24h?: number;
  active_suppressions?: number;
}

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
  getAdminOverview: (): Promise<AdminOverviewKpi> =>
    http.get<{ data: RawAdminOverviewPayload }>('/admin/messaging/overview').then((res) => {
      const raw = res.data.data;
      const totalSentToday = raw.total_sent_today ?? raw.sent_today ?? 0;
      const dailyBudgetCap = raw.daily_budget_cap ?? raw.daily_cap ?? 5000;
      const sent24h = raw.sent_24h ?? 0;
      const failed24h = raw.failed_24h ?? 0;
      const total24h = sent24h + failed24h;

      return {
        total_sent_today: totalSentToday,
        daily_budget_cap: dailyBudgetCap,
        budget_usage_pct:
          raw.budget_usage_pct ??
          (dailyBudgetCap > 0 ? Math.round((totalSentToday / dailyBudgetCap) * 100) : 0),
        failure_rate_pct:
          raw.failure_rate_pct ??
          (total24h > 0 ? Math.round((failed24h / total24h) * 100) : 0),
        total_suppressions: raw.total_suppressions ?? raw.active_suppressions ?? 0,
        active_kill_switch: raw.active_kill_switch ?? raw.enabled ?? true,
        provider: raw.provider ?? raw.driver ?? 'null',
      };
    }),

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

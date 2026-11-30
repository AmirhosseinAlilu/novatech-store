export interface PreferenceItem {
  channel: 'sms' | 'email';
  purpose: 'transactional' | 'security' | 'marketing';
  granted: boolean;
  read_only: boolean;
  title: string;
  description: string;
}

export interface StockAlertItem {
  id: number;
  product_id: number;
  product_name?: string;
  product_slug?: string;
  variant_id?: number | null;
  phone_masked: string;
  status: 'pending' | 'notified' | 'cancelled' | 'expired';
  notified_at?: string | null;
  expires_at: string;
  created_at: string;
}

export interface UnsubscribeStatus {
  token: string;
  channel: string;
  recipient_masked: string;
  active: boolean;
  granted: boolean;
}

export interface AdminOverviewKpi {
  total_sent_today: number;
  daily_budget_cap: number;
  budget_usage_pct: number;
  failure_rate_pct: number;
  total_suppressions: number;
  active_kill_switch: boolean;
  provider: string;
}

export interface AdminSmsMessage {
  id: number;
  purpose: 'otp' | 'transactional' | 'security' | 'marketing' | 'stock_alert';
  recipient_masked: string;
  template: string;
  status: 'queued' | 'sent' | 'failed' | 'suppressed' | 'skipped_disabled' | 'skipped_budget' | 'skipped_quiet_hours';
  provider?: string | null;
  segments: number;
  cost?: number | null;
  error?: string | null;
  user_id?: number | null;
  body?: string | null;
  sent_at?: string | null;
  created_at: string;
}

export interface AdminSuppression {
  id: number;
  channel: string;
  recipient_hash: string;
  recipient_masked: string;
  reason: string;
  created_at: string;
}

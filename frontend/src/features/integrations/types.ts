export interface ApiClientItem {
  id: number;
  name: string;
  key_id: string;
  scopes: string[];
  ip_allowlist?: string[] | null;
  is_active: boolean;
  expires_at?: string | null;
  last_used_at?: string | null;
  failed_attempts?: number;
  is_locked?: boolean;
  created_at: string;
}

export interface CreateApiClientPayload {
  name: string;
  scopes: string[];
  ip_allowlist?: string[];
  expires_at?: string | null;
}

export interface WebhookEndpointItem {
  id: number;
  name: string;
  url: string;
  target_url: string;
  events: string[];
  subscribed_events: string[];
  description?: string | null;
  include_contact?: boolean;
  is_active: boolean;
  consecutive_failures: number;
  failure_count: number;
  disabled_at?: string | null;
  disabled_reason?: string | null;
  last_delivery_at?: string | null;
  last_delivery_status?: string | null;
  has_previous_secret?: boolean;
  previous_secret_expires_at?: string | null;
  created_at: string;
}

export interface CreateWebhookEndpointPayload {
  name?: string;
  url?: string;
  target_url?: string;
  events?: string[];
  subscribed_events?: string[];
  description?: string;
  include_contact?: boolean;
}

export interface WebhookDeliveryItem {
  id: number;
  endpoint_id?: number;
  event_type: string;
  event_id: string;
  payload?: Record<string, unknown>;
  status: 'pending' | 'delivered' | 'failed';
  attempts: number;
  next_attempt_at?: string | null;
  last_http_status?: number | null;
  status_code?: number | null;
  last_duration_ms?: number | null;
  duration_ms?: number | null;
  last_error?: string | null;
  error_message?: string | null;
  request_headers?: Record<string, string>;
  request_payload?: Record<string, unknown>;
  response_body?: string | null;
  delivered_at?: string | null;
  origin?: string | null;
  created_at: string;
}

export interface AgentDraftItem {
  id: number;
  client?: { id: number; name: string } | null;
  type: 'answer' | 'review_triage' | 'product_faq' | 'order_note';
  target_type: 'question' | 'review' | 'product' | 'order';
  target_id: number;
  content: Record<string, unknown>;
  confidence: number;
  reasoning?: string | null;
  status: 'pending' | 'approved' | 'rejected';
  reviewed_by?: string | null;
  reviewed_at?: string | null;
  rejection_reason?: string | null;
  action_taken?: Record<string, unknown> | null;
  created_at: string;
  live_target?: {
    id: number;
    type: string;
    product_name?: string;
    body?: string;
    comment?: string;
    rating?: number;
    number?: string;
    status?: string;
    grand_total?: number;
  } | null;
}

export interface IntegrationSettings {
  enabled: boolean;
  'integrations.enabled'?: boolean;
}

export interface WebhookPingResult {
  success: boolean;
  http_status?: number;
  duration_ms?: number;
  response_body_snippet?: string;
  error?: string;
}

export const SCOPE_LABELS: Record<string, { label: string; desc: string }> = {
  'catalog:read': { label: 'Read Catalog', desc: 'Search and inspect products, variants, and categories' },
  'orders:lookup': { label: 'Lookup Orders', desc: 'Check order status by matching order number with phone or email' },
  'inventory:read': { label: 'Read Inventory', desc: 'View low-stock variants across the catalog' },
  'reports:read': { label: 'Summary Reports', desc: 'View aggregated daily sales reports without customer PII' },
  'reviews:read': { label: 'Read Reviews & Q&A', desc: 'Inspect pending reviews and unanswered product questions' },
  'drafts:write': { label: 'Submit AI Drafts', desc: 'Propose replies or triage notes for store admin approval' },
  'notes:write': { label: 'Write Internal Notes', desc: 'Append internal admin notes to orders attributed to this client' },
};

export const SUPPORTED_EVENTS: { event: string; label: string }[] = [
  { event: 'order.placed', label: 'Order Placed' },
  { event: 'order.paid', label: 'Order Paid' },
  { event: 'order.cancelled', label: 'Order Cancelled' },
  { event: 'order.shipped', label: 'Order Shipped' },
  { event: 'order.delivered', label: 'Order Delivered' },
  { event: 'order.refunded', label: 'Order Refunded' },
  { event: 'payment.failed', label: 'Payment Failed' },
  { event: 'inventory.low_stock', label: 'Low Stock Alert' },
  { event: 'review.created', label: 'New Review Created' },
  { event: 'question.created', label: 'New Question Asked' },
  { event: 'comment.created', label: 'New Blog Comment' },
];

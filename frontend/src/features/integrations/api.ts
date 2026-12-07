import { http } from '@/lib/http';
import type { ApiResponse, PaginationMeta } from '@/types/api';
import type {
  ApiClientItem,
  CreateApiClientPayload,
  CreateWebhookEndpointPayload,
  IntegrationSettings,
  WebhookDeliveryItem,
  WebhookEndpointItem,
  WebhookPingResult,
  AgentDraftItem,
} from './types';

interface RawWebhookEndpoint {
  id: number;
  name?: string;
  description?: string | null;
  url?: string;
  target_url?: string;
  events?: string[];
  subscribed_events?: string[];
  include_contact?: boolean;
  is_active?: boolean;
  consecutive_failures?: number;
  failure_count?: number;
  disabled_at?: string | null;
  disabled_reason?: string | null;
  last_delivery_at?: string | null;
  last_delivery_status?: string | null;
  has_previous_secret?: boolean;
  previous_secret_expires_at?: string | null;
  created_at?: string;
}

interface RawWebhookDelivery extends WebhookDeliveryItem {
  last_http_status?: number | null;
  last_duration_ms?: number | null;
  last_error?: string | null;
}

interface WebhookEndpointEnvelope {
  endpoint?: RawWebhookEndpoint;
  secret?: string;
}

interface WebhookDeliveriesPayload {
  deliveries?: RawWebhookDelivery[];
}

interface WebhookDeliveryEnvelope {
  delivery?: RawWebhookDelivery;
}

function unwrap<T>(res: { data: ApiResponse<T> }): T {
  if (res.data.success) {
    return res.data.data;
  }
  const errorMsg = res.data.errors?.[0]?.message || 'Operation failed';
  throw new Error(errorMsg);
}

function normalizeWebhookEndpoint(raw: RawWebhookEndpoint): WebhookEndpointItem {
  return {
    id: raw.id,
    name: raw.name ?? raw.description ?? '',
    url: raw.url ?? raw.target_url ?? '',
    target_url: raw.url ?? raw.target_url ?? '',
    events: raw.events ?? raw.subscribed_events ?? [],
    subscribed_events: raw.events ?? raw.subscribed_events ?? [],
    description: raw.description ?? raw.name ?? '',
    include_contact: Boolean(raw.include_contact),
    is_active: Boolean(raw.is_active),
    consecutive_failures: raw.consecutive_failures ?? raw.failure_count ?? 0,
    failure_count: raw.consecutive_failures ?? raw.failure_count ?? 0,
    disabled_at: raw.disabled_at ?? null,
    disabled_reason: raw.disabled_reason ?? null,
    last_delivery_at: raw.last_delivery_at ?? null,
    last_delivery_status: raw.last_delivery_status ?? null,
    has_previous_secret: Boolean(raw.has_previous_secret),
    previous_secret_expires_at: raw.previous_secret_expires_at ?? null,
    created_at: raw.created_at ?? '',
  };
}

function normalizeWebhookDelivery(d: RawWebhookDelivery): WebhookDeliveryItem {
  return {
    ...d,
    status_code: d.status_code ?? d.last_http_status,
    duration_ms: d.duration_ms ?? d.last_duration_ms,
    error_message: d.error_message ?? d.last_error,
  };
}

export const integrationsApi = {
  // Settings / Kill Switch
  getSettings: () =>
    http
      .get<ApiResponse<{ enabled: boolean }>>('/admin/integrations/settings')
      .then((res) => {
        const data = unwrap(res);
        const isEnabled = typeof data === 'boolean' ? data : Boolean(data?.enabled);
        return {
          enabled: isEnabled,
          'integrations.enabled': isEnabled,
        } as IntegrationSettings;
      }),

  updateSettings: (settings: Partial<IntegrationSettings> | boolean) => {
    let enabled: boolean;
    if (typeof settings === 'boolean') {
      enabled = settings;
    } else if (typeof settings['integrations.enabled'] === 'boolean') {
      enabled = settings['integrations.enabled'];
    } else {
      enabled = Boolean(settings.enabled);
    }

    return http
      .put<ApiResponse<{ enabled: boolean }>>('/admin/integrations/settings', { enabled })
      .then((res) => {
        const data = unwrap(res);
        const isEnabled = typeof data === 'boolean' ? data : Boolean(data?.enabled);
        return {
          enabled: isEnabled,
          'integrations.enabled': isEnabled,
        } as IntegrationSettings;
      });
  },

  // API Clients
  listApiClients: () =>
    http
      .get<ApiResponse<ApiClientItem[] | { clients: ApiClientItem[] }>>('/admin/integrations/api-clients')
      .then((res) => {
        const data = unwrap(res);
        if (Array.isArray(data)) return data;
        if (data && 'clients' in data && Array.isArray(data.clients)) return data.clients;
        return [];
      }),

  createApiClient: (payload: CreateApiClientPayload) =>
    http
      .post<ApiResponse<ApiClientItem & { key: string; client?: ApiClientItem }>>('/admin/integrations/api-clients', payload)
      .then((res) => {
        const data = unwrap(res);
        const client = data.client ?? data;
        return { client, key: data.key };
      }),

  updateApiClient: (id: number, payload: Partial<CreateApiClientPayload> & { is_active?: boolean }) =>
    http
      .put<ApiResponse<ApiClientItem | { client: ApiClientItem }>>(`/admin/integrations/api-clients/${id}`, payload)
      .then((res) => {
        const data = unwrap(res);
        return { client: 'client' in data ? data.client : data };
      }),

  rotateApiClientSecret: (id: number, graceHours: number = 24) =>
    http
      .post<ApiResponse<ApiClientItem & { key: string; client?: ApiClientItem }>>(
        `/admin/integrations/api-clients/${id}/rotate`,
        { grace: graceHours > 0 },
      )
      .then((res) => {
        const data = unwrap(res);
        const client = data.client ?? data;
        return { client, key: data.key };
      }),

  revokeApiClient: (id: number) =>
    http
      .delete<ApiResponse<{ success: boolean }>>(`/admin/integrations/api-clients/${id}`)
      .then(unwrap),

  // Webhook Endpoints
  listWebhookEndpoints: () =>
    http
      .get<ApiResponse<RawWebhookEndpoint[] | { endpoints: RawWebhookEndpoint[] }>>('/admin/integrations/webhook-endpoints')
      .then((res) => {
        const data = unwrap(res);
        const rawList = Array.isArray(data)
          ? data
          : data && 'endpoints' in data && Array.isArray(data.endpoints)
            ? data.endpoints
            : [];
        return rawList.map(normalizeWebhookEndpoint);
      }),

  createWebhookEndpoint: (payload: CreateWebhookEndpointPayload) => {
    const cleanUrl = (payload.url || payload.target_url || '').trim();
    let defaultName = payload.name?.trim();
    if (!defaultName) {
      if (payload.description?.trim()) {
        defaultName = payload.description.trim();
      } else {
        try {
          defaultName = new URL(cleanUrl).hostname || 'Webhook Endpoint';
        } catch {
          defaultName = 'Webhook Endpoint';
        }
      }
    }

    const body = {
      name: defaultName,
      url: cleanUrl,
      events: payload.events || payload.subscribed_events || [],
      include_contact: Boolean(payload.include_contact),
    };

    return http
      .post<ApiResponse<RawWebhookEndpoint & WebhookEndpointEnvelope>>('/admin/integrations/webhook-endpoints', body)
      .then((res) => {
        const data = unwrap(res);
        const endpoint = normalizeWebhookEndpoint(data.endpoint ?? data);
        return { endpoint, secret: data.secret ?? '' };
      });
  },

  updateWebhookEndpoint: (id: number, payload: Partial<CreateWebhookEndpointPayload> & { is_active?: boolean }) => {
    const body: Record<string, string | string[] | boolean> = {};
    if (payload.name) body.name = payload.name;
    if (payload.description && !body.name) body.name = payload.description;
    if (payload.url) body.url = payload.url;
    if (payload.target_url && !body.url) body.url = payload.target_url;
    if (payload.events) body.events = payload.events;
    if (payload.subscribed_events && !body.events) body.events = payload.subscribed_events;
    if (typeof payload.include_contact === 'boolean') body.include_contact = payload.include_contact;
    if (typeof payload.is_active === 'boolean') body.is_active = payload.is_active;

    return http
      .put<ApiResponse<RawWebhookEndpoint & WebhookEndpointEnvelope>>(`/admin/integrations/webhook-endpoints/${id}`, body)
      .then((res) => {
        const data = unwrap(res);
        return { endpoint: normalizeWebhookEndpoint(data.endpoint ?? data) };
      });
  },

  deleteWebhookEndpoint: (id: number) =>
    http
      .delete<ApiResponse<{ deleted?: boolean }>>(`/admin/integrations/webhook-endpoints/${id}`)
      .then(unwrap),

  rotateWebhookSecret: (id: number, graceHours: number = 24) =>
    http
      .post<ApiResponse<RawWebhookEndpoint & WebhookEndpointEnvelope>>(`/admin/integrations/webhook-endpoints/${id}/rotate-secret`, {
        grace: graceHours > 0,
      })
      .then((res) => {
        const data = unwrap(res);
        const endpoint = normalizeWebhookEndpoint(data.endpoint ?? data);
        return { endpoint, secret: data.secret ?? '' };
      }),

  testWebhookEndpoint: (id: number): Promise<WebhookPingResult> =>
    http
      .post<ApiResponse<WebhookPingResult & { ping_result?: WebhookPingResult }>>(`/admin/integrations/webhook-endpoints/${id}/test`)
      .then((res) => {
        const data = unwrap(res);
        return data?.ping_result ?? data;
      }),

  listWebhookDeliveries: (endpointId: number, page: number = 1) =>
    http
      .get<ApiResponse<RawWebhookDelivery[] | WebhookDeliveriesPayload>>(`/admin/integrations/webhook-endpoints/${endpointId}/deliveries?page=${page}`)
      .then((res) => {
        const raw = res.data;
        const payload = raw.success ? raw.data : null;
        const rawDeliveries = Array.isArray(payload)
          ? payload
          : payload && 'deliveries' in payload && Array.isArray(payload.deliveries)
            ? payload.deliveries
            : [];

        const deliveries = rawDeliveries.map(normalizeWebhookDelivery);
        const rawMeta = raw.success ? raw.meta : undefined;
        const meta: PaginationMeta =
          rawMeta && 'current_page' in rawMeta
            ? (rawMeta as PaginationMeta)
            : { total: deliveries.length, current_page: page, per_page: 20, last_page: 1 };

        return { deliveries, meta };
      }),

  resendWebhookDelivery: (deliveryId: number) =>
    http
      .post<ApiResponse<RawWebhookDelivery & WebhookDeliveryEnvelope>>(`/admin/integrations/webhook-deliveries/${deliveryId}/resend`)
      .then((res) => {
        const data = unwrap(res);
        return normalizeWebhookDelivery(data.delivery ?? data);
      }),

  // Agent Drafts Queue
  listDrafts: (status?: string, type?: string, page: number = 1) =>
    http
      .get<ApiResponse<{ drafts: AgentDraftItem[]; meta: { total: number; current_page: number; last_page: number } }>>(
        `/admin/drafts?page=${page}${status ? `&status=${status}` : ''}${type ? `&type=${type}` : ''}`,
      )
      .then(unwrap),

  getDraft: (id: number) =>
    http.get<ApiResponse<{ draft: AgentDraftItem }>>(`/admin/drafts/${id}`).then((res) => unwrap(res).draft),

  approveDraft: (id: number) =>
    http.post<ApiResponse<{ draft: AgentDraftItem }>>(`/admin/drafts/${id}/approve`).then((res) => unwrap(res).draft),

  rejectDraft: (id: number, rejectionReason: string) =>
    http
      .post<ApiResponse<{ draft: AgentDraftItem }>>(`/admin/drafts/${id}/reject`, { rejection_reason: rejectionReason })
      .then((res) => unwrap(res).draft),
};

import { http } from '@/lib/http';
import type { ApiResponse, PaginationMeta } from '@/types/api';
import type { ReturnRequest } from './types';

interface AdminReturnsMeta {
  counts?: Record<string, number>;
  pagination?: AdminReturnsListResult['meta'];
}

export interface AdminReturnsListResult {
  items: ReturnRequest[];
  counts: Record<string, number>;
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export interface AdminRefundItem {
  id: string;
  order_id: number;
  order_number?: string;
  payment_id: number;
  return_request_id?: number | null;
  return_request_number?: string | null;
  type: string;
  amount: number;
  amount_cents: number;
  status: string;
  status_label: string;
  method: string;
  gateway_reference?: string | null;
  external_reference?: string | null;
  reason_code?: string | null;
  note?: string | null;
  failure_reason?: string | null;
  attempts: number;
  requested_by?: number | null;
  completed_by?: number | null;
  succeeded_at?: string | null;
  created_at: string;
}

export interface InspectionItemInput {
  return_item_id: number;
  quantity_accepted: number;
  inspection_result: 'accepted' | 'rejected' | 'partial';
  restock_disposition: 'restock' | 'waste' | 'quarantine';
  deduction_amount?: number;
  deduction_reason_code?: string;
  condition?: string;
  note?: string;
}

export interface RefundPreviewResult {
  items: Array<{
    return_item_id: number;
    order_item_id: number;
    accepting_quantity: number;
    gross_amount: number;
    deduction_amount: number;
    net_amount: number;
  }>;
  items_gross_total: number;
  items_deductions_total: number;
  items_net_total: number;
  shipping_refund: number;
  total_refund: number;
  remaining_refundable_payment: number;
  exceeds_remaining: boolean;
}

export const adminReturnsApi = {
  list: (params: {
    status?: string;
    search?: string;
    stale_only?: boolean;
    page?: number;
    per_page?: number;
  }): Promise<AdminReturnsListResult> =>
    http
      .get<ApiResponse<ReturnRequest[]>>('/admin/returns', { params })
      .then((res) => {
        const meta = res.data.meta as unknown as AdminReturnsMeta | undefined;
        return {
          items: res.data.data ?? [],
          counts: meta?.counts ?? {},
          meta: meta?.pagination ?? {
            current_page: 1,
            last_page: 1,
            per_page: 15,
            total: res.data.data?.length ?? 0,
          },
        };
      }),

  get: (number: string): Promise<ReturnRequest> =>
    http
      .get<ApiResponse<ReturnRequest>>(`/admin/returns/${number}`)
      .then((res) => res.data.data!),

  approve: (number: string, note?: string): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>(`/admin/returns/${number}/approve`, { note })
      .then((res) => res.data.data!),

  reject: (
    number: string,
    payload: { rejection_reason_code: string; note: string }
  ): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>(`/admin/returns/${number}/reject`, payload)
      .then((res) => res.data.data!),

  markReceived: (number: string, note?: string): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>(`/admin/returns/${number}/mark-received`, { note })
      .then((res) => res.data.data!),

  refundPreview: (
    number: string,
    payload: {
      items: InspectionItemInput[];
      refund_shipping?: boolean;
      shipping_override_reason?: string;
    }
  ): Promise<RefundPreviewResult> =>
    http
      .post<ApiResponse<RefundPreviewResult>>(
        `/admin/returns/${number}/refund-preview`,
        payload
      )
      .then((res) => res.data.data!),

  inspect: (
    number: string,
    payload: {
      items: InspectionItemInput[];
      refund_shipping?: boolean;
      shipping_override_reason?: string;
    }
  ): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>(`/admin/returns/${number}/inspect`, payload)
      .then((res) => res.data.data!),

  executeRefund: (number: string): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>(`/admin/returns/${number}/refund/execute`, {})
      .then((res) => res.data.data!),

  adminNote: (number: string, note: string): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>(`/admin/returns/${number}/admin-note`, { note })
      .then((res) => res.data.data!),

  close: (number: string, note?: string): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>(`/admin/returns/${number}/close`, { note })
      .then((res) => res.data.data!),

  // Refunds API
  refundsList: (params: {
    status?: string;
    type?: string;
    search?: string;
    page?: number;
    per_page?: number;
  }): Promise<{ items: AdminRefundItem[]; meta: PaginationMeta | Record<string, never> }> =>
    http
      .get<ApiResponse<AdminRefundItem[]>>('/admin/refunds', { params })
      .then((res) => ({
        items: res.data.data ?? [],
        meta: res.data.meta,
      })),

  completeManualRefund: (
    refundId: string,
    external_reference: string
  ): Promise<AdminRefundItem> =>
    http
      .post<ApiResponse<AdminRefundItem>>(`/admin/refunds/${refundId}/complete-manual`, {
        external_reference,
      })
      .then((res) => res.data.data!),

  retryRefund: (refundId: string): Promise<AdminRefundItem> =>
    http
      .post<ApiResponse<AdminRefundItem>>(`/admin/refunds/${refundId}/retry`, {})
      .then((res) => res.data.data!),

  cancelRefund: (refundId: string, reason: string): Promise<AdminRefundItem> =>
    http
      .post<ApiResponse<AdminRefundItem>>(`/admin/refunds/${refundId}/cancel`, {
        reason,
      })
      .then((res) => res.data.data!),

  goodwillRefund: (
    orderNumber: string,
    payload: {
      amount: number;
      reason: string;
      note?: string;
      is_manual?: boolean;
    }
  ): Promise<AdminRefundItem> =>
    http
      .post<ApiResponse<AdminRefundItem>>(
        `/admin/orders/${orderNumber}/goodwill-refunds`,
        payload
      )
      .then((res) => res.data.data!),
};

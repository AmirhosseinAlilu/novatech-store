import { http } from '@/lib/http';
import type { ApiResponse } from '@/types/api';
import type {
  ReturnEligibility,
  ReturnImage,
  ReturnReceipt,
  ReturnRequest,
} from './types';

export interface CreateDraftItemInput {
  order_item_id: number;
  quantity: number;
  reason_code: string;
  condition: string;
}

export const returnsApi = {
  getEligibility: (orderNumber: string): Promise<ReturnEligibility> =>
    http
      .get<ApiResponse<ReturnEligibility>>(`/orders/${orderNumber}/returnable`)
      .then((res) => res.data.data!),

  list: (): Promise<ReturnRequest[]> =>
    http
      .get<ApiResponse<ReturnRequest[]>>('/returns')
      .then((res) => res.data.data ?? []),

  get: (number: string): Promise<ReturnRequest> =>
    http
      .get<ApiResponse<ReturnRequest>>(`/returns/${number}`)
      .then((res) => res.data.data!),

  createDraft: (payload: {
    order_number: string;
    items: CreateDraftItemInput[];
    customer_note?: string;
  }): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>('/returns', payload, {
        headers: {
          'Idempotency-Key': `return-draft-${payload.order_number}-${Date.now()}`,
        },
      })
      .then((res) => res.data.data!),

  uploadImage: (returnNumber: string, file: File): Promise<ReturnImage> => {
    const formData = new FormData();
    formData.append('image', file);
    return http
      .post<ApiResponse<ReturnImage>>(`/returns/${returnNumber}/images`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      .then((res) => res.data.data!);
  },

  submit: (returnNumber: string): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>(`/returns/${returnNumber}/submit`, {}, {
        headers: {
          'Idempotency-Key': `return-submit-${returnNumber}`,
        },
      })
      .then((res) => res.data.data!),

  cancel: (returnNumber: string, reason?: string): Promise<ReturnRequest> =>
    http
      .post<ApiResponse<ReturnRequest>>(`/returns/${returnNumber}/cancel`, {
        reason: reason || 'Cancelled by customer',
      })
      .then((res) => res.data.data!),

  updateShipment: (
    returnNumber: string,
    payload: { return_carrier: string; return_tracking_code: string }
  ): Promise<ReturnRequest> =>
    http
      .put<ApiResponse<ReturnRequest>>(`/returns/${returnNumber}/shipment`, payload)
      .then((res) => res.data.data!),

  getReceipt: (returnNumber: string): Promise<ReturnReceipt> =>
    http
      .get<ApiResponse<ReturnReceipt>>(`/returns/${returnNumber}/receipt`)
      .then((res) => res.data.data!),
};

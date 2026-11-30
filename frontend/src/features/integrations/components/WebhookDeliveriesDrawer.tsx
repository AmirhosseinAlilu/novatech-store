import React, { useState } from 'react';
import { Drawer } from '@/components/ui/Drawer';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { formatNumber } from '@/lib/formatters';
import type { WebhookDeliveryItem, WebhookEndpointItem } from '../types';

interface WebhookDeliveriesDrawerProps {
  open: boolean;
  onClose: () => void;
  endpoint: WebhookEndpointItem | null;
  deliveries: WebhookDeliveryItem[];
  onResend: (deliveryId: number) => Promise<void>;
  isLoading?: boolean;
}

export const WebhookDeliveriesDrawer: React.FC<WebhookDeliveriesDrawerProps> = ({
  open,
  onClose,
  endpoint,
  deliveries,
  onResend,
  isLoading,
}) => {
  const [selectedDelivery, setSelectedDelivery] = useState<WebhookDeliveryItem | null>(null);
  const [resendingId, setResendingId] = useState<number | null>(null);

  const handleResend = async (id: number) => {
    setResendingId(id);
    try {
      await onResend(id);
    } finally {
      setResendingId(null);
    }
  };

  return (
    <Drawer
      open={open}
      onClose={onClose}
      title={`Webhook Delivery History`}
    >
      <div className="space-y-4">
        {endpoint && (
          <div className="rounded-lg bg-neutral-100 p-2.5 text-xs">
            <span className="font-semibold text-neutral-600 block mb-0.5">Destination:</span>
            <code className="font-mono text-neutral-900 break-all" dir="ltr">
              {endpoint.target_url}
            </code>
          </div>
        )}

        {selectedDelivery ? (
          <div className="space-y-3 text-xs border rounded-lg p-3 bg-neutral-50">
            <div className="flex items-center justify-between">
              <span className="font-bold text-neutral-800">Delivery Details</span>
              <Button type="button" variant="ghost" size="sm" onClick={() => setSelectedDelivery(null)}>
                Back to list
              </Button>
            </div>

            <div>
              <span className="text-neutral-500 block mb-0.5">Event Type:</span>
              <span className="font-mono font-bold text-neutral-900">{selectedDelivery.event_type}</span>
            </div>

            <div>
              <span className="text-neutral-500 block mb-0.5">Event ID:</span>
              <code className="font-mono text-[11px] text-neutral-700" dir="ltr">
                {selectedDelivery.event_id}
              </code>
            </div>

            {selectedDelivery.status_code && (
              <div>
                <span className="text-neutral-500 block mb-0.5">HTTP Status Code:</span>
                <span className="font-mono font-bold text-neutral-900">
                  {formatNumber(selectedDelivery.status_code)}
                </span>
                {selectedDelivery.duration_ms && (
                  <span className="ms-2 text-neutral-500 font-mono">
                    ({formatNumber(selectedDelivery.duration_ms)} ms)
                  </span>
                )}
              </div>
            )}

            {selectedDelivery.error_message && (
              <div className="rounded-md bg-red-50 p-2 border border-red-200 text-red-700">
                <span className="font-bold block mb-0.5">Error Message:</span>
                <span className="font-mono">{selectedDelivery.error_message}</span>
              </div>
            )}

            {selectedDelivery.request_payload && (
              <div>
                <span className="text-neutral-500 block mb-0.5">Request Payload:</span>
                <pre className="rounded-md bg-neutral-900 p-2 text-neutral-100 font-mono text-[10px] overflow-x-auto max-h-36" dir="ltr">
                  {JSON.stringify(selectedDelivery.request_payload, null, 2)}
                </pre>
              </div>
            )}

            {selectedDelivery.response_body && (
              <div>
                <span className="text-neutral-500 block mb-0.5">Target Server Response:</span>
                <pre className="rounded-md bg-neutral-900 p-2 text-neutral-100 font-mono text-[10px] overflow-x-auto max-h-28" dir="ltr">
                  {selectedDelivery.response_body}
                </pre>
              </div>
            )}

            <div className="pt-2 flex justify-end">
              <Button
                type="button"
                variant="secondary"
                size="sm"
                onClick={() => handleResend(selectedDelivery.id)}
                disabled={resendingId === selectedDelivery.id}
              >
                {resendingId === selectedDelivery.id ? 'Resending...' : 'Resend Delivery'}
              </Button>
            </div>
          </div>
        ) : (
          <div className="overflow-hidden rounded-lg border border-neutral-200">
            <table className="w-full text-start text-xs">
              <thead className="bg-neutral-50 border-b border-neutral-200 text-neutral-600">
                <tr>
                  <th className="py-2 px-3 text-start">Event</th>
                  <th className="py-2 px-3 text-start">Status</th>
                  <th className="py-2 px-3 text-start">HTTP Code</th>
                  <th className="py-2 px-3 text-end">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-neutral-100">
                {deliveries.length === 0 ? (
                  <tr>
                    <td colSpan={4} className="py-6 text-center text-neutral-400">
                      {isLoading ? 'Loading delivery logs...' : 'No deliveries recorded for this endpoint.'}
                    </td>
                  </tr>
                ) : (
                  deliveries.map((del) => (
                    <tr key={del.id} className="hover:bg-neutral-50">
                      <td className="py-2 px-3">
                        <span className="font-mono text-[11px] font-bold text-neutral-800">{del.event_type}</span>
                        <div className="text-[10px] text-neutral-400 font-mono" dir="ltr">
                          {del.created_at.slice(11, 19)}
                        </div>
                      </td>
                      <td className="py-2 px-3">
                        {del.status === 'delivered' ? (
                          <Badge variant="success" className="text-[10px]">Delivered</Badge>
                        ) : del.status === 'failed' ? (
                          <Badge variant="danger" className="text-[10px]">Failed ({formatNumber(del.attempts)})</Badge>
                        ) : (
                          <Badge variant="warning" className="text-[10px]">Pending</Badge>
                        )}
                      </td>
                      <td className="py-2 px-3 font-mono text-[11px] text-neutral-700">
                        {del.status_code ? formatNumber(del.status_code) : '—'}
                      </td>
                      <td className="py-2 px-3 text-end">
                        <div className="flex items-center justify-end gap-1">
                          <button
                            type="button"
                            onClick={() => setSelectedDelivery(del)}
                            className="text-brand-600 hover:underline text-[11px]"
                          >
                            Details
                          </button>
                          <button
                            type="button"
                            onClick={() => handleResend(del.id)}
                            disabled={resendingId === del.id}
                            className="ms-2 text-neutral-600 hover:text-neutral-900 text-[11px]"
                          >
                            {resendingId === del.id ? '...' : 'Retry'}
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </Drawer>
  );
};

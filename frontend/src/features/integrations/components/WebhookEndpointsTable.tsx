import React, { useState } from 'react';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Dialog } from '@/components/ui/Dialog';
import { formatNumber } from '@/lib/formatters';
import type { WebhookEndpointItem } from '../types';

interface WebhookEndpointsTableProps {
  endpoints: WebhookEndpointItem[];
  onCreateClick: () => void;
  onTestPing: (endpoint: WebhookEndpointItem) => void;
  onViewDeliveries: (endpoint: WebhookEndpointItem) => void;
  onRotateSecret: (id: number, graceHours: number) => Promise<void>;
  onDelete: (id: number) => Promise<void>;
  isLoading?: boolean;
}

export const WebhookEndpointsTable: React.FC<WebhookEndpointsTableProps> = ({
  endpoints,
  onCreateClick,
  onTestPing,
  onViewDeliveries,
  onRotateSecret,
  onDelete,
  isLoading,
}) => {
  const [rotateEndpoint, setRotateEndpoint] = useState<WebhookEndpointItem | null>(null);
  const [graceHours, setGraceHours] = useState<number>(24);
  const [deleteEndpoint, setDeleteEndpoint] = useState<WebhookEndpointItem | null>(null);
  const [actionLoading, setActionLoading] = useState(false);

  const handleRotateConfirm = async () => {
    if (!rotateEndpoint) return;
    setActionLoading(true);
    try {
      await onRotateSecret(rotateEndpoint.id, graceHours);
      setRotateEndpoint(null);
    } finally {
      setActionLoading(false);
    }
  };

  const handleDeleteConfirm = async () => {
    if (!deleteEndpoint) return;
    setActionLoading(true);
    try {
      await onDelete(deleteEndpoint.id);
      setDeleteEndpoint(null);
    } finally {
      setActionLoading(false);
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <div>
          <h3 className="text-base font-bold text-neutral-900">Webhook Endpoints</h3>
          <p className="text-xs text-neutral-500 mt-0.5">
            Deliver HMAC-SHA256 signed store events reliably via an outbox queue with automatic retries
          </p>
        </div>
        <Button type="button" variant="primary" size="sm" onClick={onCreateClick}>
          + Add Webhook Endpoint
        </Button>
      </div>

      <div tabIndex={0} aria-label="Webhook endpoints table" className="overflow-x-auto rounded-xl border border-neutral-200 bg-white shadow-xs">
        <table className="w-full text-start text-xs">
          <thead className="border-b border-neutral-200 bg-neutral-50 text-neutral-600">
            <tr>
              <th className="py-3 px-4 text-start font-semibold">Endpoint URL &amp; Description</th>
              <th className="py-3 px-4 text-start font-semibold">Subscribed Events</th>
              <th className="py-3 px-4 text-start font-semibold">Consecutive Failures</th>
              <th className="py-3 px-4 text-start font-semibold">Status</th>
              <th className="py-3 px-4 text-end font-semibold">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-neutral-100">
            {endpoints.length === 0 ? (
              <tr>
                <td colSpan={5} className="py-8 text-center text-neutral-600">
                  {isLoading ? 'Loading webhook endpoints...' : 'No webhook endpoints configured yet.'}
                </td>
              </tr>
            ) : (
              endpoints.map((ep) => {
                const targetUrl = ep.url || ep.target_url || '';
                const eventsList = ep.events || ep.subscribed_events || [];
                const failCount = ep.consecutive_failures ?? ep.failure_count ?? 0;
                return (
                  <tr key={ep.id} className="hover:bg-neutral-50/50">
                    <td className="py-3 px-4 max-w-xs">
                      {ep.name && (
                        <div className="font-bold text-neutral-900 text-xs mb-0.5">{ep.name}</div>
                      )}
                      <div className="font-mono text-[11px] text-neutral-600 truncate" dir="ltr">
                        {targetUrl}
                      </div>
                      {ep.description && ep.description !== ep.name && (
                        <div className="text-[11px] text-neutral-500 mt-0.5 truncate">{ep.description}</div>
                      )}
                      {ep.has_previous_secret && (
                        <div className="text-[10px] text-amber-700 font-semibold mt-0.5">
                          Secret rotation in progress (grace window active)
                        </div>
                      )}
                    </td>
                    <td className="py-3 px-4">
                      <div className="flex flex-wrap gap-1 max-w-xs">
                        {eventsList.map((ev) => (
                          <Badge key={ev} variant="outline" className="text-[10px] py-0 px-1.5 font-mono">
                            {ev}
                          </Badge>
                        ))}
                      </div>
                    </td>
                    <td className="py-3 px-4">
                      {failCount > 0 ? (
                        <span className="font-bold text-amber-600 font-mono">
                          {formatNumber(failCount)} errors
                        </span>
                      ) : (
                        <span className="text-emerald-600">0</span>
                      )}
                    </td>
                  <td className="py-3 px-4">
                    {ep.is_active ? (
                      <Badge variant="success">Active</Badge>
                    ) : (
                      <Badge variant="danger">Inactive (Paused)</Badge>
                    )}
                  </td>
                  <td className="py-3 px-4 text-end">
                    <div className="flex items-center justify-end gap-1.5">
                      <Button type="button" variant="ghost" size="sm" onClick={() => onTestPing(ep)}>
                        Test Ping
                      </Button>
                      <Button type="button" variant="ghost" size="sm" onClick={() => onViewDeliveries(ep)}>
                        Deliveries
                      </Button>
                      <Button type="button" variant="ghost" size="sm" onClick={() => setRotateEndpoint(ep)}>
                        Rotate Secret
                      </Button>
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="text-red-600 hover:text-red-700"
                        onClick={() => setDeleteEndpoint(ep)}
                      >
                        Delete
                      </Button>
                    </div>
                  </td>
                </tr>
              );
            })
          )}
          </tbody>
        </table>
      </div>

      {/* Rotate Secret Dialog */}
      <Dialog
        open={Boolean(rotateEndpoint)}
        onClose={() => setRotateEndpoint(null)}
        title="Rotate Webhook Signing Secret"
      >
        <div className="space-y-4 text-sm text-neutral-700">
          <p>
            Are you sure you want to generate a new signing secret for this endpoint?
          </p>
          <div className="rounded-lg border border-neutral-200 p-3 bg-neutral-50 text-xs">
            <label className="block font-semibold text-neutral-800 mb-1">
              Grace Window:
            </label>
            <select
              value={graceHours}
              onChange={(e) => setGraceHours(Number(e.target.value))}
              className="w-full rounded-md border border-neutral-300 p-1.5 bg-white text-neutral-900"
            >
              <option value={0}>No grace period (invalidate previous secret immediately)</option>
              <option value={12}>12 hours</option>
              <option value={24}>24 hours (default)</option>
              <option value={48}>48 hours</option>
            </select>
            <p className="mt-1 text-[11px] text-neutral-500">
              During the transition period, the `X-Shop-Signature` header includes signatures from both the new and previous secrets.
            </p>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="ghost" onClick={() => setRotateEndpoint(null)} disabled={actionLoading}>
              Cancel
            </Button>
            <Button type="button" variant="primary" onClick={handleRotateConfirm} disabled={actionLoading}>
              {actionLoading ? 'Rotating...' : 'Generate New Secret'}
            </Button>
          </div>
        </div>
      </Dialog>

      {/* Delete Endpoint Dialog */}
      <Dialog
        open={Boolean(deleteEndpoint)}
        onClose={() => setDeleteEndpoint(null)}
        title="Delete Webhook Endpoint"
      >
        <div className="space-y-4 text-sm text-neutral-700">
          <p className="text-red-700">
            Are you sure you want to delete this webhook endpoint?
          </p>
          <p className="text-xs text-neutral-500">
            No further events will be delivered to this URL and pending queued deliveries will be cancelled.
          </p>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="ghost" onClick={() => setDeleteEndpoint(null)} disabled={actionLoading}>
              Cancel
            </Button>
            <Button type="button" variant="danger" onClick={handleDeleteConfirm} disabled={actionLoading}>
              {actionLoading ? 'Deleting...' : 'Yes, Delete'}
            </Button>
          </div>
        </div>
      </Dialog>
    </div>
  );
};

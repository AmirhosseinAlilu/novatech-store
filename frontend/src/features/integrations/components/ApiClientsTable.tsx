import React, { useState } from 'react';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Dialog } from '@/components/ui/Dialog';
import { formatNumber } from '@/lib/formatters';
import type { ApiClientItem } from '../types';

interface ApiClientsTableProps {
  clients: ApiClientItem[];
  onCreateClick: () => void;
  onRotateSecret: (id: number, graceHours: number) => Promise<void>;
  onRevoke: (id: number) => Promise<void>;
  isLoading?: boolean;
}

export const ApiClientsTable: React.FC<ApiClientsTableProps> = ({
  clients,
  onCreateClick,
  onRotateSecret,
  onRevoke,
  isLoading,
}) => {
  const [rotateClient, setRotateClient] = useState<ApiClientItem | null>(null);
  const [graceHours, setGraceHours] = useState<number>(24);
  const [revokeClient, setRevokeClient] = useState<ApiClientItem | null>(null);
  const [actionLoading, setActionLoading] = useState(false);

  const handleRotateConfirm = async () => {
    if (!rotateClient) return;
    setActionLoading(true);
    try {
      await onRotateSecret(rotateClient.id, graceHours);
      setRotateClient(null);
    } finally {
      setActionLoading(false);
    }
  };

  const handleRevokeConfirm = async () => {
    if (!revokeClient) return;
    setActionLoading(true);
    try {
      await onRevoke(revokeClient.id);
      setRevokeClient(null);
    } finally {
      setActionLoading(false);
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <div>
          <h3 className="text-base font-bold text-neutral-900">Trusted API Clients</h3>
          <p className="text-xs text-neutral-500 mt-0.5">
            Scoped API keys for n8n workflows and automated AI agents
          </p>
        </div>
        <Button type="button" variant="primary" size="sm" onClick={onCreateClick}>
          + Add API Client
        </Button>
      </div>

      <div tabIndex={0} aria-label="API clients table" className="overflow-x-auto rounded-xl border border-neutral-200 bg-white shadow-xs">
        <table className="w-full text-start text-xs">
          <thead className="border-b border-neutral-200 bg-neutral-50 text-neutral-600">
            <tr>
              <th className="py-3 px-4 text-start font-semibold">Name &amp; Key ID</th>
              <th className="py-3 px-4 text-start font-semibold">Scopes</th>
              <th className="py-3 px-4 text-start font-semibold">IP Restriction</th>
              <th className="py-3 px-4 text-start font-semibold">Status</th>
              <th className="py-3 px-4 text-start font-semibold">Last Used</th>
              <th className="py-3 px-4 text-end font-semibold">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-neutral-100">
            {clients.length === 0 ? (
              <tr>
                <td colSpan={6} className="py-8 text-center text-neutral-600">
                  {isLoading ? 'Loading API clients...' : 'No API clients registered yet.'}
                </td>
              </tr>
            ) : (
              clients.map((client) => {
                const isExpired = client.expires_at && new Date(client.expires_at) < new Date();
                return (
                  <tr key={client.id} className="hover:bg-neutral-50/50">
                    <td className="py-3 px-4">
                      <div className="font-bold text-neutral-900">{client.name}</div>
                      <div className="font-mono text-[11px] text-neutral-500 mt-0.5" dir="ltr">
                        key_id: {client.key_id}
                      </div>
                    </td>
                    <td className="py-3 px-4">
                      <div className="flex flex-wrap gap-1 max-w-xs">
                        {client.scopes.map((scope) => (
                          <Badge key={scope} variant="outline" className="text-[10px] py-0 px-1.5 font-mono">
                            {scope}
                          </Badge>
                        ))}
                      </div>
                    </td>
                    <td className="py-3 px-4 text-neutral-600">
                      {client.ip_allowlist && client.ip_allowlist.length > 0 ? (
                        <span className="font-mono text-[11px]">{formatNumber(client.ip_allowlist.length)} CIDR rules</span>
                      ) : (
                        <span className="text-neutral-400">Unrestricted</span>
                      )}
                    </td>
                    <td className="py-3 px-4">
                      {!client.is_active ? (
                        <Badge variant="danger">Revoked / Inactive</Badge>
                      ) : isExpired ? (
                        <Badge variant="warning">Expired</Badge>
                      ) : (
                        <Badge variant="success">Active</Badge>
                      )}
                    </td>
                    <td className="py-3 px-4 text-neutral-500 font-mono text-[11px]" dir="ltr">
                      {client.last_used_at ? client.last_used_at.slice(0, 16).replace('T', ' ') : '—'}
                    </td>
                    <td className="py-3 px-4 text-end">
                      <div className="flex items-center justify-end gap-1.5">
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          onClick={() => setRotateClient(client)}
                          disabled={!client.is_active}
                        >
                          Rotate Secret
                        </Button>
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          className="text-red-600 hover:text-red-700"
                          onClick={() => setRevokeClient(client)}
                          disabled={!client.is_active}
                        >
                          Revoke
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
        open={Boolean(rotateClient)}
        onClose={() => setRotateClient(null)}
        title="Rotate API Key Secret"
      >
        <div className="space-y-4 text-sm text-neutral-700">
          <p>
            Are you sure you want to generate a new secret for{' '}
            <span className="font-bold text-neutral-900">{rotateClient?.name}</span>?
          </p>

          <div className="rounded-lg border border-neutral-200 p-3 bg-neutral-50">
            <label className="block text-xs font-semibold text-neutral-800 mb-1">
              Grace Period:
            </label>
            <select
              value={graceHours}
              onChange={(e) => setGraceHours(Number(e.target.value))}
              className="w-full rounded-md border border-neutral-300 p-1.5 text-xs bg-white text-neutral-900"
            >
              <option value={0}>No grace period (invalidate previous secret immediately)</option>
              <option value={1}>1 hour</option>
              <option value={12}>12 hours</option>
              <option value={24}>24 hours (default)</option>
              <option value={72}>72 hours</option>
            </select>
            <p className="mt-1 text-[11px] text-neutral-500">
              During the transition period, requests signed with either secret are accepted so you can update
              connected n8n workflows with zero downtime.
            </p>
          </div>

          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="ghost" onClick={() => setRotateClient(null)} disabled={actionLoading}>
              Cancel
            </Button>
            <Button type="button" variant="primary" onClick={handleRotateConfirm} disabled={actionLoading}>
              {actionLoading ? 'Rotating...' : 'Generate New Secret'}
            </Button>
          </div>
        </div>
      </Dialog>

      {/* Revoke Client Dialog */}
      <Dialog
        open={Boolean(revokeClient)}
        onClose={() => setRevokeClient(null)}
        title="Revoke API Client Access"
      >
        <div className="space-y-4 text-sm text-neutral-700">
          <p className="text-red-700">
            Are you sure you want to permanently revoke the API key for{' '}
            <span className="font-bold">{revokeClient?.name}</span>?
          </p>
          <p className="text-xs text-neutral-500">
            All requests using this key will immediately fail with HTTP 401 while historical audit logs remain
            preserved.
          </p>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="ghost" onClick={() => setRevokeClient(null)} disabled={actionLoading}>
              Cancel
            </Button>
            <Button type="button" variant="danger" onClick={handleRevokeConfirm} disabled={actionLoading}>
              {actionLoading ? 'Revoking...' : 'Yes, Revoke Key'}
            </Button>
          </div>
        </div>
      </Dialog>
    </div>
  );
};

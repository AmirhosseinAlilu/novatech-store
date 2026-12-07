import React, { useState } from 'react';
import { Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  RefreshCw,
  Search,
  ShieldAlert,
} from 'lucide-react';
import { adminReturnsApi, type AdminRefundItem } from '@/features/returns/adminApi';
import { formatDate, formatPrice } from '@/lib/formatters';
import { extractApiErrorMessage } from '@/lib/http';
import { paths } from '@/routes/paths';

export const AdminRefundsPage: React.FC = () => {
  const queryClient = useQueryClient();

  const [status, setStatus] = useState<string>('all');
  const [type, setType] = useState<string>('all');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);

  // Manual refund modal
  const [manualRefundTarget, setManualRefundTarget] = useState<AdminRefundItem | null>(null);
  const [externalRef, setExternalRef] = useState('');
  const [manualError, setManualError] = useState<string | null>(null);

  // Cancel modal
  const [cancelTarget, setCancelTarget] = useState<AdminRefundItem | null>(null);
  const [cancelReason, setCancelReason] = useState('');
  const [cancelError, setCancelError] = useState<string | null>(null);

  const { data, isLoading, error } = useQuery({
    queryKey: ['admin', 'refunds', status, type, search, page],
    queryFn: () =>
      adminReturnsApi.refundsList({
        status: status === 'all' ? undefined : status,
        type: type === 'all' ? undefined : type,
        search: search.trim() || undefined,
        page,
        per_page: 15,
      }),
  });

  const completeManualMutation = useMutation({
    mutationFn: (payload: { id: string; ref: string }) =>
      adminReturnsApi.completeManualRefund(payload.id, payload.ref),
    onSuccess: () => {
      setManualRefundTarget(null);
      setExternalRef('');
      queryClient.invalidateQueries({ queryKey: ['admin', 'refunds'] });
    },
    onError: (err: unknown) => {
      setManualError(extractApiErrorMessage(err, 'Failed to record manual refund.'));
    },
  });

  const retryMutation = useMutation({
    mutationFn: (id: string) => adminReturnsApi.retryRefund(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'refunds'] });
    },
  });

  const cancelMutation = useMutation({
    mutationFn: (payload: { id: string; reason: string }) =>
      adminReturnsApi.cancelRefund(payload.id, payload.reason),
    onSuccess: () => {
      setCancelTarget(null);
      setCancelReason('');
      queryClient.invalidateQueries({ queryKey: ['admin', 'refunds'] });
    },
    onError: (err: unknown) => {
      setCancelError(extractApiErrorMessage(err, 'Failed to cancel refund.'));
    },
  });

  const handleManualSubmit = () => {
    if (!manualRefundTarget) return;
    const cleaned = externalRef.replace(/[\s-]/g, '');
    if (/^\d{16}$/.test(cleaned)) {
      setManualError('Do not enter a 16-digit card number as the reference. Enter only a bank transaction or receipt ID.');
      return;
    }
    if (/^IR\d{24}$/i.test(cleaned)) {
      setManualError('Do not enter an IBAN as the reference. Enter only a bank transaction or receipt ID.');
      return;
    }
    setManualError(null);
    completeManualMutation.mutate({
      id: manualRefundTarget.id,
      ref: externalRef.trim(),
    });
  };

  const items = data?.items ?? [];

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200/80 pb-5">
        <div>
          <h1 className="text-xl font-bold text-slate-900">
            Refund Ledger
          </h1>
          <p className="mt-1 text-xs text-slate-500">
            Track gateway and manual bank refund transactions across orders and returns
          </p>
        </div>

        <Link
          to={paths.adminReturns()}
          className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
        >
          Returns Queue (RMA)
        </Link>
      </div>

      {/* Filters Bar */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
        <div className="relative">
          <Search className="absolute end-3 top-2.5 h-4 w-4 text-slate-400" />
          <input
            type="text"
            placeholder="Search order #, return #, reference ID..."
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            className="w-full rounded-lg border border-slate-200 pe-9 ps-3 py-2 text-xs text-slate-800"
          />
        </div>

        <div>
          <select
            aria-label="Filter by refund status"
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(1);
            }}
            className="w-full rounded-lg border border-slate-200 bg-white p-2 text-xs text-slate-800"
          >
            <option value="all">All Statuses</option>
            <option value="pending">Pending Gateway</option>
            <option value="manual_pending">Manual Pending</option>
            <option value="succeeded">Succeeded</option>
            <option value="failed">Failed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>

        <div>
          <select
            aria-label="Filter by refund type"
            value={type}
            onChange={(e) => {
              setType(e.target.value);
              setPage(1);
            }}
            className="w-full rounded-lg border border-slate-200 bg-white p-2 text-xs text-slate-800"
          >
            <option value="all">All Refund Types</option>
            <option value="return">Return</option>
            <option value="goodwill">Goodwill</option>
            <option value="full">Full Order Refund</option>
          </select>
        </div>
      </div>

      {/* Table */}
      <div className="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        {isLoading && (
          <div className="py-16 text-center">
            <div className="inline-block h-6 w-6 animate-spin rounded-full border-2 border-primary border-t-transparent" />
            <p className="mt-2 text-xs text-slate-500">Loading refund transactions...</p>
          </div>
        )}

        {error && (
          <div className="p-8 text-center text-xs text-rose-600">
            Failed to load refund ledger.
          </div>
        )}

        {!isLoading && !error && items.length === 0 && (
          <div className="p-12 text-center text-xs text-slate-500">
            No refund transactions match these filters.
          </div>
        )}

        {!isLoading && !error && items.length > 0 && (
          <div tabIndex={0} aria-label="Refund transactions table" className="overflow-x-auto">
            <table className="w-full text-xs text-start">
              <thead>
                <tr className="border-b border-slate-200 bg-slate-50/70 text-slate-500">
                  <th className="py-3 px-4 text-start font-medium">Order / Return</th>
                  <th className="py-3 px-4 text-start font-medium">Type</th>
                  <th className="py-3 px-4 text-end font-medium">Amount</th>
                  <th className="py-3 px-4 text-start font-medium">Status</th>
                  <th className="py-3 px-4 text-start font-medium">Method</th>
                  <th className="py-3 px-4 text-start font-medium">Reference ID</th>
                  <th className="py-3 px-4 text-start font-medium">Date</th>
                  <th className="py-3 px-4 text-end font-medium">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {items.map((ref: AdminRefundItem) => {
                  return (
                    <tr key={ref.id} className="hover:bg-slate-50/50 transition">
                      <td className="py-3 px-4 font-mono text-slate-800">
                        {ref.order_number && (
                          <Link
                            to={`/admin/orders/${ref.order_number}`}
                            className="text-primary hover:underline block"
                          >
                            Order {ref.order_number}
                          </Link>
                        )}
                        {ref.return_request_number && (
                          <Link
                            to={paths.adminReturnDetail(ref.return_request_number)}
                            className="text-slate-500 hover:text-slate-800 text-[11px] block mt-0.5"
                          >
                            Return {ref.return_request_number}
                          </Link>
                        )}
                      </td>
                      <td className="py-3 px-4">
                        <span className="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                          {ref.type === 'goodwill'
                            ? 'Goodwill'
                            : ref.type === 'return'
                            ? 'Return'
                            : 'Full'}
                        </span>
                      </td>
                      <td className="py-3 px-4 text-end font-mono font-bold text-slate-900">
                        {formatPrice(ref.amount_cents ?? ref.amount)}
                      </td>
                      <td className="py-3 px-4">
                        <span
                          className={`inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold ${
                            ref.status === 'succeeded'
                              ? 'bg-emerald-100 text-emerald-800'
                              : ref.status === 'manual_pending'
                              ? 'bg-purple-100 text-purple-800'
                              : ref.status === 'failed'
                              ? 'bg-rose-100 text-rose-800'
                              : 'bg-amber-100 text-amber-800'
                          }`}
                        >
                          {ref.status_label}
                        </span>
                      </td>
                      <td className="py-3 px-4 text-slate-600">
                        {ref.method === 'manual' ? 'Manual Bank Transfer' : 'Payment Gateway'}
                      </td>
                      <td className="py-3 px-4 font-mono text-[11px] text-slate-600">
                        {ref.external_reference || ref.gateway_reference || '---'}
                      </td>
                      <td className="py-3 px-4 text-slate-500 text-[11px]">
                        {formatDate(ref.created_at)}
                      </td>
                      <td className="py-3 px-4 text-end">
                        <div className="inline-flex items-center gap-1.5">
                          {ref.status === 'manual_pending' && (
                            <button
                              type="button"
                              onClick={() => {
                                setManualRefundTarget(ref);
                                setExternalRef('');
                                setManualError(null);
                              }}
                              className="rounded-lg bg-purple-600 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-purple-700 transition"
                            >
                              Record Payout
                            </button>
                          )}

                          {ref.status === 'failed' && (
                            <button
                              type="button"
                              disabled={retryMutation.isPending}
                              onClick={() => retryMutation.mutate(ref.id)}
                              className="inline-flex items-center gap-1 rounded-lg bg-primary px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-primary/90 transition"
                            >
                              <RefreshCw className="h-3 w-3" />
                              Retry
                            </button>
                          )}

                          {['pending', 'manual_pending'].includes(ref.status) && (
                            <button
                              type="button"
                              onClick={() => {
                                setCancelTarget(ref);
                                setCancelReason('');
                                setCancelError(null);
                              }}
                              className="rounded-lg border border-slate-200 px-2 py-1 text-[11px] text-slate-600 hover:bg-slate-50 transition"
                            >
                              Cancel
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {/* Manual refund modal */}
      {manualRefundTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-sm font-bold text-slate-900 mb-2">
              Record Manual Bank Refund
            </h3>
            <p className="text-xs text-slate-500 mb-3">
              Amount: <strong>{formatPrice(manualRefundTarget.amount_cents ?? manualRefundTarget.amount)}</strong>
            </p>

            {manualError && (
              <div className="mb-3 rounded-lg bg-rose-50 border border-rose-200 p-2.5 text-xs text-rose-800 flex items-start gap-1.5">
                <ShieldAlert className="h-4 w-4 shrink-0 text-rose-600 mt-0.5" />
                <span>{manualError}</span>
              </div>
            )}

            <div className="mb-4">
              <label className="block text-xs font-semibold text-slate-700 mb-1">
                Bank Reference or Transfer Receipt ID:
              </label>
              <input
                type="text"
                required
                placeholder="e.g. BANK-TRF-982143"
                value={externalRef}
                onChange={(e) => {
                  setExternalRef(e.target.value);
                  setManualError(null);
                }}
                className="w-full rounded-xl border border-slate-200 p-2.5 text-xs font-mono text-slate-900 focus:border-primary focus:ring-1 focus:ring-primary"
              />
              <p className="mt-1 text-[11px] text-slate-400">
                Note: Never enter a 16-digit card PAN or IBAN here.
              </p>
            </div>

            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setManualRefundTarget(null)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={completeManualMutation.isPending || !externalRef.trim()}
                onClick={handleManualSubmit}
                className="rounded-xl bg-purple-600 px-4 py-2 text-xs font-semibold text-white hover:bg-purple-700 disabled:opacity-50"
              >
                {completeManualMutation.isPending ? 'Saving...' : 'Confirm & Save Payout'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Cancel refund modal */}
      {cancelTarget && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-sm font-bold text-slate-900 mb-2">Cancel Refund</h3>
            {cancelError && (
              <div className="mb-3 rounded-lg bg-rose-50 border border-rose-200 p-2 text-xs text-rose-800">
                {cancelError}
              </div>
            )}
            <textarea
              rows={3}
              required
              placeholder="Enter reason for cancelling this refund..."
              value={cancelReason}
              onChange={(e) => setCancelReason(e.target.value)}
              className="w-full rounded-xl border border-slate-200 p-2.5 text-xs text-slate-800 mb-4"
            />
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setCancelTarget(null)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={cancelMutation.isPending || !cancelReason.trim()}
                onClick={() =>
                  cancelMutation.mutate({
                    id: cancelTarget.id,
                    reason: cancelReason.trim(),
                  })
                }
                className="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-50"
              >
                {cancelMutation.isPending ? 'Cancelling...' : 'Confirm Cancellation'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default AdminRefundsPage;

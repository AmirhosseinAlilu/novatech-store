import React, { useState } from 'react';
import { useParams, Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  AlertCircle,
  ArrowLeft,
  CheckCircle2,
  FileText,
  MapPin,
  Send,
  Truck,
  XCircle,
} from 'lucide-react';
import { returnsApi } from '@/features/returns/api';
import {
  RETURN_CONDITION_LABELS,
  RETURN_REASON_LABELS,
  RETURN_STATUS_CONFIG,
  type ReturnItem,
} from '@/features/returns/types';
import { formatDate, formatPrice } from '@/lib/formatters';
import { extractApiErrorMessage } from '@/lib/http';
import { paths } from '@/routes/paths';

export const ReturnDetailPage: React.FC = () => {
  const { number } = useParams<{ number: string }>();
  const queryClient = useQueryClient();

  const [carrier, setCarrier] = useState('USPS Priority Mail');
  const [trackingCode, setTrackingCode] = useState('');
  const [shipmentSuccess, setShipmentSuccess] = useState(false);
  const [shipmentError, setShipmentError] = useState<string | null>(null);

  const [cancelReason, setCancelReason] = useState('');
  const [isCancelModalOpen, setIsCancelModalOpen] = useState(false);
  const [cancelError, setCancelError] = useState<string | null>(null);

  const {
    data: returnRequest,
    isLoading,
    error,
  } = useQuery({
    queryKey: ['returns', 'detail', number],
    queryFn: () => returnsApi.get(number!),
    enabled: Boolean(number),
  });

  const updateShipmentMutation = useMutation({
    mutationFn: (payload: { return_carrier: string; return_tracking_code: string }) =>
      returnsApi.updateShipment(number!, payload),
    onSuccess: () => {
      setShipmentSuccess(true);
      setShipmentError(null);
      queryClient.invalidateQueries({ queryKey: ['returns', 'detail', number] });
    },
    onError: (err: unknown) => {
      setShipmentError(
        extractApiErrorMessage(err, 'Failed to save shipment details.')
      );
    },
  });

  const cancelMutation = useMutation({
    mutationFn: (reason: string) => returnsApi.cancel(number!, reason),
    onSuccess: () => {
      setIsCancelModalOpen(false);
      queryClient.invalidateQueries({ queryKey: ['returns', 'detail', number] });
      queryClient.invalidateQueries({ queryKey: ['returns', 'list'] });
    },
    onError: (err: unknown) => {
      setCancelError(
        extractApiErrorMessage(err, 'Failed to cancel return request.')
      );
    },
  });

  const handleShipmentSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!trackingCode.trim()) return;
    updateShipmentMutation.mutate({
      return_carrier: carrier,
      return_tracking_code: trackingCode.trim(),
    });
  };

  const handleCancelSubmit = () => {
    cancelMutation.mutate(cancelReason.trim() || 'Cancelled by customer');
  };

  if (isLoading) {
    return (
      <div className="mx-auto max-w-4xl px-4 py-12 text-center">
        <div className="inline-block h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
        <p className="mt-4 text-sm text-slate-500">Loading return details...</p>
      </div>
    );
  }

  if (error || !returnRequest) {
    return (
      <div className="mx-auto max-w-2xl px-4 py-12 text-center">
        <div className="rounded-xl border border-rose-200 bg-rose-50 p-6 text-rose-800">
          <AlertCircle className="mx-auto h-8 w-8 text-rose-600" />
          <h2 className="mt-2 text-lg font-bold">Return Request Not Found</h2>
          <Link
            to={paths.accountReturns()}
            className="mt-4 inline-flex items-center gap-2 rounded-lg bg-rose-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-rose-700"
          >
            Back to My Returns
          </Link>
        </div>
      </div>
    );
  }

  const statusConfig = RETURN_STATUS_CONFIG[returnRequest.status] || {
    label: returnRequest.status,
    badgeClass: 'bg-slate-100 text-slate-700',
    stepIndex: 0,
  };

  const steps = [
    { title: 'Request Submitted', date: returnRequest.requested_at },
    { title: 'Support Approved', date: returnRequest.approved_at },
    { title: 'Received at Warehouse', date: returnRequest.received_at },
    { title: 'Inspected & Refund Approved', date: returnRequest.inspected_at },
    { title: 'Refund Issued & Completed', date: returnRequest.completed_at },
  ];

  const canCancel = ['draft', 'requested'].includes(returnRequest.status);

  return (
    <div className="mx-auto max-w-4xl px-4 py-8 space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200/80 pb-5">
        <div>
          <div className="flex items-center gap-2 mb-1">
            <Link
              to={paths.accountReturns()}
              className="text-slate-400 hover:text-slate-600 transition"
              title="Back to My Returns"
            >
              <ArrowLeft className="h-4 w-4" />
            </Link>
            <h1 className="text-xl font-bold text-slate-900">
              Return #{returnRequest.number}
            </h1>
          </div>
          <div className="flex items-center gap-3 text-xs text-slate-500">
            {returnRequest.created_at && (
              <span>Submitted on: {formatDate(returnRequest.created_at)}</span>
            )}
            {returnRequest.order && (
              <span>• Order: {returnRequest.order.number}</span>
            )}
          </div>
        </div>

        <div className="flex items-center gap-3">
          <span
            className={`inline-flex items-center rounded-full border px-3 py-1 text-xs font-bold ${statusConfig.badgeClass}`}
          >
            {statusConfig.label}
          </span>

          {['completed', 'refund_pending'].includes(returnRequest.status) && (
            <Link
              to={paths.accountReturnReceipt(returnRequest.number)}
              className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
            >
              <FileText className="h-4 w-4 text-slate-500" />
              View Receipt
            </Link>
          )}

          {canCancel && (
            <button
              type="button"
              onClick={() => setIsCancelModalOpen(true)}
              className="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100/70"
            >
              <XCircle className="h-4 w-4" />
              Cancel Return
            </button>
          )}
        </div>
      </div>

      {/* Workflow Stepper */}
      {statusConfig.stepIndex >= 0 && (
        <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 className="text-sm font-bold text-slate-900 mb-6">Return Progress</h2>
          <div className="relative flex flex-col md:flex-row justify-between gap-4">
            {steps.map((st, i) => {
              const isPast = statusConfig.stepIndex > i + 1;
              const isCurrent = statusConfig.stepIndex === i + 1;

              return (
                <div key={i} className="flex md:flex-col items-center gap-3 text-center flex-1">
                  <div
                    className={`flex h-8 w-8 items-center justify-center rounded-full text-xs font-bold transition ${
                      isPast
                        ? 'bg-emerald-600 text-white'
                        : isCurrent
                        ? 'bg-primary text-white ring-4 ring-primary/20'
                        : 'bg-slate-100 text-slate-400'
                    }`}
                  >
                    {isPast ? <CheckCircle2 className="h-4 w-4" /> : i + 1}
                  </div>
                  <div>
                    <p
                      className={`text-xs font-semibold ${
                        isCurrent
                          ? 'text-primary'
                          : isPast
                          ? 'text-slate-800'
                          : 'text-slate-400'
                      }`}
                    >
                      {st.title}
                    </p>
                    {st.date && (
                      <p className="mt-0.5 text-[10px] text-slate-400">
                        {formatDate(st.date)}
                      </p>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {/* Shipment Entry Card when Approved */}
      {returnRequest.status === 'approved' && (
        <div className="rounded-2xl border border-sky-200 bg-sky-50/60 p-6 shadow-sm">
          <div className="flex items-start gap-3">
            <Truck className="h-6 w-6 text-sky-600 shrink-0 mt-0.5" />
            <div className="flex-1">
              <h3 className="text-sm font-bold text-sky-950">
                Your return has been approved. Please ship the item and submit your tracking number.
              </h3>
              <p className="mt-1 text-xs text-sky-800">
                Pack the item(s) with all original accessories and invoice copy, then ship via USPS,
                UPS, or FedEx to the warehouse address below:
              </p>

              <div className="mt-3 rounded-xl border border-sky-200 bg-white p-3 text-xs text-slate-700 flex items-start gap-2">
                <MapPin className="h-4 w-4 text-sky-600 shrink-0 mt-0.5" />
                <span>
                  <strong>Returns Warehouse:</strong> NovaTech Returns Processing Center, 450 Market St,
                  Suite 200, San Francisco, CA 94105 — Attn: Returns Department
                </span>
              </div>

              {/* Shipment Form */}
              <form onSubmit={handleShipmentSubmit} className="mt-5 space-y-3">
                {shipmentSuccess && (
                  <div className="rounded-lg bg-emerald-50 border border-emerald-200 p-2.5 text-xs text-emerald-800">
                    Tracking number submitted successfully. Status will update once the package arrives at our warehouse.
                  </div>
                )}
                {shipmentError && (
                  <div className="rounded-lg bg-rose-50 border border-rose-200 p-2.5 text-xs text-rose-800">
                    {shipmentError}
                  </div>
                )}

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  <div>
                    <label className="block text-xs font-semibold text-slate-800 mb-1">
                      Shipping Carrier:
                    </label>
                    <select
                      value={carrier}
                      onChange={(e) => setCarrier(e.target.value)}
                      className="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-xs text-slate-800"
                    >
                      <option value="USPS Priority Mail">USPS Priority Mail</option>
                      <option value="UPS Ground">UPS Ground</option>
                      <option value="FedEx Home Delivery">FedEx Home Delivery</option>
                      <option value="DHL Express">DHL Express</option>
                    </select>
                  </div>

                  <div>
                    <label className="block text-xs font-semibold text-slate-800 mb-1">
                      Tracking Number:
                    </label>
                    <input
                      type="text"
                      required
                      placeholder="e.g. 9400111899223847291042"
                      value={trackingCode}
                      onChange={(e) => setTrackingCode(e.target.value)}
                      className="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-xs text-slate-800 focus:border-primary focus:ring-1 focus:ring-primary"
                    />
                  </div>
                </div>

                <div className="flex justify-end pt-2">
                  <button
                    type="submit"
                    disabled={updateShipmentMutation.isPending}
                    className="inline-flex items-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-primary/90 disabled:opacity-50"
                  >
                    <Send className="h-3.5 w-3.5" />
                    {updateShipmentMutation.isPending ? 'Saving...' : 'Submit Tracking Number'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      )}

      {/* Saved Tracking Info if already entered */}
      {returnRequest.return_tracking_code && (
        <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm text-xs">
          <div className="flex items-center justify-between">
            <span className="font-semibold text-slate-700">Return Shipment Details:</span>
            <span className="text-slate-500">
              Shipped via {returnRequest.return_carrier} — Tracking:{' '}
              <strong className="text-slate-900 font-mono">
                {returnRequest.return_tracking_code}
              </strong>
            </span>
          </div>
        </div>
      )}

      {/* Items Section */}
      <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <h2 className="text-sm font-bold text-slate-900 mb-4">Return Items</h2>

        <div className="divide-y divide-slate-100">
          {(returnRequest.items ?? []).map((item: ReturnItem) => (
            <div key={item.id} className="py-4 first:pt-0 last:pb-0">
              <div className="flex items-start justify-between gap-4">
                <div>
                  <h3 className="text-xs font-bold text-slate-900">
                    {item.order_item?.product_name ?? 'Order Item'}
                  </h3>
                  <div className="mt-1 flex flex-wrap gap-3 text-[11px] text-slate-500">
                    <span>Qty requested: {item.quantity}</span>
                    <span>Reason: {RETURN_REASON_LABELS[item.reason_code] ?? item.reason_code}</span>
                    <span>Condition: {RETURN_CONDITION_LABELS[item.condition] ?? item.condition}</span>
                  </div>
                </div>

                {item.net_amount !== undefined && item.net_amount > 0 && (
                  <div className="text-end">
                    <span className="block text-xs font-bold text-emerald-600">
                      {formatPrice(item.net_amount)}
                    </span>
                    {item.deduction_amount ? (
                      <span className="text-[10px] text-rose-500">
                        Deductions: {formatPrice(item.deduction_amount)}
                      </span>
                    ) : null}
                  </div>
                )}
              </div>
            </div>
          ))}
        </div>
      </div>

      {/* Images Section */}
      {returnRequest.images && returnRequest.images.length > 0 && (
        <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 className="text-sm font-bold text-slate-900 mb-3">
            Uploaded Photos &amp; Evidence
          </h2>
          <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
            {returnRequest.images.map((img) => (
              <a
                key={img.id}
                href={img.preview_url}
                target="_blank"
                rel="noopener noreferrer"
                className="group relative aspect-square overflow-hidden rounded-xl border border-slate-200 bg-slate-50"
              >
                <img
                  src={img.preview_url}
                  alt={img.file_name}
                  className="h-full w-full object-cover transition group-hover:scale-105"
                />
              </a>
            ))}
          </div>
        </div>
      )}

      {/* History and Notes */}
      {returnRequest.histories && returnRequest.histories.length > 0 && (
        <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 className="text-sm font-bold text-slate-900 mb-3">Case History &amp; Notes</h2>
          <div className="space-y-3">
            {returnRequest.histories.map((h) => (
              <div
                key={h.id}
                className="rounded-xl border border-slate-100 bg-slate-50/60 p-3 text-xs"
              >
                <div className="flex items-center justify-between text-slate-500 text-[11px] mb-1">
                  <span>Status updated to: {h.to_status}</span>
                  <span>{formatDate(h.created_at)}</span>
                </div>
                {h.note && <p className="text-slate-800">{h.note}</p>}
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Cancel Modal Dialog */}
      {isCancelModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-base font-bold text-slate-900 mb-2">
              Cancel Return Request
            </h3>
            <p className="text-xs text-slate-500 mb-4">
              Are you sure you want to cancel this return request?
            </p>

            {cancelError && (
              <div className="mb-3 rounded-lg bg-rose-50 border border-rose-200 p-2.5 text-xs text-rose-800">
                {cancelError}
              </div>
            )}

            <textarea
              rows={3}
              placeholder="Cancellation reason (optional)..."
              value={cancelReason}
              onChange={(e) => setCancelReason(e.target.value)}
              className="w-full rounded-xl border border-slate-200 p-3 text-xs text-slate-800 focus:border-primary focus:ring-1 focus:ring-primary mb-4"
            />

            <div className="flex items-center justify-end gap-2">
              <button
                type="button"
                onClick={() => setIsCancelModalOpen(false)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
              >
                Go Back
              </button>
              <button
                type="button"
                disabled={cancelMutation.isPending}
                onClick={handleCancelSubmit}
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

export default ReturnDetailPage;

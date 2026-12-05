import React, { useEffect, useState } from 'react';
import { useParams, Link } from 'react-router';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  AlertTriangle,
  ArrowLeft,
  CheckCircle2,
  DollarSign,
  ShieldAlert,
  Truck,
  User as UserIcon,
} from 'lucide-react';
import {
  adminReturnsApi,
  type InspectionItemInput,
  type RefundPreviewResult,
} from '@/features/returns/adminApi';
import {
  RETURN_CONDITION_LABELS,
  RETURN_REASON_LABELS,
  RETURN_STATUS_CONFIG,
  type ReturnItem,
} from '@/features/returns/types';
import { formatDate, formatPrice } from '@/lib/formatters';
import { extractApiErrorMessage } from '@/lib/http';
import { paths } from '@/routes/paths';

export const AdminReturnDetailPage: React.FC = () => {
  const { number } = useParams<{ number: string }>();
  const queryClient = useQueryClient();

  // Modals & Action Dialog states
  const [activeModal, setActiveModal] = useState<
    'approve' | 'reject' | 'received' | 'execute_refund' | 'manual_refund' | 'note' | 'close' | null
  >(null);
  const [modalText, setModalText] = useState('');
  const [rejectionReason, setRejectionReason] = useState('policy_violation');
  const [manualExternalRef, setManualExternalRef] = useState('');
  const [manualRefError, setManualRefError] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  // Inspection state for items
  const [inspectionState, setInspectionState] = useState<Record<number, InspectionItemInput>>({});
  const [refundShipping, setRefundShipping] = useState(false);
  const [shippingOverrideReason, setShippingOverrideReason] = useState('');
  const [previewData, setPreviewData] = useState<RefundPreviewResult | null>(null);
  const [previewLoading, setPreviewLoading] = useState(false);

  const {
    data: returnRequest,
    isLoading,
    error,
  } = useQuery({
    queryKey: ['admin', 'return', number],
    queryFn: () => adminReturnsApi.get(number!),
    enabled: Boolean(number),
  });

  // Initialize inspection state when return items load
  useEffect(() => {
    if (returnRequest?.items) {
      const initial: Record<number, InspectionItemInput> = {};
      returnRequest.items.forEach((item) => {
        initial[item.id] = {
          return_item_id: item.id,
          quantity_accepted: item.quantity,
          inspection_result: 'accepted',
          restock_disposition: 'restock',
          deduction_amount: 0,
        };
      });
      setInspectionState(initial);
      setRefundShipping(returnRequest.refund_shipping ?? false);
    }
  }, [returnRequest]);

  // Live debounced preview query when inspection state changes
  useEffect(() => {
    if (returnRequest?.status !== 'received' || Object.keys(inspectionState).length === 0) {
      return;
    }

    const timer = setTimeout(async () => {
      setPreviewLoading(true);
      try {
        const preview = await adminReturnsApi.refundPreview(number!, {
          items: Object.values(inspectionState),
          refund_shipping: refundShipping,
          shipping_override_reason: shippingOverrideReason || undefined,
        });
        setPreviewData(preview);
      } catch {
        // quiet error on preview debounce
      } finally {
        setPreviewLoading(false);
      }
    }, 300);

    return () => clearTimeout(timer);
  }, [number, inspectionState, refundShipping, shippingOverrideReason, returnRequest?.status]);

  // Mutations
  const approveMutation = useMutation({
    mutationFn: () => adminReturnsApi.approve(number!, modalText || undefined),
    onSuccess: () => {
      setActiveModal(null);
      queryClient.invalidateQueries({ queryKey: ['admin', 'return', number] });
    },
    onError: (err: unknown) => setActionError(extractApiErrorMessage(err, 'Failed to approve return.')),
  });

  const rejectMutation = useMutation({
    mutationFn: () =>
      adminReturnsApi.reject(number!, {
        rejection_reason_code: rejectionReason,
        note: modalText,
      }),
    onSuccess: () => {
      setActiveModal(null);
      queryClient.invalidateQueries({ queryKey: ['admin', 'return', number] });
    },
    onError: (err: unknown) => setActionError(extractApiErrorMessage(err, 'Failed to reject return.')),
  });

  const markReceivedMutation = useMutation({
    mutationFn: () => adminReturnsApi.markReceived(number!, modalText || undefined),
    onSuccess: () => {
      setActiveModal(null);
      queryClient.invalidateQueries({ queryKey: ['admin', 'return', number] });
    },
    onError: (err: unknown) => setActionError(extractApiErrorMessage(err, 'Failed to mark as received.')),
  });

  const inspectMutation = useMutation({
    mutationFn: () =>
      adminReturnsApi.inspect(number!, {
        items: Object.values(inspectionState),
        refund_shipping: refundShipping,
        shipping_override_reason: shippingOverrideReason || undefined,
      }),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'return', number] });
    },
    onError: (err: unknown) => setActionError(extractApiErrorMessage(err, 'Failed to submit inspection.')),
  });

  const executeRefundMutation = useMutation({
    mutationFn: () => adminReturnsApi.executeRefund(number!),
    onSuccess: () => {
      setActiveModal(null);
      queryClient.invalidateQueries({ queryKey: ['admin', 'return', number] });
    },
    onError: (err: unknown) => setActionError(extractApiErrorMessage(err, 'Failed to execute refund.')),
  });

  const completeManualMutation = useMutation({
    mutationFn: () => {
      const refundId = returnRequest?.refund?.id;
      if (!refundId) throw new Error('Refund ID not found.');
      return adminReturnsApi.completeManualRefund(refundId, manualExternalRef.trim());
    },
    onSuccess: () => {
      setActiveModal(null);
      queryClient.invalidateQueries({ queryKey: ['admin', 'return', number] });
    },
    onError: (err: unknown) => {
      setManualRefError(
        extractApiErrorMessage(err, 'Failed to record manual refund.')
      );
    },
  });

  const noteMutation = useMutation({
    mutationFn: () => adminReturnsApi.adminNote(number!, modalText),
    onSuccess: () => {
      setActiveModal(null);
      setModalText('');
      queryClient.invalidateQueries({ queryKey: ['admin', 'return', number] });
    },
    onError: (err: unknown) => setActionError(extractApiErrorMessage(err, 'Failed to save internal note.')),
  });

  const closeMutation = useMutation({
    mutationFn: () => adminReturnsApi.close(number!, modalText || undefined),
    onSuccess: () => {
      setActiveModal(null);
      queryClient.invalidateQueries({ queryKey: ['admin', 'return', number] });
    },
    onError: (err: unknown) => setActionError(extractApiErrorMessage(err, 'Failed to close return case.')),
  });

  const validateAndSubmitManual = () => {
    const cleaned = manualExternalRef.replace(/[\s-]/g, '');
    if (/^\d{16}$/.test(cleaned)) {
      setManualRefError('Do not enter a 16-digit card number as the reference. Enter only a bank transaction or receipt ID.');
      return;
    }
    if (/^IR\d{24}$/i.test(cleaned)) {
      setManualRefError('Do not enter an IBAN as the reference. Enter only a bank transaction or receipt ID.');
      return;
    }
    setManualRefError(null);
    completeManualMutation.mutate();
  };

  if (isLoading) {
    return (
      <div className="py-20 text-center">
        <div className="inline-block h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
        <p className="mt-4 text-xs text-slate-500">Loading return case...</p>
      </div>
    );
  }

  if (error || !returnRequest) {
    return (
      <div className="p-8 text-center text-xs text-rose-600">
        Return case not found.
      </div>
    );
  }

  const allowedActions = returnRequest.allowed_actions ?? [];
  const statusCfg = RETURN_STATUS_CONFIG[returnRequest.status] || {
    label: returnRequest.status,
    badgeClass: 'bg-slate-100 text-slate-700',
  };

  return (
    <div className="space-y-6">
      {/* Header Bar */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200/80 pb-5">
        <div>
          <div className="flex items-center gap-2 mb-1">
            <Link
              to={paths.adminReturns()}
              className="text-slate-400 hover:text-slate-600 transition"
              title="Back to Returns Queue"
            >
              <ArrowLeft className="h-4 w-4" />
            </Link>
            <h1 className="text-xl font-bold text-slate-900 font-mono">
              Return {returnRequest.number}
            </h1>
            <span
              className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold ${statusCfg.badgeClass}`}
            >
              {statusCfg.label}
            </span>
          </div>

          <div className="flex flex-wrap items-center gap-4 text-xs text-slate-500">
            {returnRequest.created_at && (
              <span>Submitted: {formatDate(returnRequest.created_at)}</span>
            )}
            {returnRequest.order && (
              <span>
                Order:{' '}
                <Link
                  to={`/admin/orders/${returnRequest.order.number}`}
                  className="text-primary hover:underline font-mono"
                >
                  {returnRequest.order.number}
                </Link>
              </span>
            )}
          </div>
        </div>

        {/* Action Panel Buttons */}
        <div className="flex flex-wrap items-center gap-2">
          {allowedActions.includes('approve') && (
            <button
              type="button"
              onClick={() => {
                setActionError(null);
                setActiveModal('approve');
              }}
              className="rounded-xl bg-sky-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-sky-700 transition"
            >
              Approve Return
            </button>
          )}

          {allowedActions.includes('reject') && (
            <button
              type="button"
              onClick={() => {
                setActionError(null);
                setActiveModal('reject');
              }}
              className="rounded-xl bg-rose-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-rose-700 transition"
            >
              Reject Return
            </button>
          )}

          {allowedActions.includes('mark_received') && (
            <button
              type="button"
              onClick={() => {
                setActionError(null);
                setActiveModal('received');
              }}
              className="rounded-xl bg-indigo-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-indigo-700 transition"
            >
              Mark Received
            </button>
          )}

          {allowedActions.includes('execute_refund') && (
            <button
              type="button"
              onClick={() => {
                setActionError(null);
                setActiveModal('execute_refund');
              }}
              className="rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-emerald-700 transition"
            >
              Issue Gateway Refund
            </button>
          )}

          {returnRequest.refund?.status === 'manual_pending' && (
            <button
              type="button"
              onClick={() => {
                setManualRefError(null);
                setActiveModal('manual_refund');
              }}
              className="rounded-xl bg-purple-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-purple-700 transition"
            >
              Record Manual Payout
            </button>
          )}

          {allowedActions.includes('close') && (
            <button
              type="button"
              onClick={() => {
                setActionError(null);
                setActiveModal('close');
              }}
              className="rounded-xl border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 shadow-sm hover:bg-slate-50 transition"
            >
              Close Case
            </button>
          )}

          <button
            type="button"
            onClick={() => {
              setActionError(null);
              setActiveModal('note');
            }}
            className="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 hover:bg-slate-50 transition"
          >
            Internal Note
          </button>
        </div>
      </div>

      {actionError && (
        <div className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
          {actionError}
        </div>
      )}

      {/* Grid: Left customer info & rate, right details */}
      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Customer & Return Rate Summary */}
        <div className="space-y-6">
          <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 className="text-xs font-bold text-slate-400 mb-3 flex items-center gap-1.5">
              <UserIcon className="h-4 w-4 text-slate-400" />
              Customer Info
            </h2>
            <div className="space-y-2 text-xs">
              <p className="font-bold text-slate-900">{returnRequest.customer?.name}</p>
              <p className="text-slate-500 font-mono">{returnRequest.customer?.email}</p>
              <p className="text-slate-500 font-mono">{returnRequest.customer?.phone || 'No phone'}</p>
            </div>

            {/* High Return Rate Pill / Banner */}
            <div className="mt-4 pt-4 border-t border-slate-100">
              <span className="text-[11px] font-semibold text-slate-500 block mb-1.5">
                Customer Return Rate:
              </span>
              {returnRequest.customer?.is_high_return_rate ? (
                <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800">
                  <div className="flex items-center gap-1.5 font-bold mb-1">
                    <AlertTriangle className="h-4 w-4 text-rose-600" />
                    Warning: High Return Rate ({returnRequest.customer.return_rate_percentage}%)
                  </div>
                  <p className="text-[11px] text-rose-700">
                    This customer has returned{' '}
                    <strong>{returnRequest.customer.returned_orders_count}</strong> of{' '}
                    {returnRequest.customer.total_orders_count} orders.
                  </p>
                </div>
              ) : (
                <div className="rounded-xl border border-emerald-100 bg-emerald-50/60 p-2.5 text-xs text-emerald-800 flex items-center gap-2">
                  <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                  <span>
                    Normal Return Rate ({returnRequest.customer?.return_rate_percentage ?? 0}%)
                  </span>
                </div>
              )}
            </div>
          </div>

          {/* Shipment tracking entered by customer */}
          <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm text-xs">
            <h3 className="font-bold text-slate-900 mb-2 flex items-center gap-1.5">
              <Truck className="h-4 w-4 text-slate-500" />
              Return Shipment Tracking
            </h3>
            {returnRequest.return_tracking_code ? (
              <div className="space-y-1.5 text-slate-700">
                <p>
                  <strong>Carrier:</strong> {returnRequest.return_carrier}
                </p>
                <p>
                  <strong>Tracking #:</strong>{' '}
                  <span className="font-mono font-bold text-slate-900">
                    {returnRequest.return_tracking_code}
                  </span>
                </p>
                {returnRequest.customer_shipped_at && (
                  <p className="text-slate-400 text-[11px]">
                    Shipped on: {formatDate(returnRequest.customer_shipped_at)}
                  </p>
                )}
              </div>
            ) : (
              <p className="text-slate-400">Customer has not submitted tracking info yet.</p>
            )}
          </div>

          {/* Refund Details if created */}
          {returnRequest.refund && (
            <div className="rounded-2xl border border-purple-200 bg-purple-50/50 p-5 shadow-sm text-xs space-y-2">
              <h3 className="font-bold text-purple-950 flex items-center gap-1.5">
                <DollarSign className="h-4 w-4 text-purple-600" />
                Refund Status
              </h3>
              <div className="flex justify-between">
                <span className="text-slate-600">Refund Amount:</span>
                <span className="font-bold text-purple-900 font-mono">
                  {formatPrice(returnRequest.refund.amount)}
                </span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-600">Status:</span>
                <span className="font-semibold">{returnRequest.refund.status_label}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-600">Method:</span>
                <span>{returnRequest.refund.method === 'manual' ? 'Manual Bank Transfer' : 'Payment Gateway'}</span>
              </div>
              {returnRequest.refund.gateway_reference && (
                <div className="flex justify-between">
                  <span className="text-slate-600">Gateway Ref:</span>
                  <span className="font-mono">{returnRequest.refund.gateway_reference}</span>
                </div>
              )}
              {returnRequest.refund.external_reference && (
                <div className="flex justify-between">
                  <span className="text-slate-600">Bank Receipt:</span>
                  <span className="font-mono">{returnRequest.refund.external_reference}</span>
                </div>
              )}
            </div>
          )}
        </div>

        {/* Center/Right: Inspection form or Items list */}
        <div className="lg:col-span-2 space-y-6">
          {/* INTERACTIVE INSPECTION FORM (only when status === 'received') */}
          {returnRequest.status === 'received' && (
            <div className="rounded-2xl border-2 border-indigo-200 bg-white p-6 shadow-sm space-y-5">
              <div className="border-b border-indigo-100 pb-3">
                <h2 className="text-base font-bold text-indigo-950">
                  Warehouse Inspection Form
                </h2>
                <p className="mt-1 text-xs text-indigo-700">
                  Review each returned item. Refund totals update dynamically in real time.
                </p>
              </div>

              {/* Items loop for inspection */}
              <div className="space-y-4 divide-y divide-slate-100">
                {(returnRequest.items ?? []).map((item: ReturnItem) => {
                  const state = inspectionState[item.id] || {
                    return_item_id: item.id,
                    quantity_accepted: item.quantity,
                    inspection_result: 'accepted',
                    restock_disposition: 'restock',
                    deduction_amount: 0,
                  };

                  return (
                    <div key={item.id} className="pt-4 first:pt-0 space-y-3">
                      <div className="flex items-center justify-between">
                        <span className="text-xs font-bold text-slate-900">
                          {item.order_item?.product_name ?? 'Item'}
                        </span>
                        <span className="text-xs text-slate-500">
                          Requested: {item.quantity} | Unit Price:{' '}
                          {formatPrice(item.order_item?.unit_price ?? 0)}
                        </span>
                      </div>

                      <div className="grid grid-cols-1 sm:grid-cols-4 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-200 text-xs">
                        <div>
                          <label className="block text-slate-600 mb-1">Accepted Qty:</label>
                          <input
                            type="number"
                            min={0}
                            max={item.quantity}
                            value={state.quantity_accepted}
                            onChange={(e) =>
                              setInspectionState((prev) => ({
                                ...prev,
                                [item.id]: {
                                  ...state,
                                  quantity_accepted: parseInt(e.target.value, 10) || 0,
                                },
                              }))
                            }
                            className="w-full rounded-lg border border-slate-200 bg-white p-2 text-xs font-mono"
                          />
                        </div>

                        <div>
                          <label className="block text-slate-600 mb-1">Inspection Result:</label>
                          <select
                            value={state.inspection_result}
                            onChange={(e) =>
                              setInspectionState((prev) => ({
                                ...prev,
                                [item.id]: {
                                  ...state,
                                  inspection_result: e.target.value as InspectionItemInput['inspection_result'],
                                },
                              }))
                            }
                            className="w-full rounded-lg border border-slate-200 bg-white p-2 text-xs"
                          >
                            <option value="accepted">Accepted (Full)</option>
                            <option value="rejected">Rejected</option>
                            <option value="partial">Partial Approval</option>
                          </select>
                        </div>

                        <div>
                          <label className="block text-slate-600 mb-1">Inventory Action:</label>
                          <select
                            value={state.restock_disposition}
                            onChange={(e) =>
                              setInspectionState((prev) => ({
                                ...prev,
                                [item.id]: {
                                  ...state,
                                  restock_disposition: e.target.value as InspectionItemInput['restock_disposition'],
                                },
                              }))
                            }
                            className="w-full rounded-lg border border-slate-200 bg-white p-2 text-xs"
                          >
                            <option value="restock">Restock (Add to inventory)</option>
                            <option value="waste">Write-off (Do not restock)</option>
                            <option value="quarantine">Technical Quarantine</option>
                          </select>
                        </div>

                        <div>
                          <label className="block text-slate-600 mb-1">Deduction (cents):</label>
                          <input
                            type="number"
                            min={0}
                            value={state.deduction_amount ?? 0}
                            onChange={(e) =>
                              setInspectionState((prev) => ({
                                ...prev,
                                [item.id]: {
                                  ...state,
                                  deduction_amount: parseInt(e.target.value, 10) || 0,
                                },
                              }))
                            }
                            className="w-full rounded-lg border border-slate-200 bg-white p-2 text-xs font-mono"
                          />
                        </div>
                      </div>
                    </div>
                  );
                })}
              </div>

              {/* Shipping refund override toggle */}
              <div className="pt-3 border-t border-slate-200">
                <label className="flex items-center gap-2 text-xs font-semibold text-slate-800 cursor-pointer">
                  <input
                    type="checkbox"
                    checked={refundShipping}
                    onChange={(e) => setRefundShipping(e.target.checked)}
                    className="h-4 w-4 rounded border-slate-300 text-primary"
                  />
                  <span>Refund original shipping cost (Seller Fault)</span>
                </label>
                {refundShipping && (
                  <input
                    type="text"
                    placeholder="Reason for refunding shipping..."
                    value={shippingOverrideReason}
                    onChange={(e) => setShippingOverrideReason(e.target.value)}
                    className="mt-2 w-full rounded-lg border border-slate-200 p-2 text-xs text-slate-800"
                  />
                )}
              </div>

              {/* Live Preview Box */}
              {previewData && (
                <div
                  aria-live="polite"
                  className="rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 space-y-2 text-xs text-indigo-950"
                >
                  <div className="flex items-center justify-between font-semibold">
                    <span>Live Refund Preview:</span>
                    {previewLoading && <span className="text-[10px] animate-pulse">Calculating...</span>}
                  </div>
                  <div className="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-1 border-t border-indigo-200/60 text-[11px]">
                    <div>
                      <span className="text-slate-500 block">Items Subtotal:</span>
                      <span className="font-mono font-bold">
                        {formatPrice(previewData.items_gross_total)}
                      </span>
                    </div>
                    <div>
                      <span className="text-slate-500 block">Total Deductions:</span>
                      <span className="font-mono text-rose-600 font-bold">
                        {formatPrice(previewData.items_deductions_total)}
                      </span>
                    </div>
                    <div>
                      <span className="text-slate-500 block">Shipping Refund:</span>
                      <span className="font-mono font-bold">
                        {formatPrice(previewData.shipping_refund)}
                      </span>
                    </div>
                    <div>
                      <span className="text-slate-500 block">Final Refund Due:</span>
                      <span className="font-mono text-emerald-700 font-extrabold text-xs">
                        {formatPrice(previewData.total_refund)}
                      </span>
                    </div>
                  </div>
                </div>
              )}

              {/* Submit inspection button */}
              <div className="flex justify-end pt-2">
                <button
                  type="button"
                  disabled={inspectMutation.isPending}
                  onClick={() => inspectMutation.mutate()}
                  className="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-6 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-indigo-700 transition disabled:opacity-50"
                >
                  <CheckCircle2 className="h-4 w-4" />
                  {inspectMutation.isPending
                    ? 'Submitting inspection...'
                    : 'Approve Inspection, Update Stock & Issue Refund Record'}
                </button>
              </div>
            </div>
          )}

          {/* Standard Items Section (when not in inspection or completed) */}
          <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 className="text-sm font-bold text-slate-900 mb-4">Return Case Items</h2>
            <div className="divide-y divide-slate-100">
              {(returnRequest.items ?? []).map((item) => (
                <div key={item.id} className="py-3 first:pt-0 last:pb-0 flex items-start justify-between">
                  <div>
                    <h3 className="text-xs font-bold text-slate-900">
                      {item.order_item?.product_name ?? 'Item'}
                    </h3>
                    <div className="mt-1 flex flex-wrap gap-3 text-[11px] text-slate-500">
                      <span>Qty: {item.quantity}</span>
                      <span>Reason: {RETURN_REASON_LABELS[item.reason_code] ?? item.reason_code}</span>
                      <span>Condition: {RETURN_CONDITION_LABELS[item.condition] ?? item.condition}</span>
                    </div>
                  </div>
                  {item.net_amount !== undefined && (
                    <div className="text-end text-xs">
                      <span className="font-bold text-slate-900 font-mono">
                        {formatPrice(item.net_amount)}
                      </span>
                    </div>
                  )}
                </div>
              ))}
            </div>
          </div>

          {/* Customer Evidence Images */}
          {returnRequest.images && returnRequest.images.length > 0 && (
            <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
              <h2 className="text-sm font-bold text-slate-900 mb-3">Customer Uploaded Photos</h2>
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

          {/* Customer Note */}
          {returnRequest.customer_note && (
            <div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm text-xs">
              <h3 className="font-bold text-slate-800 mb-1">Customer Note:</h3>
              <p className="text-slate-600">{returnRequest.customer_note}</p>
            </div>
          )}

          {/* Audit History Timeline */}
          {returnRequest.histories && returnRequest.histories.length > 0 && (
            <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
              <h2 className="text-sm font-bold text-slate-900 mb-3">Audit History</h2>
              <div className="space-y-3">
                {returnRequest.histories.map((h) => (
                  <div key={h.id} className="rounded-xl border border-slate-100 bg-slate-50 p-3 text-xs">
                    <div className="flex items-center justify-between text-[11px] text-slate-400 mb-1">
                      <span>
                        Transitioned to: <strong>{h.to_status}</strong> (by {h.actor_type})
                      </span>
                      <span>{formatDate(h.created_at)}</span>
                    </div>
                    {h.note && <p className="text-slate-700">{h.note}</p>}
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      </div>

      {/* Action Dialogs */}
      {/* APPROVE DIALOG */}
      {activeModal === 'approve' && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-sm font-bold text-slate-900 mb-2">Approve Return Request</h3>
            <p className="text-xs text-slate-500 mb-3">
              Approving notifies the customer with warehouse shipping instructions via SMS and email.
            </p>
            <textarea
              rows={2}
              placeholder="Notes or internal comment (optional)..."
              value={modalText}
              onChange={(e) => setModalText(e.target.value)}
              className="w-full rounded-xl border border-slate-200 p-2.5 text-xs text-slate-800 mb-4"
            />
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setActiveModal(null)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={approveMutation.isPending}
                onClick={() => approveMutation.mutate()}
                className="rounded-xl bg-sky-600 px-4 py-2 text-xs font-semibold text-white hover:bg-sky-700"
              >
                {approveMutation.isPending ? 'Saving...' : 'Confirm Approval'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* REJECT DIALOG */}
      {activeModal === 'reject' && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-sm font-bold text-slate-900 mb-2">Reject Return Request</h3>
            <div className="space-y-3 mb-4">
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Rejection Reason:
                </label>
                <select
                  value={rejectionReason}
                  onChange={(e) => setRejectionReason(e.target.value)}
                  className="w-full rounded-xl border border-slate-200 p-2 text-xs text-slate-800"
                >
                  <option value="policy_violation">Not eligible under return policy</option>
                  <option value="evidence_rejected">Insufficient evidence / photos</option>
                  <option value="out_of_policy">Past 7-day return window</option>
                  <option value="other">Other reason</option>
                </select>
              </div>
              <div>
                <label className="block text-xs font-semibold text-slate-700 mb-1">
                  Explanation for customer (sent via notification):
                </label>
                <textarea
                  rows={3}
                  required
                  placeholder="Provide a clear explanation for rejecting this return..."
                  value={modalText}
                  onChange={(e) => setModalText(e.target.value)}
                  className="w-full rounded-xl border border-slate-200 p-2 text-xs text-slate-800"
                />
              </div>
            </div>
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setActiveModal(null)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={rejectMutation.isPending || !modalText.trim()}
                onClick={() => rejectMutation.mutate()}
                className="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-50"
              >
                {rejectMutation.isPending ? 'Rejecting...' : 'Reject Return'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* MARK RECEIVED DIALOG */}
      {activeModal === 'received' && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-sm font-bold text-slate-900 mb-2">Mark Package Received</h3>
            <p className="text-xs text-slate-500 mb-3">
              This moves the case to &ldquo;Received at Warehouse&rdquo; so warehouse staff can inspect items and calculate the refund.
            </p>
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setActiveModal(null)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={markReceivedMutation.isPending}
                onClick={() => markReceivedMutation.mutate()}
                className="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700"
              >
                {markReceivedMutation.isPending ? 'Saving...' : 'Confirm Receipt'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* EXECUTE GATEWAY REFUND DIALOG */}
      {activeModal === 'execute_refund' && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-sm font-bold text-slate-900 mb-2">Issue Gateway Refund</h3>
            <p className="text-xs text-slate-600 mb-4">
              Are you sure you want to submit this refund request to the payment gateway?
            </p>
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setActiveModal(null)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={executeRefundMutation.isPending}
                onClick={() => executeRefundMutation.mutate()}
                className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700"
              >
                {executeRefundMutation.isPending ? 'Connecting to gateway...' : 'Confirm & Issue Refund'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* COMPLETE MANUAL REFUND MODAL */}
      {activeModal === 'manual_refund' && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-sm font-bold text-slate-900 mb-2">Record Manual Bank Refund</h3>
            <p className="text-xs text-slate-500 mb-4">
              Once finance completes the transfer, enter the bank reference ID or receipt number below.
            </p>

            {manualRefError && (
              <div className="mb-3 rounded-lg bg-rose-50 border border-rose-200 p-2.5 text-xs text-rose-800 flex items-start gap-1.5">
                <ShieldAlert className="h-4 w-4 shrink-0 text-rose-600 mt-0.5" />
                <span>{manualRefError}</span>
              </div>
            )}

            <div className="mb-4">
              <label className="block text-xs font-semibold text-slate-700 mb-1">
                Bank Transaction Reference / Transfer Receipt ID:
              </label>
              <input
                type="text"
                placeholder="e.g. REF-98432174"
                value={manualExternalRef}
                onChange={(e) => {
                  setManualExternalRef(e.target.value);
                  setManualRefError(null);
                }}
                className="w-full rounded-xl border border-slate-200 p-2.5 text-xs text-slate-900 font-mono focus:border-primary focus:ring-1 focus:ring-primary"
              />
              <p className="mt-1 text-[11px] text-slate-400">
                Note: For security reasons, do not enter a 16-digit card number or IBAN.
              </p>
            </div>

            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setActiveModal(null)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={completeManualMutation.isPending || !manualExternalRef.trim()}
                onClick={validateAndSubmitManual}
                className="rounded-xl bg-purple-600 px-4 py-2 text-xs font-semibold text-white hover:bg-purple-700 disabled:opacity-50"
              >
                {completeManualMutation.isPending ? 'Saving...' : 'Confirm & Complete Case'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* NOTE DIALOG */}
      {activeModal === 'note' && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-sm font-bold text-slate-900 mb-2">Add Internal Note</h3>
            <textarea
              rows={3}
              placeholder="Staff note for the return case audit log..."
              value={modalText}
              onChange={(e) => setModalText(e.target.value)}
              className="w-full rounded-xl border border-slate-200 p-2.5 text-xs text-slate-800 mb-4"
            />
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setActiveModal(null)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={noteMutation.isPending || !modalText.trim()}
                onClick={() => noteMutation.mutate()}
                className="rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-white hover:bg-primary/90 disabled:opacity-50"
              >
                {noteMutation.isPending ? 'Saving...' : 'Save Note'}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* CLOSE DIALOG */}
      {activeModal === 'close' && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="text-sm font-bold text-slate-900 mb-2">Close Return Case</h3>
            <p className="text-xs text-slate-500 mb-4">
              Are you sure you want to permanently close this return case? You can optionally provide a reason below.
            </p>
            <textarea
              rows={3}
              placeholder="Closing note or reason (optional)..."
              value={modalText}
              onChange={(e) => setModalText(e.target.value)}
              className="w-full rounded-xl border border-slate-200 p-2.5 text-xs text-slate-800 mb-4"
            />
            <div className="flex justify-end gap-2">
              <button
                type="button"
                onClick={() => setActiveModal(null)}
                className="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700"
              >
                Cancel
              </button>
              <button
                type="button"
                disabled={closeMutation.isPending}
                onClick={() => closeMutation.mutate()}
                className="rounded-xl bg-slate-800 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-900 disabled:opacity-50"
              >
                {closeMutation.isPending ? 'Closing...' : 'Confirm & Close Case'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

export default AdminReturnDetailPage;

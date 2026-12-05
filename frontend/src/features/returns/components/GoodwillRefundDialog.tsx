import React, { useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { AlertCircle, CheckCircle2, DollarSign, X } from 'lucide-react';
import { adminReturnsApi } from '@/features/returns/adminApi';
import { formatPrice } from '@/lib/formatters';
import { extractApiErrorMessage } from '@/lib/http';

interface GoodwillRefundDialogProps {
  orderNumber: string;
  orderTotalCents: number;
  refundedTotalCents: number;
  isOpen: boolean;
  onClose: () => void;
  onSuccess?: () => void;
}

export const GoodwillRefundDialog: React.FC<GoodwillRefundDialogProps> = ({
  orderNumber,
  orderTotalCents,
  refundedTotalCents,
  isOpen,
  onClose,
  onSuccess,
}) => {
  const queryClient = useQueryClient();

  const remainingCapCents = Math.max(0, orderTotalCents - refundedTotalCents);

  const [amountDollars, setAmountDollars] = useState<string>('');
  const [reason, setReason] = useState('Shipping delay compensation');
  const [note, setNote] = useState('');
  const [isManual, setIsManual] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const parsedDollars = Number(amountDollars);
  const currentCents = amountDollars.trim() !== '' && !Number.isNaN(parsedDollars)
    ? Math.round(parsedDollars * 100)
    : 0;
  const exceedsCap = currentCents > remainingCapCents;

  const mutation = useMutation({
    mutationFn: () => {
      return adminReturnsApi.goodwillRefund(orderNumber, {
        amount: currentCents,
        reason,
        note: note || undefined,
        is_manual: isManual,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['orders'] });
      queryClient.invalidateQueries({ queryKey: ['admin', 'refunds'] });
      if (onSuccess) onSuccess();
      onClose();
    },
    onError: (err: unknown) => {
      setErrorMsg(
        extractApiErrorMessage(err, 'Failed to issue goodwill refund.')
      );
    },
  });

  if (!isOpen) return null;

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!amountDollars || currentCents <= 0) return;
    if (exceedsCap) {
      setErrorMsg(`Entered amount exceeds remaining refundable limit (${formatPrice(remainingCapCents)}).`);
      return;
    }
    setErrorMsg(null);
    mutation.mutate();
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
      <div className="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
        <div className="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
          <div className="flex items-center gap-2">
            <DollarSign className="h-5 w-5 text-emerald-600" />
            <h3 className="text-sm font-bold text-slate-900">
              Issue Goodwill Refund
            </h3>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-lg p-1 text-slate-400 hover:text-slate-600"
          >
            <X className="h-4 w-4" />
          </button>
        </div>

        <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-3 mb-4 text-xs space-y-1">
          <div className="flex justify-between text-slate-600">
            <span>Order Number:</span>
            <span className="font-mono font-bold text-slate-800">{orderNumber}</span>
          </div>
          <div className="flex justify-between text-slate-600">
            <span>Order Total:</span>
            <span className="font-mono">{formatPrice(orderTotalCents)}</span>
          </div>
          <div className="flex justify-between text-slate-600">
            <span>Previously Refunded:</span>
            <span className="font-mono">{formatPrice(refundedTotalCents)}</span>
          </div>
          <div className="flex justify-between font-bold text-slate-900 pt-1 border-t border-slate-200/60">
            <span>Remaining Refundable Limit:</span>
            <span className="font-mono text-emerald-600">
              {formatPrice(remainingCapCents)}
            </span>
          </div>
        </div>

        {errorMsg && (
          <div className="mb-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800 flex items-start gap-1.5">
            <AlertCircle className="h-4 w-4 shrink-0 text-rose-600 mt-0.5" />
            <span>{errorMsg}</span>
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-4 text-xs">
          <div>
            <label className="block font-semibold text-slate-700 mb-1">
              Goodwill Refund Amount (USD):
            </label>
            <input
              type="number"
              min={1}
              step="0.01"
              required
              placeholder="e.g. 25.00"
              value={amountDollars}
              onChange={(e) => {
                setAmountDollars(e.target.value);
                setErrorMsg(null);
              }}
              className="w-full rounded-xl border border-slate-200 p-2.5 font-mono text-slate-900 focus:border-primary focus:ring-1 focus:ring-primary"
            />
            {currentCents > 0 && (
              <p className="mt-1 text-[11px] text-slate-400">
                Refund amount: {formatPrice(currentCents)}
              </p>
            )}
          </div>

          <div>
            <label className="block font-semibold text-slate-700 mb-1">
              Refund Reason:
            </label>
            <select
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              className="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-slate-800"
            >
              <option value="Shipping delay compensation">Shipping delay compensation</option>
              <option value="Customer satisfaction adjustment">Customer satisfaction adjustment</option>
              <option value="Post-purchase courtesy discount">Post-purchase courtesy discount</option>
              <option value="Other goodwill reason">Other goodwill reason</option>
            </select>
          </div>

          <div>
            <label className="block font-semibold text-slate-700 mb-1">
              Internal Staff Note (Optional):
            </label>
            <textarea
              rows={2}
              placeholder="Additional context or manager approval reference..."
              value={note}
              onChange={(e) => setNote(e.target.value)}
              className="w-full rounded-xl border border-slate-200 p-2.5 text-slate-800"
            />
          </div>

          <div>
            <label className="flex items-center gap-2 cursor-pointer text-slate-700">
              <input
                type="checkbox"
                checked={isManual}
                onChange={(e) => setIsManual(e.target.checked)}
                className="h-4 w-4 rounded border-slate-300 text-primary"
              />
              <span>Manual off-gateway transfer (skip payment processor call)</span>
            </label>
          </div>

          <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
            <button
              type="button"
              onClick={onClose}
              className="rounded-xl border border-slate-200 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={mutation.isPending || currentCents <= 0 || exceedsCap}
              className="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2 font-semibold text-white hover:bg-emerald-700 transition disabled:opacity-50"
            >
              <CheckCircle2 className="h-4 w-4" />
              {mutation.isPending ? 'Submitting...' : 'Submit & Issue Refund'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
};

export default GoodwillRefundDialog;

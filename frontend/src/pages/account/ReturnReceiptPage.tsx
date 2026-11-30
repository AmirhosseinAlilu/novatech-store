import React from 'react';
import { useParams, Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import {
  AlertCircle,
  ArrowLeft,
  CheckCircle2,
  Printer,
} from 'lucide-react';
import { returnsApi } from '@/features/returns/api';
import { formatDate, formatPrice } from '@/lib/formatters';
import { paths } from '@/routes/paths';

export const ReturnReceiptPage: React.FC = () => {
  const { number } = useParams<{ number: string }>();

  const {
    data: receipt,
    isLoading,
    error,
  } = useQuery({
    queryKey: ['returns', 'receipt', number],
    queryFn: () => returnsApi.getReceipt(number!),
    enabled: Boolean(number),
  });

  const handlePrint = () => {
    window.print();
  };

  if (isLoading) {
    return (
      <div className="mx-auto max-w-2xl px-4 py-16 text-center">
        <div className="inline-block h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
        <p className="mt-4 text-xs text-slate-500">Loading refund receipt...</p>
      </div>
    );
  }

  if (error || !receipt) {
    return (
      <div className="mx-auto max-w-md px-4 py-16 text-center">
        <div className="rounded-2xl border border-rose-200 bg-rose-50 p-6 text-rose-800">
          <AlertCircle className="mx-auto h-8 w-8 text-rose-600 mb-2" />
          <h2 className="text-base font-bold">Refund Receipt Not Found</h2>
          <p className="mt-1 text-xs">
            A refund receipt is generated only after inspection is completed and the refund has been issued.
          </p>
          <div className="mt-4">
            <Link
              to={paths.accountReturns()}
              className="inline-flex items-center gap-1.5 rounded-lg bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700"
            >
              Back to My Returns
            </Link>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-2xl px-4 py-8">
      {/* Non-printed action bar */}
      <div className="mb-6 flex items-center justify-between print:hidden">
        <Link
          to={paths.accountReturnDetail(receipt.return_number)}
          className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-slate-900"
        >
          <ArrowLeft className="h-4 w-4" />
          Back to Return Details
        </Link>

        <button
          type="button"
          onClick={handlePrint}
          className="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-primary/90"
        >
          <Printer className="h-4 w-4" />
          Print Receipt (Print / PDF)
        </button>
      </div>

      {/* Printable Receipt Card */}
      <div className="rounded-2xl border border-slate-300 bg-white p-8 shadow-sm print:border-none print:shadow-none print:p-0">
        {/* Header */}
        <div className="border-b-2 border-slate-900 pb-5 text-center">
          <div className="inline-flex items-center gap-2 text-emerald-600 mb-2">
            <CheckCircle2 className="h-6 w-6" />
            <span className="text-sm font-bold">Refund Confirmation</span>
          </div>
          <h1 className="text-lg font-extrabold text-slate-900">
            Official Return Refund Receipt
          </h1>
          <p className="mt-1 text-xs text-slate-500">
            NovaTech Store — After-Sales &amp; Finance Department
          </p>
        </div>

        {/* Metadata info grid */}
        <div className="mt-6 grid grid-cols-2 sm:grid-cols-3 gap-4 border-b border-slate-200 pb-5 text-xs">
          <div>
            <span className="text-slate-400 block mb-0.5">Return Number:</span>
            <span className="font-bold text-slate-900 font-mono">{receipt.return_number}</span>
          </div>
          <div>
            <span className="text-slate-400 block mb-0.5">Order Number:</span>
            <span className="font-bold text-slate-900 font-mono">{receipt.order_number}</span>
          </div>
          <div>
            <span className="text-slate-400 block mb-0.5">Completed Date:</span>
            <span className="font-bold text-slate-900">
              {receipt.completed_at ? formatDate(receipt.completed_at) : '---'}
            </span>
          </div>
          <div>
            <span className="text-slate-400 block mb-0.5">Customer Name:</span>
            <span className="font-bold text-slate-900">{receipt.customer_name}</span>
          </div>
          <div>
            <span className="text-slate-400 block mb-0.5">Phone Number:</span>
            <span className="font-bold text-slate-900 font-mono">
              {receipt.customer_phone || '---'}
            </span>
          </div>
          <div>
            <span className="text-slate-400 block mb-0.5">Case Status:</span>
            <span className="font-bold text-emerald-600">{receipt.status_label}</span>
          </div>
        </div>

        {/* Items Table */}
        <div className="mt-6">
          <h2 className="text-xs font-bold text-slate-800 mb-3">Approved Items for Refund:</h2>
          <div className="overflow-x-auto">
            <table className="w-full text-xs text-start">
              <thead>
                <tr className="border-b border-slate-200 text-slate-400">
                  <th className="py-2 text-start font-medium">Item</th>
                  <th className="py-2 text-center font-medium">Qty</th>
                  <th className="py-2 text-end font-medium">Gross Amount</th>
                  <th className="py-2 text-end font-medium">Deductions</th>
                  <th className="py-2 text-end font-medium">Net Refund</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {receipt.items.map((item, idx) => (
                  <tr key={idx} className="text-slate-700">
                    <td className="py-2.5 text-slate-900 font-medium">{item.product_name}</td>
                    <td className="py-2.5 text-center">{item.quantity_accepted}</td>
                    <td className="py-2.5 text-end font-mono">{formatPrice(item.gross_amount)}</td>
                    <td className="py-2.5 text-end font-mono text-rose-500">
                      {item.deduction_amount > 0 ? formatPrice(item.deduction_amount) : '$0.00'}
                    </td>
                    <td className="py-2.5 text-end font-mono font-bold text-slate-900">
                      {formatPrice(item.net_amount)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>

        {/* Totals & Payment Summary */}
        <div className="mt-6 border-t-2 border-slate-200 pt-4 space-y-2 text-xs">
          <div className="flex justify-between text-slate-600">
            <span>Items Refund Subtotal:</span>
            <span className="font-mono">{formatPrice(receipt.items_refund_total)}</span>
          </div>

          {receipt.shipping_refund > 0 && (
            <div className="flex justify-between text-slate-600">
              <span>Shipping Refund (Seller Fault Verified):</span>
              <span className="font-mono">{formatPrice(receipt.shipping_refund)}</span>
            </div>
          )}

          <div className="flex justify-between text-sm font-extrabold text-slate-900 pt-2 border-t border-slate-100">
            <span>Total Refunded:</span>
            <span className="font-mono text-emerald-600">
              {formatPrice(receipt.total_refunded)}
            </span>
          </div>

          <div className="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-1.5 text-[11px] text-slate-600">
            <div className="flex justify-between">
              <span>Refund Method:</span>
              <span className="font-bold text-slate-800">
                {receipt.refund_method === 'manual' ? 'Manual Bank Transfer (ACH / Wire)' : 'Original Payment Gateway Refund'}
              </span>
            </div>
            {receipt.reference && (
              <div className="flex justify-between">
                <span>Bank Reference ID:</span>
                <span className="font-bold font-mono text-slate-900">{receipt.reference}</span>
              </div>
            )}
          </div>
        </div>

        {/* Footer Note */}
        <div className="mt-8 border-t border-slate-200 pt-4 text-center text-[10px] text-slate-400">
          <p>This receipt is system-generated and electronically verified.</p>
          <p className="mt-0.5">If you notice any discrepancy, please contact customer support.</p>
        </div>
      </div>
    </div>
  );
};

export default ReturnReceiptPage;

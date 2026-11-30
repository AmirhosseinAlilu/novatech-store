import React, { useState } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import {
  ArrowRight,
  Clock,
  FileText,
  Package,
  RotateCcw,
} from 'lucide-react';
import { returnsApi } from '@/features/returns/api';
import {
  RETURN_STATUS_CONFIG,
  type ReturnRequest,
} from '@/features/returns/types';
import { formatDate } from '@/lib/formatters';
import { paths } from '@/routes/paths';

type StatusFilter = 'all' | 'in_progress' | 'completed' | 'closed';

export const AccountReturnsPage: React.FC = () => {
  const [filter, setFilter] = useState<StatusFilter>('all');

  const {
    data: returns,
    isLoading,
    error,
  } = useQuery({
    queryKey: ['returns', 'list'],
    queryFn: () => returnsApi.list(),
  });

  const filteredReturns = (returns ?? []).filter((item) => {
    if (filter === 'all') return true;
    if (filter === 'in_progress') {
      return ['requested', 'approved', 'received', 'refund_pending'].includes(
        item.status
      );
    }
    if (filter === 'completed') {
      return item.status === 'completed';
    }
    if (filter === 'closed') {
      return ['rejected', 'cancelled', 'closed_no_refund'].includes(item.status);
    }
    return true;
  });

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-xl font-bold text-slate-900">My Returns</h1>
          <p className="mt-1 text-xs text-slate-500">
            Track return status, submit shipping tracking codes, and download refund receipts
          </p>
        </div>

        <Link
          to={paths.accountOrders()}
          className="inline-flex items-center gap-1.5 text-xs font-semibold text-primary hover:underline"
        >
          View orders to request a return
          <ArrowRight className="h-4 w-4" />
        </Link>
      </div>

      {/* Tabs */}
      <div className="flex border-b border-slate-200">
        {[
          { id: 'all', label: 'All Returns' },
          { id: 'in_progress', label: 'In Progress' },
          { id: 'completed', label: 'Completed' },
          { id: 'closed', label: 'Closed / Cancelled' },
        ].map((tab) => (
          <button
            key={tab.id}
            type="button"
            onClick={() => setFilter(tab.id as StatusFilter)}
            className={`border-b-2 px-4 py-2.5 text-xs font-medium transition ${
              filter === tab.id
                ? 'border-primary text-primary font-bold'
                : 'border-transparent text-slate-500 hover:text-slate-800'
            }`}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* Loading state */}
      {isLoading && (
        <div className="py-12 text-center">
          <div className="inline-block h-6 w-6 animate-spin rounded-full border-2 border-primary border-t-transparent" />
          <p className="mt-2 text-xs text-slate-500">Loading return requests...</p>
        </div>
      )}

      {/* Error state */}
      {error && (
        <div className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-center text-xs text-rose-800">
          Failed to load return requests. Please refresh the page.
        </div>
      )}

      {/* Empty state */}
      {!isLoading && !error && filteredReturns.length === 0 && (
        <div className="rounded-2xl border border-slate-200 bg-white py-12 px-4 text-center shadow-sm">
          <RotateCcw className="mx-auto h-12 w-12 text-slate-300" />
          <h2 className="mt-3 text-sm font-bold text-slate-800">
            No return requests found
          </h2>
          <p className="mt-1 text-xs text-slate-500">
            If an item you purchased has an issue, you can submit a return request from your order details.
          </p>
          <div className="mt-5">
            <Link
              to={paths.accountOrders()}
              className="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-primary/90"
            >
              View Order History
            </Link>
          </div>
        </div>
      )}

      {/* Returns List */}
      {!isLoading && !error && filteredReturns.length > 0 && (
        <div className="space-y-4">
          {filteredReturns.map((ret: ReturnRequest) => {
            const config = RETURN_STATUS_CONFIG[ret.status] || {
              label: ret.status,
              badgeClass: 'bg-slate-100 text-slate-700',
            };

            return (
              <div
                key={ret.id}
                className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm transition hover:border-slate-300"
              >
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3">
                  <div className="flex items-center gap-3">
                    <span className="text-sm font-bold text-slate-900">
                      Return #{ret.number}
                    </span>
                    <span
                      className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${config.badgeClass}`}
                    >
                      {config.label}
                    </span>
                  </div>

                  <div className="flex items-center gap-4 text-xs text-slate-500">
                    {ret.created_at && (
                      <span className="flex items-center gap-1">
                        <Clock className="h-3.5 w-3.5" />
                        {formatDate(ret.created_at)}
                      </span>
                    )}
                    {ret.order && (
                      <Link
                        to={paths.orderDetail(ret.order.number)}
                        className="text-primary hover:underline"
                      >
                        Order {ret.order.number}
                      </Link>
                    )}
                  </div>
                </div>

                <div className="mt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                  <div className="flex items-center gap-2 text-xs text-slate-600">
                    <Package className="h-4 w-4 text-slate-400" />
                    <span>Returned items: {ret.items_count ?? ret.items?.length ?? 1}</span>
                  </div>

                  <div className="flex items-center gap-3">
                    {['completed', 'refund_pending'].includes(ret.status) && (
                      <Link
                        to={paths.accountReturnReceipt(ret.number)}
                        className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50"
                      >
                        <FileText className="h-3.5 w-3.5 text-slate-500" />
                        Refund Receipt
                      </Link>
                    )}

                    <Link
                      to={paths.accountReturnDetail(ret.number)}
                      className="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-primary/90"
                    >
                      Return Details
                      <ArrowRight className="h-3.5 w-3.5" />
                    </Link>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
};

export default AccountReturnsPage;

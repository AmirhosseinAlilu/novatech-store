import React, { useState } from 'react';
import { Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import {
  AlertTriangle,
  Eye,
  RotateCcw,
  Search,
} from 'lucide-react';
import { adminReturnsApi } from '@/features/returns/adminApi';
import {
  RETURN_STATUS_CONFIG,
  type ReturnRequest,
} from '@/features/returns/types';
import { formatDate } from '@/lib/formatters';
import { paths } from '@/routes/paths';

export const AdminReturnsPage: React.FC = () => {
  const [selectedStatus, setSelectedStatus] = useState<string>('all');
  const [search, setSearch] = useState('');
  const [staleOnly, setStaleOnly] = useState(false);
  const [page, setPage] = useState(1);

  const { data, isLoading, error } = useQuery({
    queryKey: ['admin', 'returns', selectedStatus, search, staleOnly, page],
    queryFn: () =>
      adminReturnsApi.list({
        status: selectedStatus === 'all' ? undefined : selectedStatus,
        search: search.trim() || undefined,
        stale_only: staleOnly || undefined,
        page,
        per_page: 15,
      }),
  });

  const counts = data?.counts ?? {};
  const items = data?.items ?? [];
  const meta = data?.meta;

  const tabs = [
    { id: 'all', label: 'All', count: counts.all ?? 0 },
    { id: 'requested', label: 'Pending Review', count: counts.requested ?? 0 },
    { id: 'approved', label: 'Approved', count: counts.approved ?? 0 },
    { id: 'received', label: 'Received at Warehouse', count: counts.received ?? 0 },
    { id: 'refund_pending', label: 'Refund Pending', count: counts.refund_pending ?? 0 },
    { id: 'completed', label: 'Completed', count: counts.completed ?? 0 },
    { id: 'rejected', label: 'Rejected', count: counts.rejected ?? 0 },
    { id: 'cancelled', label: 'Cancelled', count: counts.cancelled ?? 0 },
  ];

  return (
    <div className="space-y-6">
      {/* Top Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200/80 pb-5">
        <div>
          <h1 className="text-xl font-bold text-slate-900">
            Returns Management (RMA Queue)
          </h1>
          <p className="mt-1 text-xs text-slate-500">
            Review return cases, inspect returned inventory at warehouse, and issue refunds
          </p>
        </div>

        <Link
          to={paths.adminRefunds()}
          className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
        >
          View Refund Ledger
        </Link>
      </div>

      {/* Tabs */}
      <div className="flex overflow-x-auto border-b border-slate-200 no-scrollbar">
        {tabs.map((tab) => (
          <button
            key={tab.id}
            type="button"
            onClick={() => {
              setSelectedStatus(tab.id);
              setPage(1);
            }}
            className={`flex items-center gap-2 whitespace-nowrap border-b-2 px-4 py-3 text-xs font-medium transition ${
              selectedStatus === tab.id
                ? 'border-primary text-primary font-bold'
                : 'border-transparent text-slate-500 hover:text-slate-800'
            }`}
          >
            <span>{tab.label}</span>
            {tab.count > 0 && (
              <span
                className={`rounded-full px-2 py-0.5 text-[10px] font-bold ${
                  selectedStatus === tab.id
                    ? 'bg-primary/10 text-primary'
                    : 'bg-slate-100 text-slate-600'
                }`}
              >
                {tab.count}
              </span>
            )}
          </button>
        ))}
      </div>

      {/* Search and Filters */}
      <div className="flex flex-col sm:flex-row items-center justify-between gap-3 bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
        <div className="relative w-full sm:w-80">
          <Search className="absolute end-3 top-2.5 h-4 w-4 text-slate-400" />
          <input
            type="text"
            placeholder="Search return or order number..."
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            className="w-full rounded-lg border border-slate-200 pe-9 ps-3 py-2 text-xs text-slate-800 focus:border-primary focus:ring-1 focus:ring-primary"
          />
        </div>

        <div className="flex items-center gap-3 w-full sm:w-auto">
          <label className="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
            <input
              type="checkbox"
              checked={staleOnly}
              onChange={(e) => {
                setStaleOnly(e.target.checked);
                setPage(1);
              }}
              className="h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary"
            />
            <span>Overdue cases only (unreceived / uninspected)</span>
          </label>
        </div>
      </div>

      {/* Table */}
      <div className="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        {isLoading && (
          <div className="py-16 text-center">
            <div className="inline-block h-6 w-6 animate-spin rounded-full border-2 border-primary border-t-transparent" />
            <p className="mt-2 text-xs text-slate-500">Loading return requests...</p>
          </div>
        )}

        {error && (
          <div className="p-8 text-center text-xs text-rose-600">
            Failed to load returns. Please try again.
          </div>
        )}

        {!isLoading && !error && items.length === 0 && (
          <div className="p-12 text-center">
            <RotateCcw className="mx-auto h-10 w-10 text-slate-300 mb-2" />
            <p className="text-xs font-semibold text-slate-600">
              No return cases match these filters.
            </p>
          </div>
        )}

        {!isLoading && !error && items.length > 0 && (
          <div tabIndex={0} aria-label="Return requests table" className="overflow-x-auto">
            <table className="w-full text-xs text-start">
              <thead>
                <tr className="border-b border-slate-200 bg-slate-50/70 text-slate-500">
                  <th className="py-3 px-4 text-start font-medium">Return #</th>
                  <th className="py-3 px-4 text-start font-medium">Order</th>
                  <th className="py-3 px-4 text-start font-medium">Customer</th>
                  <th className="py-3 px-4 text-start font-medium">Status</th>
                  <th className="py-3 px-4 text-center font-medium">Items</th>
                  <th className="py-3 px-4 text-start font-medium">Submitted</th>
                  <th className="py-3 px-4 text-end font-medium">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {items.map((ret: ReturnRequest) => {
                  const statusCfg = RETURN_STATUS_CONFIG[ret.status] || {
                    label: ret.status,
                    badgeClass: 'bg-slate-100 text-slate-700',
                  };

                  return (
                    <tr key={ret.id} className="hover:bg-slate-50/50 transition">
                      <td className="py-3 px-4 font-bold font-mono text-slate-900">
                        <Link
                          to={paths.adminReturnDetail(ret.number)}
                          className="hover:text-primary transition"
                        >
                          {ret.number}
                        </Link>
                      </td>
                      <td className="py-3 px-4 font-mono text-slate-600">
                        {ret.order ? (
                          <Link
                            to={`/admin/orders/${ret.order.number}`}
                            className="text-primary hover:underline"
                          >
                            {ret.order.number}
                          </Link>
                        ) : (
                          '---'
                        )}
                      </td>
                      <td className="py-3 px-4">
                        <div className="flex items-center gap-1.5">
                          <span className="font-semibold text-slate-800">
                            {ret.customer?.name ?? 'Customer'}
                          </span>
                          {ret.customer?.is_high_return_rate && (
                            <span
                              className="inline-flex items-center gap-0.5 rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-700"
                              title={`High return rate: ${ret.customer.return_rate_percentage}% (${ret.customer.returned_orders_count} of ${ret.customer.total_orders_count} orders)`}
                            >
                              <AlertTriangle className="h-3 w-3" />
                              High Rate
                            </span>
                          )}
                        </div>
                      </td>
                      <td className="py-3 px-4">
                        <span
                          className={`inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-semibold ${statusCfg.badgeClass}`}
                        >
                          {statusCfg.label}
                        </span>
                      </td>
                      <td className="py-3 px-4 text-center text-slate-600">
                        {ret.items_count ?? ret.items?.length ?? 1}
                      </td>
                      <td className="py-3 px-4 text-slate-500">
                        {ret.created_at ? formatDate(ret.created_at) : '---'}
                      </td>
                      <td className="py-3 px-4 text-end">
                        <Link
                          to={paths.adminReturnDetail(ret.number)}
                          className="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50"
                        >
                          <Eye className="h-3.5 w-3.5 text-slate-500" />
                          Review Case
                        </Link>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>

            {meta && meta.last_page > 1 && (
              <div className="flex items-center justify-between border-t border-slate-100 p-4 text-xs text-slate-500">
                <span>
                  Page {meta.current_page} of {meta.last_page} (Total {meta.total} cases)
                </span>
                <div className="flex items-center gap-1">
                  <button
                    type="button"
                    disabled={meta.current_page <= 1}
                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                    className="rounded-lg border border-slate-200 px-3 py-1 font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40"
                  >
                    Previous
                  </button>
                  <button
                    type="button"
                    disabled={meta.current_page >= meta.last_page}
                    onClick={() => setPage((p) => p + 1)}
                    className="rounded-lg border border-slate-200 px-3 py-1 font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40"
                  >
                    Next
                  </button>
                </div>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  );
};

export default AdminReturnsPage;

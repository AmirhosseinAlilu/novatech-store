import React, { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import {
  Search,
  CheckCircle2,
  Clock,
  Truck,
  PackageCheck,
  XCircle,
  RotateCcw,
} from 'lucide-react';
import { adminApi } from '@/features/admin/api';
import type { AdminOrderItem } from '@/features/admin/types';
import { PageHeader } from '@/components/admin/PageHeader';
import { DataTable, type DataTableColumn } from '@/components/admin/DataTable';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge, type BadgeVariant } from '@/components/ui/Badge';
import { Dialog } from '@/components/ui/Dialog';
import { formatPrice, formatDate } from '@/lib/formatters';
import { toastStore } from '@/stores/toastStore';

const ORDER_STATUS_MAP: Record<
  string,
  { label: string; variant: BadgeVariant; icon: React.ReactNode }
> = {
  pending: { label: 'Pending', variant: 'neutral', icon: <Clock className="size-3" /> },
  awaiting_payment: {
    label: 'Awaiting Payment',
    variant: 'warning',
    icon: <Clock className="size-3" />,
  },
  paid: { label: 'Paid', variant: 'success', icon: <CheckCircle2 className="size-3" /> },
  processing: {
    label: 'Processing',
    variant: 'brand',
    icon: <PackageCheck className="size-3" />,
  },
  packed: { label: 'Packed', variant: 'brand', icon: <PackageCheck className="size-3" /> },
  shipped: { label: 'Shipped', variant: 'brand', icon: <Truck className="size-3" /> },
  delivered: { label: 'Delivered', variant: 'success', icon: <CheckCircle2 className="size-3" /> },
  cancelled: { label: 'Cancelled', variant: 'danger', icon: <XCircle className="size-3" /> },
  refunded: { label: 'Refunded', variant: 'danger', icon: <RotateCcw className="size-3" /> },
};

export default function AdminOrdersPage() {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState<string>('all');
  const [page, setPage] = useState(1);

  // Status transition dialog state
  const [selectedOrder, setSelectedOrder] = useState<AdminOrderItem | null>(null);
  const [newStatus, setNewStatus] = useState('');
  const [note, setNote] = useState('');

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['admin', 'orders', { page, status, search }],
    queryFn: () =>
      adminApi.getOrders({
        page,
        per_page: 15,
        status: status === 'all' ? undefined : status,
        number: search.trim() || undefined,
      }),
  });

  const transitionMutation = useMutation({
    mutationFn: ({ id, status, note }: { id: number; status: string; note?: string }) =>
      adminApi.transitionOrderStatus(id, status, note),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'orders'] });
      toastStore.getState().success('Order status updated successfully.');
      setSelectedOrder(null);
      setNote('');
    },
    onError: () => {
      toastStore.getState().error('Status transition is not allowed or an error occurred.');
    },
  });

  const handleOpenTransition = (order: AdminOrderItem) => {
    setSelectedOrder(order);
    setNewStatus(order.status);
    setNote('');
  };

  const handleConfirmTransition = () => {
    if (!selectedOrder || !newStatus) return;
    transitionMutation.mutate({
      id: selectedOrder.id,
      status: newStatus,
      note: note.trim() || undefined,
    });
  };

  const columns: DataTableColumn<AdminOrderItem>[] = [
    {
      key: 'number',
      header: 'Order Number & Date',
      cell: (o) => (
        <div>
          <div className="font-mono font-bold text-neutral-900">
            {o.number}
          </div>
          <div className="mt-0.5 text-[11px] text-neutral-500">
            {formatDate(o.placed_at ?? o.created_at)}
          </div>
        </div>
      ),
    },
    {
      key: 'customer',
      header: 'Customer',
      cell: (o) => (
        <div className="text-xs">
          <div className="font-medium text-neutral-900">{o.customer_name}</div>
          <div className="mt-0.5 text-[11px] text-neutral-500 font-mono" dir="ltr">
            {o.customer_phone || o.customer_email}
          </div>
        </div>
      ),
    },
    {
      key: 'total',
      header: 'Total',
      cell: (o) => (
        <div className="text-xs font-bold text-neutral-900">
          {formatPrice(o.grand_total)}
        </div>
      ),
    },
    {
      key: 'status',
      header: 'Status',
      cell: (o) => {
        const conf = ORDER_STATUS_MAP[o.status] ?? {
          label: o.status_label || o.status,
          variant: 'neutral',
          icon: null,
        };
        return (
          <Badge variant={conf.variant} className="inline-flex items-center gap-1 text-[11px]">
            {conf.icon}
            {conf.label}
          </Badge>
        );
      },
    },
    {
      key: 'actions',
      header: 'Actions',
      cell: (o) => (
        <Button
          size="sm"
          variant="secondary"
          onClick={() => handleOpenTransition(o)}
          className="text-xs h-7 px-2.5"
        >
          Update Status
        </Button>
      ),
    },
  ];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Orders"
        subtitle="Manage customer orders, verify payments, and update fulfillment milestones"
      />

      {/* Filters */}
      <div className="flex flex-col gap-3 rounded-xl border border-neutral-200 bg-white p-4 shadow-2xs sm:flex-row sm:items-center sm:justify-between">
        <div className="relative flex-1 max-w-sm">
          <Search className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-neutral-400" />
          <Input
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            placeholder="Search order number or customer..."
            className="ps-9 text-xs"
          />
        </div>

        <div className="flex items-center gap-2">
          <span className="text-xs text-neutral-500">Status:</span>
          <select
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(1);
            }}
            className="rounded-lg border border-neutral-200 bg-white px-3 py-1.5 text-xs text-neutral-800 focus:border-brand-500 focus:outline-hidden"
          >
            <option value="all">All Statuses</option>
            <option value="awaiting_payment">Awaiting Payment</option>
            <option value="paid">Paid</option>
            <option value="processing">Processing</option>
            <option value="shipped">Shipped</option>
            <option value="delivered">Delivered</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
      </div>

      {/* Orders Table */}
      <div className="rounded-xl border border-neutral-200 bg-white overflow-hidden shadow-2xs">
        <DataTable
          columns={columns}
          rows={data?.data ?? []}
          rowKey={(r) => r.id}
          isLoading={isLoading}
          error={error instanceof Error ? error : null}
          onRetry={refetch}
          emptyTitle="No orders found"
          emptyDescription="No orders match the current filters."
          meta={data?.meta}
        />
      </div>

      {/* Status Transition Dialog */}
      {selectedOrder && (
        <Dialog
          open={!!selectedOrder}
          onClose={() => setSelectedOrder(null)}
          title={`Update Status — Order ${selectedOrder.number}`}
        >
          <div className="space-y-4 pt-2 text-start">
            <div>
              <label className="block text-xs font-medium text-neutral-700 mb-1">
                New Status:
              </label>
              <select
                value={newStatus}
                onChange={(e) => setNewStatus(e.target.value)}
                className="w-full rounded-lg border border-neutral-200 bg-white p-2 text-xs text-neutral-900 focus:border-brand-500 focus:outline-hidden"
              >
                <option value="awaiting_payment">Awaiting Payment</option>
                <option value="paid">Paid</option>
                <option value="processing">Processing</option>
                <option value="packed">Packed</option>
                <option value="shipped">Shipped</option>
                <option value="delivered">Delivered</option>
                <option value="cancelled">Cancelled</option>
              </select>
            </div>

            <div>
              <label className="block text-xs font-medium text-neutral-700 mb-1">
                Admin Note (Optional):
              </label>
              <textarea
                value={note}
                onChange={(e) => setNote(e.target.value)}
                placeholder="Reason, tracking number, or internal note..."
                rows={3}
                className="w-full rounded-lg border border-neutral-200 p-2 text-xs text-neutral-900 focus:border-brand-500 focus:outline-hidden"
              />
            </div>

            <div className="flex justify-end gap-2 pt-2 border-t border-neutral-100">
              <Button
                variant="ghost"
                size="sm"
                onClick={() => setSelectedOrder(null)}
              >
                Cancel
              </Button>
              <Button
                size="sm"
                onClick={handleConfirmTransition}
                disabled={transitionMutation.isPending}
              >
                Save Status
              </Button>
            </div>
          </div>
        </Dialog>
      )}
    </div>
  );
}

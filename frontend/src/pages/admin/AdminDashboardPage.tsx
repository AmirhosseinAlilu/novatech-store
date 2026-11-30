import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
  TrendingUp,
  ShoppingBag,
  Users,
  AlertTriangle,
  Package,
  CheckCircle,
  Clock,
  ArrowUpRight,
} from 'lucide-react';
import { Link } from 'react-router';
import { adminApi } from '@/features/admin/api';
import { PageHeader } from '@/components/admin/PageHeader';
import { Card } from '@/components/ui/Card';
import { Badge } from '@/components/ui/Badge';
import { Spinner } from '@/components/ui/Spinner';
import { formatPrice, formatNumber, formatDate } from '@/lib/formatters';
import { paths } from '@/routes/paths';

export default function AdminDashboardPage() {
  const [range, setRange] = useState<'7d' | '30d' | '90d'>('30d');

  const { data: summary, isLoading: isSummaryLoading } = useQuery({
    queryKey: ['admin', 'dashboard', 'summary', range],
    queryFn: () => adminApi.getDashboardSummary(range),
  });

  const { data: recentOrders = [], isLoading: isOrdersLoading } = useQuery({
    queryKey: ['admin', 'dashboard', 'recent-orders'],
    queryFn: () => adminApi.getRecentOrders(),
  });

  const { data: lowStock = [], isLoading: isLowStockLoading } = useQuery({
    queryKey: ['admin', 'dashboard', 'low-stock'],
    queryFn: () => adminApi.getLowStock(),
  });

  const { data: bestSellers = [], isLoading: isBestSellersLoading } = useQuery({
    queryKey: ['admin', 'dashboard', 'best-sellers', range],
    queryFn: () => adminApi.getBestSellers(range),
  });

  const rangeButtons = [
    { label: 'Last 7 days', value: '7d' as const },
    { label: 'Last 30 days', value: '30d' as const },
    { label: 'Last 90 days', value: '90d' as const },
  ];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Admin Dashboard"
        subtitle="Overview of sales performance, order statuses, inventory, and customers"
        actions={
          <div className="inline-flex rounded-lg border border-neutral-200 bg-white p-1 shadow-xs">
            {rangeButtons.map((btn) => (
              <button
                key={btn.value}
                type="button"
                onClick={() => setRange(btn.value)}
                className={`rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                  range === btn.value
                    ? 'bg-brand-600 text-white shadow-xs'
                    : 'text-neutral-600 hover:text-neutral-900'
                }`}
              >
                {btn.label}
              </button>
            ))}
          </div>
        }
      />

      {/* KPI Cards Grid */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {/* Card 1: Revenue */}
        <Card className="p-5 border-neutral-200">
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-neutral-500">Period Net Revenue</span>
            <div className="flex size-9 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
              <TrendingUp className="size-5" />
            </div>
          </div>
          <div className="mt-4">
            {isSummaryLoading ? (
              <div className="h-7 w-28 animate-pulse rounded-md bg-neutral-100" />
            ) : (
              <div className="text-xl font-bold text-neutral-900">
                {formatPrice(summary?.revenue ?? 0)}
              </div>
            )}
            <div className="mt-1 flex items-center gap-1.5 text-xs text-neutral-500">
              <span>Avg order value:</span>
              <span className="font-medium text-neutral-700">
                {formatPrice(summary?.avg_order_value ?? 0)}
              </span>
            </div>
          </div>
        </Card>

        {/* Card 2: Orders */}
        <Card className="p-5 border-neutral-200">
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-neutral-500">Period Orders</span>
            <div className="flex size-9 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
              <ShoppingBag className="size-5" />
            </div>
          </div>
          <div className="mt-4">
            {isSummaryLoading ? (
              <div className="h-7 w-16 animate-pulse rounded-md bg-neutral-100" />
            ) : (
              <div className="text-xl font-bold text-neutral-900">
                {formatNumber(
                  Object.values(summary?.orders_count ?? {}).reduce((acc, v) => acc + v, 0)
                )}{' '}
                <span className="text-xs font-normal text-neutral-500">orders</span>
              </div>
            )}
            <div className="mt-1 flex items-center gap-2 text-xs text-neutral-500">
              <span className="inline-flex items-center gap-1 text-emerald-600">
                <CheckCircle className="size-3" />
                {formatNumber(summary?.orders_count?.paid ?? 0)} paid
              </span>
              <span>•</span>
              <span className="inline-flex items-center gap-1 text-amber-600">
                <Clock className="size-3" />
                {formatNumber(summary?.orders_count?.awaiting_payment ?? 0)} awaiting
              </span>
            </div>
          </div>
        </Card>

        {/* Card 3: Customers */}
        <Card className="p-5 border-neutral-200">
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-neutral-500">Customers</span>
            <div className="flex size-9 items-center justify-center rounded-lg bg-purple-50 text-purple-600">
              <Users className="size-5" />
            </div>
          </div>
          <div className="mt-4">
            {isSummaryLoading ? (
              <div className="h-7 w-20 animate-pulse rounded-md bg-neutral-100" />
            ) : (
              <div className="text-xl font-bold text-neutral-900">
                {formatNumber(summary?.customers_total ?? 0)}{' '}
                <span className="text-xs font-normal text-neutral-500">users</span>
              </div>
            )}
            <div className="mt-1 flex items-center gap-1 text-xs text-emerald-600">
              <span>+{formatNumber(summary?.new_customers ?? 0)} new signups this period</span>
            </div>
          </div>
        </Card>

        {/* Card 4: Inventory & Low Stock */}
        <Card className="p-5 border-neutral-200">
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-neutral-500">Inventory Health</span>
            <div className="flex size-9 items-center justify-center rounded-lg bg-amber-50 text-amber-600">
              <AlertTriangle className="size-5" />
            </div>
          </div>
          <div className="mt-4">
            {isSummaryLoading ? (
              <div className="h-7 w-16 animate-pulse rounded-md bg-neutral-100" />
            ) : (
              <div className="text-xl font-bold text-neutral-900">
                {formatNumber(summary?.low_stock_count ?? 0)}{' '}
                <span className="text-xs font-normal text-amber-600">low stock items</span>
              </div>
            )}
            <div className="mt-1 flex items-center gap-2 text-xs text-neutral-500">
              <span>{formatNumber(summary?.products.published ?? 0)} active</span>
              <span>•</span>
              <span>{formatNumber(summary?.products.draft ?? 0)} drafts</span>
            </div>
          </div>
        </Card>
      </div>

      {/* Two columns: Recent Orders & Low Stock */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {/* Recent Orders Widget */}
        <Card className="overflow-hidden border-neutral-200">
          <div className="flex items-center justify-between border-b border-neutral-200 px-5 py-4">
            <div className="flex items-center gap-2">
              <ShoppingBag className="size-4 text-neutral-500" />
              <h2 className="text-sm font-bold text-neutral-900">Recent Orders</h2>
            </div>
            <Link
              to={paths.adminOrders()}
              className="inline-flex items-center gap-1 text-xs font-medium text-brand-600 hover:text-brand-700"
            >
              <span>View all</span>
              <ArrowUpRight className="size-3.5" />
            </Link>
          </div>

          <div className="divide-y divide-neutral-100">
            {isOrdersLoading ? (
              <div className="flex h-48 items-center justify-center">
                <Spinner className="size-6 text-brand-600" />
              </div>
            ) : recentOrders.length === 0 ? (
              <div className="p-8 text-center text-xs text-neutral-500">No orders found.</div>
            ) : (
              recentOrders.slice(0, 5).map((order) => (
                <div key={order.id} className="flex items-center justify-between p-4 text-xs">
                  <div>
                    <div className="font-semibold text-neutral-900">
                      Order <span className="font-mono">{order.number}</span>
                    </div>
                    <div className="mt-0.5 text-neutral-500">
                      {order.customer} • {formatDate(order.placed)}
                    </div>
                  </div>
                  <div className="text-end">
                    <div className="font-bold text-neutral-900">
                      {formatPrice(order.grand_total)}
                    </div>
                    <div className="mt-0.5">
                      <Badge
                        variant={
                          order.status === 'paid'
                            ? 'success'
                            : order.status === 'awaiting_payment'
                            ? 'warning'
                            : 'neutral'
                        }
                        className="text-[10px]"
                      >
                        {order.status === 'paid'
                          ? 'Paid'
                          : order.status === 'awaiting_payment'
                          ? 'Awaiting Payment'
                          : order.status === 'processing'
                          ? 'Processing'
                          : order.status}
                      </Badge>
                    </div>
                  </div>
                </div>
              ))
            )}
          </div>
        </Card>

        {/* Low Stock Alerts */}
        <Card className="overflow-hidden border-neutral-200">
          <div className="flex items-center justify-between border-b border-neutral-200 px-5 py-4">
            <div className="flex items-center gap-2">
              <AlertTriangle className="size-4 text-amber-500" />
              <h2 className="text-sm font-bold text-neutral-900">Low Stock Alerts</h2>
            </div>
            <Link
              to={paths.adminProducts()}
              className="inline-flex items-center gap-1 text-xs font-medium text-brand-600 hover:text-brand-700"
            >
              <span>Manage catalog</span>
              <ArrowUpRight className="size-3.5" />
            </Link>
          </div>

          <div className="divide-y divide-neutral-100">
            {isLowStockLoading ? (
              <div className="flex h-48 items-center justify-center">
                <Spinner className="size-6 text-brand-600" />
              </div>
            ) : lowStock.length === 0 ? (
              <div className="p-8 text-center text-xs text-neutral-500">
                All items are adequately stocked.
              </div>
            ) : (
              lowStock.slice(0, 5).map((item) => (
                <div key={item.variant_id} className="flex items-center justify-between p-4 text-xs">
                  <div>
                    <div className="font-semibold text-neutral-900">{item.product_name}</div>
                    <div className="mt-0.5 text-neutral-500 font-mono text-[11px]">
                      SKU: {item.sku}
                    </div>
                  </div>
                  <div className="text-end">
                    <Badge variant={item.available <= 0 ? 'danger' : 'warning'}>
                      {item.available <= 0
                        ? 'Out of stock'
                        : `${formatNumber(item.available)} left`}
                    </Badge>
                  </div>
                </div>
              ))
            )}
          </div>
        </Card>
      </div>

      {/* Best Sellers Section */}
      <Card className="overflow-hidden border-neutral-200">
        <div className="flex items-center justify-between border-b border-neutral-200 px-5 py-4">
          <div className="flex items-center gap-2">
            <Package className="size-4 text-neutral-500" />
            <h2 className="text-sm font-bold text-neutral-900">Top Selling Products</h2>
          </div>
          <span className="text-xs text-neutral-500">By units sold in selected period</span>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-start text-xs">
            <thead className="bg-neutral-50 text-neutral-600 border-b border-neutral-200">
              <tr>
                <th className="py-3 px-4 font-semibold text-start">Product</th>
                <th className="py-3 px-4 font-semibold text-center">Units Sold</th>
                <th className="py-3 px-4 font-semibold text-end">Total Revenue</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-neutral-100">
              {isBestSellersLoading ? (
                <tr>
                  <td colSpan={3} className="py-8 text-center">
                    <Spinner className="size-5 text-brand-600 mx-auto" />
                  </td>
                </tr>
              ) : bestSellers.length === 0 ? (
                <tr>
                  <td colSpan={3} className="py-8 text-center text-neutral-500">
                    No sales data recorded for this period.
                  </td>
                </tr>
              ) : (
                bestSellers.map((item, idx) => (
                  <tr key={item.product_id} className="hover:bg-neutral-50/50">
                    <td className="py-3 px-4">
                      <div className="flex items-center gap-2">
                        <span className="flex size-5 items-center justify-center rounded-full bg-neutral-100 text-[10px] font-bold text-neutral-600">
                          {formatNumber(idx + 1)}
                        </span>
                        <span className="font-medium text-neutral-900">{item.product_name}</span>
                      </div>
                    </td>
                    <td className="py-3 px-4 text-center font-bold text-neutral-700">
                      {formatNumber(item.units_sold)}
                    </td>
                    <td className="py-3 px-4 text-end font-bold text-neutral-900">
                      {formatPrice(item.revenue)}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  );
}

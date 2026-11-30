import { Link } from 'react-router';
import { useCurrentUser } from '@/features/auth/queries';
import { useOrders } from '@/features/orders/queries';
import { useAddresses } from '@/features/checkout/queries';
import { Seo } from '@/components/common/Seo';
import { Card } from '@/components/ui/Card';
import { LinkButton } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Price } from '@/components/common/Price';
import { statusPresentation } from '@/features/orders/status';
import { formatDate, formatNumber } from '@/lib/formatters';
import { paths } from '@/routes/paths';
import { cn } from '@/lib/cn';
import type { OrderListItem } from '@/features/orders/types';
import {
  Package,
  RotateCcw,
  MapPin,
  Bell,
  ShieldCheck,
  User,
  SlidersHorizontal,
  ChevronRight,
  MessageSquare,
  ArrowRight,
  ShoppingBag,
} from 'lucide-react';

export default function AccountDashboardPage() {
  const { data: user } = useCurrentUser();
  const { data: ordersData, isPending: isOrdersPending } = useOrders({ page: 1 });
  const { data: addressesData } = useAddresses();

  const orders: OrderListItem[] = ordersData?.items ?? [];
  const totalOrders = ordersData?.meta?.total ?? orders.length;
  const addressesCount = addressesData?.data?.length ?? 0;
  const recentOrders = orders.slice(0, 3);

  const roleLabel =
    user?.role === 'admin' ? 'Admin' : user?.role === 'support' ? 'Support' : 'Customer';

  return (
    <div className="flex flex-col gap-6">
      <Seo title="My Account" />

      {/* User Welcome Banner */}
      <Card className="flex flex-col gap-4 p-6 sm:flex-row sm:items-center sm:justify-between bg-gradient-to-r from-brand-50/50 to-white dark:from-neutral-900/50 dark:to-neutral-950">
        <div className="flex items-center gap-4">
          <div className="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-brand-100 text-brand-700 dark:bg-brand-950 dark:text-brand-300">
            <User className="h-8 w-8" />
          </div>
          <div className="flex flex-col gap-1">
            <div className="flex items-center gap-2">
              <h1 className="text-xl font-bold text-foreground sm:text-2xl">
                {user?.name || 'Valued Customer'}
              </h1>
              <Badge variant="neutral" className="text-xs">
                {roleLabel}
              </Badge>
            </div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground sm:text-sm">
              {user?.email && <span>{user.email}</span>}
              {user?.verified_phone && (
                <span className="flex items-center gap-1 font-mono">
                  {user.verified_phone}
                </span>
              )}
            </div>
          </div>
        </div>

        <div className="flex shrink-0 items-center gap-2">
          <LinkButton to={paths.accountProfile()} variant="secondary" size="sm">
            Edit Profile
            <ChevronRight className="ms-1 h-4 w-4" />
          </LinkButton>
        </div>
      </Card>

      {/* KPI Stats Grid */}
      <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <Link
          to={paths.accountOrders()}
          className="group block rounded-xl border border-border bg-card p-4 transition-all hover:border-brand-500 hover:shadow-sm"
        >
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-muted-foreground">Orders</span>
            <div className="rounded-lg bg-blue-50 p-2 text-blue-600 dark:bg-blue-950 dark:text-blue-300">
              <Package className="h-5 w-5" />
            </div>
          </div>
          <div className="mt-3 text-2xl font-bold text-foreground">
            {formatNumber(totalOrders)}
          </div>
          <span className="mt-1 flex items-center text-[11px] text-muted-foreground group-hover:text-brand-600">
            View order history
            <ChevronRight className="ms-0.5 h-3 w-3" />
          </span>
        </Link>

        <Link
          to={paths.accountReturns()}
          className="group block rounded-xl border border-border bg-card p-4 transition-all hover:border-brand-500 hover:shadow-sm"
        >
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-muted-foreground">Returns</span>
            <div className="rounded-lg bg-amber-50 p-2 text-amber-600 dark:bg-amber-950 dark:text-amber-300">
              <RotateCcw className="h-5 w-5" />
            </div>
          </div>
          <div className="mt-3 text-2xl font-bold text-foreground">
            {formatNumber(0)}
          </div>
          <span className="mt-1 flex items-center text-[11px] text-muted-foreground group-hover:text-brand-600">
            Track returns
            <ChevronRight className="ms-0.5 h-3 w-3" />
          </span>
        </Link>

        <Link
          to={paths.accountAddresses()}
          className="group block rounded-xl border border-border bg-card p-4 transition-all hover:border-brand-500 hover:shadow-sm"
        >
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-muted-foreground">Addresses</span>
            <div className="rounded-lg bg-emerald-50 p-2 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300">
              <MapPin className="h-5 w-5" />
            </div>
          </div>
          <div className="mt-3 text-2xl font-bold text-foreground">
            {formatNumber(addressesCount)}
          </div>
          <span className="mt-1 flex items-center text-[11px] text-muted-foreground group-hover:text-brand-600">
            Manage addresses
            <ChevronRight className="ms-0.5 h-3 w-3" />
          </span>
        </Link>

        <Link
          to={paths.accountNotifications()}
          className="group block rounded-xl border border-border bg-card p-4 transition-all hover:border-brand-500 hover:shadow-sm"
        >
          <div className="flex items-center justify-between">
            <span className="text-xs font-medium text-muted-foreground">Notifications</span>
            <div className="rounded-lg bg-purple-50 p-2 text-purple-600 dark:bg-purple-950 dark:text-purple-300">
              <Bell className="h-5 w-5" />
            </div>
          </div>
          <div className="mt-3 text-2xl font-bold text-foreground">
            {formatNumber(0)}
          </div>
          <span className="mt-1 flex items-center text-[11px] text-muted-foreground group-hover:text-brand-600">
            View messages
            <ChevronRight className="ms-0.5 h-3 w-3" />
          </span>
        </Link>
      </div>

      {/* Quick shortcuts banner */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <Link
          to={paths.accountPreferences()}
          className="flex items-center justify-between rounded-xl border border-border bg-card p-4 transition-colors hover:bg-neutral-50 dark:hover:bg-neutral-900"
        >
          <div className="flex items-center gap-3">
            <div className="rounded-lg bg-muted p-2 text-muted-foreground">
              <SlidersHorizontal className="h-5 w-5" />
            </div>
            <div>
              <p className="text-sm font-semibold text-foreground">Notification Settings</p>
              <p className="text-xs text-muted-foreground">Manage SMS &amp; email preferences</p>
            </div>
          </div>
          <ChevronRight className="h-4 w-4 text-muted-foreground" />
        </Link>

        <Link
          to={paths.accountSecurity()}
          className="flex items-center justify-between rounded-xl border border-border bg-card p-4 transition-colors hover:bg-neutral-50 dark:hover:bg-neutral-900"
        >
          <div className="flex items-center gap-3">
            <div className="rounded-lg bg-muted p-2 text-muted-foreground">
              <ShieldCheck className="h-5 w-5" />
            </div>
            <div>
              <p className="text-sm font-semibold text-foreground">Security &amp; Sign-in</p>
              <p className="text-xs text-muted-foreground">Password &amp; phone number</p>
            </div>
          </div>
          <ChevronRight className="h-4 w-4 text-muted-foreground" />
        </Link>

        <Link
          to={paths.accountReviews()}
          className="flex items-center justify-between rounded-xl border border-border bg-card p-4 transition-colors hover:bg-neutral-50 dark:hover:bg-neutral-900"
        >
          <div className="flex items-center gap-3">
            <div className="rounded-lg bg-muted p-2 text-muted-foreground">
              <MessageSquare className="h-5 w-5" />
            </div>
            <div>
              <p className="text-sm font-semibold text-foreground">Reviews &amp; Q&amp;A</p>
              <p className="text-xs text-muted-foreground">Your submitted feedback</p>
            </div>
          </div>
          <ChevronRight className="h-4 w-4 text-muted-foreground" />
        </Link>
      </div>

      {/* Recent Orders Section */}
      <Card className="p-6">
        <div className="mb-4 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <ShoppingBag className="h-5 w-5 text-brand-600" />
            <h2 className="text-base font-bold text-foreground">Recent Orders</h2>
          </div>
          {orders.length > 0 && (
            <Link
              to={paths.accountOrders()}
              className="flex items-center text-xs font-medium text-brand-600 hover:text-brand-700"
            >
              View all orders
              <ChevronRight className="ms-1 h-3.5 w-3.5" />
            </Link>
          )}
        </div>

        {isOrdersPending ? (
          <div className="py-8 text-center text-sm text-muted-foreground">
            Loading orders...
          </div>
        ) : recentOrders.length > 0 ? (
          <div className="divide-y divide-border">
            {recentOrders.map((order: OrderListItem) => {
              const presentation = statusPresentation(order.status);
              return (
                <div
                  key={order.number}
                  className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                >
                  <div className="flex flex-col gap-1">
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-sm font-bold text-foreground">
                        {order.number}
                      </span>
                      <span
                        className={cn(
                          'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium',
                          presentation.badge,
                        )}
                      >
                        {presentation.label}
                      </span>
                    </div>
                    <div className="flex items-center gap-3 text-xs text-muted-foreground">
                      {order.placed_at && <span>{formatDate(order.placed_at)}</span>}
                      <span>•</span>
                      <Price price={order.grand_total} />
                    </div>
                  </div>

                  <LinkButton to={paths.orderDetail(order.number)} variant="secondary" size="sm">
                    View Details
                    <ChevronRight className="ms-1 h-3.5 w-3.5" />
                  </LinkButton>
                </div>
              );
            })}
          </div>
        ) : (
          <div className="flex flex-col items-center justify-center py-10 text-center">
            <Package className="h-12 w-12 text-muted-foreground/40 mb-3" />
            <p className="text-sm font-medium text-foreground">You haven&apos;t placed any orders yet.</p>
            <p className="mt-1 text-xs text-muted-foreground">
              Your orders will appear here once you complete a purchase.
            </p>
            <LinkButton to={paths.products()} size="sm" className="mt-4">
              Browse Products
              <ArrowRight className="ms-1.5 h-3.5 w-3.5" />
            </LinkButton>
          </div>
        )}
      </Card>
    </div>
  );
}

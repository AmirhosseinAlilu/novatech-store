import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
  Search,
  Shield,
  CheckCircle,
} from 'lucide-react';
import { adminApi } from '@/features/admin/api';
import type { AdminUserItem } from '@/features/admin/types';
import { PageHeader } from '@/components/admin/PageHeader';
import { DataTable, type DataTableColumn } from '@/components/admin/DataTable';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import { formatDate } from '@/lib/formatters';

export default function AdminUsersPage() {
  const [search, setSearch] = useState('');
  const [role, setRole] = useState<string>('all');
  const [page, setPage] = useState(1);

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['admin', 'users', { page, role, search }],
    queryFn: () =>
      adminApi.getUsers({
        page,
        per_page: 15,
        role: role === 'all' ? undefined : role,
        search: search.trim() || undefined,
      }),
  });

  const columns: DataTableColumn<AdminUserItem>[] = [
    {
      key: 'user',
      header: 'Name & Email',
      cell: (u) => (
        <div className="flex items-center gap-2.5">
          <div className="flex size-9 shrink-0 items-center justify-center rounded-full bg-neutral-100 text-neutral-600 font-bold text-xs">
            {u.name ? u.name.charAt(0) : 'U'}
          </div>
          <div>
            <div className="font-semibold text-neutral-900">{u.name}</div>
            <div className="mt-0.5 text-[11px] text-neutral-500 font-mono" dir="ltr">
              {u.email}
            </div>
          </div>
        </div>
      ),
    },
    {
      key: 'role',
      header: 'Role',
      cell: (u) => (
        <Badge
          variant={
            u.role === 'admin'
              ? 'brand'
              : u.role === 'support'
              ? 'warning'
              : 'neutral'
          }
          className="inline-flex items-center gap-1 text-[11px]"
        >
          <Shield className="size-3" />
          {u.role === 'admin'
            ? 'Admin'
            : u.role === 'support'
            ? 'Support'
            : 'Customer'}
        </Badge>
      ),
    },
    {
      key: 'phone',
      header: 'Phone Number',
      cell: (u) => (
        <div className="text-xs">
          {u.verified_phone_masked ? (
            <span className="font-mono text-neutral-700 font-medium" dir="ltr">
              {u.verified_phone_masked}
            </span>
          ) : (
            <span className="text-neutral-400 text-[11px]">Not set</span>
          )}
        </div>
      ),
    },
    {
      key: 'verification',
      header: 'Verification',
      cell: (u) => (
        <div className="flex items-center gap-2 text-xs">
          {u.has_verified_phone && (
            <span className="inline-flex items-center gap-0.5 text-emerald-600 text-[11px]">
              <CheckCircle className="size-3" />
              Phone
            </span>
          )}
          {u.email_verified_at && (
            <span className="inline-flex items-center gap-0.5 text-blue-600 text-[11px]">
              <CheckCircle className="size-3" />
              Email
            </span>
          )}
          {!u.has_verified_phone && !u.email_verified_at && (
            <span className="text-neutral-400 text-[11px]">Unverified</span>
          )}
        </div>
      ),
    },
    {
      key: 'created_at',
      header: 'Joined Date',
      cell: (u) => (
        <div className="text-xs text-neutral-600 font-mono">
          {u.created_at ? formatDate(u.created_at) : '—'}
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Users"
        subtitle="Manage registered customers, staff roles, and verified contact channels"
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
            placeholder="Search name, email, or phone..."
            className="ps-9 text-xs"
          />
        </div>

        <div className="flex items-center gap-2">
          <span className="text-xs text-neutral-500">Role:</span>
          <select
            value={role}
            onChange={(e) => {
              setRole(e.target.value);
              setPage(1);
            }}
            className="rounded-lg border border-neutral-200 bg-white px-3 py-1.5 text-xs text-neutral-800 focus:border-brand-500 focus:outline-hidden"
          >
            <option value="all">All Roles</option>
            <option value="admin">Admins</option>
            <option value="support">Support</option>
            <option value="customer">Customers</option>
          </select>
        </div>
      </div>

      {/* Users Table */}
      <div className="rounded-xl border border-neutral-200 bg-white overflow-hidden shadow-2xs">
        <DataTable
          columns={columns}
          rows={data?.data ?? []}
          rowKey={(r) => r.id}
          isLoading={isLoading}
          error={error instanceof Error ? error : null}
          onRetry={refetch}
          emptyTitle="No users found"
          emptyDescription="No users match the search criteria."
          meta={data?.meta}
        />
      </div>
    </div>
  );
}

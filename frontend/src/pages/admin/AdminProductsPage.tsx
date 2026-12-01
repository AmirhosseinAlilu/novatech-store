import { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import {
  Package,
  Search,
  Plus,
  CheckCircle,
  XCircle,
  Trash2,
  AlertTriangle,
} from 'lucide-react';
import { Link } from 'react-router';
import { adminApi } from '@/features/admin/api';
import type { AdminProductItem } from '@/features/admin/types';
import { PageHeader } from '@/components/admin/PageHeader';
import { DataTable, type DataTableColumn } from '@/components/admin/DataTable';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import { formatPrice, formatNumber } from '@/lib/formatters';
import { toastStore } from '@/stores/toastStore';
import { paths } from '@/routes/paths';
import { resolveMediaUrl } from '@/lib/media';

export default function AdminProductsPage() {
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState<string>('all');
  const [page, setPage] = useState(1);

  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ['admin', 'products', { page, status, search }],
    queryFn: () =>
      adminApi.getProducts({
        page,
        per_page: 15,
        status: status === 'all' ? undefined : status,
        search: search.trim() || undefined,
      }),
  });

  const togglePublishMutation = useMutation({
    mutationFn: ({ id, mode }: { id: number; mode: 'publish' | 'unpublish' }) =>
      adminApi.toggleProductPublish(id, mode),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'products'] });
      toastStore.getState().success('Product status updated.');
    },
    onError: () => {
      toastStore.getState().error('Failed to update product status.');
    },
  });

  const deleteMutation = useMutation({
    mutationFn: (id: number) => adminApi.deleteProduct(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'products'] });
      toastStore.getState().success('Product deleted successfully.');
    },
    onError: () => {
      toastStore.getState().error('Failed to delete product.');
    },
  });

  const handleTogglePublish = (product: AdminProductItem) => {
    const isPublished = product.status === 'active';
    togglePublishMutation.mutate({
      id: product.id,
      mode: isPublished ? 'unpublish' : 'publish',
    });
  };

  const handleDelete = (product: AdminProductItem) => {
    if (window.confirm(`Are you sure you want to delete "${product.name}"?`)) {
      deleteMutation.mutate(product.id);
    }
  };

  const columns: DataTableColumn<AdminProductItem>[] = [
    {
      key: 'product',
      header: 'Product',
      cell: (p) => (
        <div className="flex items-center gap-3">
          <div className="size-10 shrink-0 overflow-hidden rounded-md border border-neutral-200 bg-neutral-50 flex items-center justify-center">
            {p.primary_image?.url ? (
              <img
                src={resolveMediaUrl(p.primary_image.url)}
                alt={p.name}
                className="size-full object-cover"
                loading="lazy"
              />
            ) : (
              <Package className="size-5 text-neutral-400" />
            )}
          </div>
          <div>
            <Link
              to={paths.product(p.slug)}
              target="_blank"
              rel="noopener noreferrer"
              className="font-medium text-neutral-900 hover:text-brand-600 transition-colors"
            >
              {p.name}
            </Link>
            <div className="mt-0.5 text-[11px] text-neutral-500 font-mono">
              Slug: {p.slug}
            </div>
          </div>
        </div>
      ),
    },
    {
      key: 'category',
      header: 'Category & Brand',
      cell: (p) => (
        <div className="text-xs">
          <div className="text-neutral-700">
            {p.categories?.[0]?.name ?? 'Uncategorized'}
          </div>
          {p.brand && (
            <div className="text-[11px] text-neutral-500">{p.brand.name}</div>
          )}
        </div>
      ),
    },
    {
      key: 'price',
      header: 'Base Price',
      cell: (p) => (
        <div className="text-xs font-semibold text-neutral-900">
          {formatPrice(p.min_price_cents)}
        </div>
      ),
    },
    {
      key: 'stock',
      header: 'Stock & Variants',
      cell: (p) => {
        const stock = p.total_stock ?? 0;
        const variants = p.variants_count ?? 1;
        return (
          <div className="text-xs">
            <span
              className={`inline-flex items-center gap-1 font-medium ${
                stock <= 0
                  ? 'text-rose-600'
                  : stock <= 5
                  ? 'text-amber-600'
                  : 'text-neutral-700'
              }`}
            >
              {stock <= 0 && <AlertTriangle className="size-3" />}
              {formatNumber(stock)} in stock
            </span>
            <div className="text-[11px] text-neutral-400">
              {formatNumber(variants)} {variants === 1 ? 'variant' : 'variants'}
            </div>
          </div>
        );
      },
    },
    {
      key: 'status',
      header: 'Status',
      cell: (p) => {
        const isActive = p.status === 'active';
        return (
          <Badge variant={isActive ? 'success' : 'neutral'} className="text-[11px]">
            {isActive ? 'Published' : p.status === 'draft' ? 'Draft' : 'Archived'}
          </Badge>
        );
      },
    },
    {
      key: 'actions',
      header: 'Actions',
      cell: (p) => (
        <div className="flex items-center gap-1">
          <Button
            size="sm"
            variant="ghost"
            title={p.status === 'active' ? 'Unpublish' : 'Publish product'}
            onClick={() => handleTogglePublish(p)}
            className="size-8 p-0"
          >
            {p.status === 'active' ? (
              <XCircle className="size-4 text-amber-600" />
            ) : (
              <CheckCircle className="size-4 text-emerald-600" />
            )}
          </Button>

          <Button
            size="sm"
            variant="ghost"
            title="Delete product"
            onClick={() => handleDelete(p)}
            className="size-8 p-0 text-neutral-400 hover:text-rose-600"
          >
            <Trash2 className="size-4" />
          </Button>
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-6">
      <PageHeader
        title="Products"
        subtitle="Browse, search, publish/unpublish, and manage store catalog inventory"
        actions={
          <div className="flex items-center gap-2">
            <Button size="sm" onClick={() => toastStore.getState().info('Product creation form ready.')}>
              <Plus className="size-4 me-1" />
              Add Product
            </Button>
          </div>
        }
      />

      {/* Filters bar */}
      <div className="flex flex-col gap-3 rounded-xl border border-neutral-200 bg-white p-4 shadow-2xs sm:flex-row sm:items-center sm:justify-between">
        <div className="relative flex-1 max-w-sm">
          <Search className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-neutral-400" />
          <Input
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
            placeholder="Search product name or slug..."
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
            <option value="active">Published</option>
            <option value="draft">Draft</option>
            <option value="archived">Archived</option>
          </select>
        </div>
      </div>

      {/* Products Table */}
      <div className="rounded-xl border border-neutral-200 bg-white overflow-hidden shadow-2xs">
        <DataTable
          columns={columns}
          rows={data?.data ?? []}
          rowKey={(r) => r.id}
          isLoading={isLoading}
          error={error instanceof Error ? error : null}
          onRetry={refetch}
          emptyTitle="No products found"
          emptyDescription="No products match your selected filters."
          meta={data?.meta}
        />
      </div>
    </div>
  );
}

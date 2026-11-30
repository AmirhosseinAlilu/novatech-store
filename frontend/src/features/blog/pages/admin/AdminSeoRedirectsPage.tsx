import React, { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Spinner } from '@/components/ui/Spinner';
import { useAdminRedirects } from '../../adminQueries';
import { adminBlogApi } from '../../adminApi';
import { formatDate, formatNumber } from '@/lib/formatters';

export const AdminSeoRedirectsPage: React.FC = () => {
  const [searchTerm, setSearchTerm] = useState('');
  const [page, setPage] = useState(1);
  const queryClient = useQueryClient();

  const { data, isLoading } = useAdminRedirects({
    q: searchTerm || undefined,
    page,
  });

  // Create form state
  const [fromPath, setFromPath] = useState('');
  const [toPath, setToPath] = useState('');
  const [statusCode, setStatusCode] = useState<301 | 302>(301);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState<string | null>(null);

  const validatePaths = (from: string, to: string): string | null => {
    if (!from.startsWith('/')) return 'Source path must start with "/".';
    if (!to.startsWith('/')) return 'Target path must start with "/" (external redirects are not allowed).';
    if (from.toLowerCase() === to.toLowerCase()) return 'Source and target paths cannot be identical (redirect loop).';
    if (/^[a-z]+:/i.test(to) || to.startsWith('//')) return 'Open redirects to external domains are not allowed.';
    return null;
  };

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    setErrorMessage(null);

    const validation = validatePaths(fromPath.trim(), toPath.trim());
    if (validation) {
      setErrorMessage(validation);
      return;
    }

    try {
      setIsSubmitting(true);
      await adminBlogApi.createRedirect({
        from_path: fromPath.trim(),
        to_path: toPath.trim(),
        status_code: statusCode,
      });
      setFromPath('');
      setToPath('');
      queryClient.invalidateQueries({ queryKey: ['admin', 'seo', 'redirects'] });
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to create redirect';
      setErrorMessage(msg);
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleDelete = async (id: number, from: string) => {
    if (!window.confirm(`Are you sure you want to delete the redirect for "${from}"?`)) return;
    try {
      await adminBlogApi.deleteRedirect(id);
      queryClient.invalidateQueries({ queryKey: ['admin', 'seo', 'redirects'] });
    } catch (err: unknown) {
      alert(err instanceof Error ? err.message : 'Failed to delete redirect');
    }
  };

  return (
    <div className="space-y-6 p-4 md:p-6 max-w-7xl mx-auto">
      {/* Header */}
      <div className="border-b border-neutral-200 pb-5">
        <h1 className="text-xl md:text-2xl font-bold text-neutral-900">SEO Redirects</h1>
        <p className="text-xs md:text-sm text-neutral-500 mt-1">
          Manage 301 and 302 HTTP redirects to prevent 404 errors and preserve search equity
        </p>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Create Card */}
        <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs h-fit space-y-4">
          <h3 className="text-sm font-bold text-neutral-800 border-b border-neutral-100 pb-2">
            Add New Redirect
          </h3>

          {errorMessage && (
            <div className="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
              {errorMessage}
            </div>
          )}

          <form onSubmit={handleCreate} className="space-y-3 text-xs">
            <div>
              <label className="block font-semibold text-neutral-700 mb-1">From Path *</label>
              <input
                type="text"
                dir="ltr"
                placeholder="/old-page-url"
                value={fromPath}
                onChange={(e) => setFromPath(e.target.value)}
                required
                className="w-full rounded-xl border border-neutral-300 px-3 py-2 font-mono focus:border-brand-500 focus:outline-hidden"
              />
              <p className="text-2xs text-neutral-400 mt-1">Must begin with /.</p>
            </div>

            <div>
              <label className="block font-semibold text-neutral-700 mb-1">To Path *</label>
              <input
                type="text"
                dir="ltr"
                placeholder="/new-page-url"
                value={toPath}
                onChange={(e) => setToPath(e.target.value)}
                required
                className="w-full rounded-xl border border-neutral-300 px-3 py-2 font-mono focus:border-brand-500 focus:outline-hidden"
              />
              <p className="text-2xs text-neutral-400 mt-1">Only relative internal paths are permitted.</p>
            </div>

            <div>
              <label className="block font-semibold text-neutral-700 mb-1">Redirect Type (HTTP Status)</label>
              <select
                value={statusCode}
                onChange={(e) => setStatusCode(Number(e.target.value) as 301 | 302)}
                className="w-full rounded-xl border border-neutral-300 px-3 py-2 bg-white text-neutral-800 focus:border-brand-500 focus:outline-hidden"
              >
                <option value={301}>301 - Permanent (recommended for SEO)</option>
                <option value={302}>302 - Temporary</option>
              </select>
            </div>

            <Button
              type="submit"
              variant="primary"
              size="sm"
              fullWidth
              loading={isSubmitting}
              disabled={isSubmitting || !fromPath.trim() || !toPath.trim()}
            >
              Create Redirect
            </Button>
          </form>
        </div>

        {/* List & Search */}
        <div className="lg:col-span-2 space-y-4">
          {/* Search bar */}
          <div className="bg-white rounded-xl border border-neutral-200/80 p-3 shadow-2xs">
            <div className="relative">
              <input
                type="text"
                placeholder="Search source or destination paths..."
                value={searchTerm}
                onChange={(e) => {
                  setSearchTerm(e.target.value);
                  setPage(1);
                }}
                className="w-full rounded-lg border border-neutral-300 pe-8 ps-3 py-1.5 text-xs focus:border-brand-500 focus:outline-hidden"
              />
              <svg
                className="size-4 text-neutral-400 absolute end-2.5 top-1/2 -translate-y-1/2 pointer-events-none"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
              >
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
              </svg>
            </div>
          </div>

          {/* Table */}
          <div className="bg-white rounded-2xl border border-neutral-200/80 shadow-2xs overflow-hidden">
            {isLoading ? (
              <div className="p-12 flex justify-center items-center">
                <Spinner className="size-8 text-brand-600" />
              </div>
            ) : !data?.items.length ? (
              <div className="p-12 text-center text-neutral-500 text-xs">
                No redirects found.
              </div>
            ) : (
              <table className="w-full text-end text-xs text-neutral-700">
                <thead className="bg-neutral-50/80 text-neutral-500 border-b border-neutral-200">
                  <tr>
                    <th className="px-4 py-3 font-semibold text-start">From Path</th>
                    <th className="px-4 py-3 font-semibold text-start">To Path</th>
                    <th className="px-4 py-3 font-semibold text-center">Code</th>
                    <th className="px-4 py-3 font-semibold text-center">Date</th>
                    <th className="px-4 py-3 font-semibold text-end">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-neutral-100">
                  {data.items.map((r) => (
                    <tr key={r.id} className="hover:bg-neutral-50/60 font-mono">
                      <td className="px-4 py-3.5 text-start text-neutral-800 break-all" dir="ltr">
                        {r.from_path}
                      </td>
                      <td className="px-4 py-3.5 text-start text-brand-700 break-all" dir="ltr">
                        {r.to_path}
                      </td>
                      <td className="px-4 py-3.5 text-center">
                        <Badge variant={r.status_code === 301 ? 'brand' : 'warning'}>
                          {r.status_code}
                        </Badge>
                      </td>
                      <td className="px-4 py-3.5 text-center text-neutral-500 font-sans">
                        {formatDate(r.created_at)}
                      </td>
                      <td className="px-4 py-3.5 text-end font-sans">
                        <button
                          type="button"
                          onClick={() => handleDelete(r.id, r.from_path)}
                          className="text-rose-600 hover:text-rose-800 text-xs font-medium cursor-pointer p-1"
                        >
                          Delete
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}

            {/* Pagination */}
            {data && data.meta.last_page > 1 && (
              <div className="flex items-center justify-between p-4 border-t border-neutral-100 text-xs text-neutral-600">
                <div>
                  Page {formatNumber(data.meta.current_page)} of {formatNumber(data.meta.last_page)}
                </div>
                <div className="flex items-center gap-1">
                  <button
                    type="button"
                    onClick={() => setPage((p) => Math.max(1, p - 1))}
                    disabled={data.meta.current_page <= 1}
                    className="px-3 py-1.5 rounded-lg border border-neutral-200 disabled:opacity-40 cursor-pointer hover:bg-neutral-50"
                  >
                    Previous page
                  </button>
                  <button
                    type="button"
                    onClick={() => setPage((p) => Math.min(data.meta.last_page, p + 1))}
                    disabled={data.meta.current_page >= data.meta.last_page}
                    className="px-3 py-1.5 rounded-lg border border-neutral-200 disabled:opacity-40 cursor-pointer hover:bg-neutral-50"
                  >
                    Next page
                  </button>
                </div>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
export default AdminSeoRedirectsPage;

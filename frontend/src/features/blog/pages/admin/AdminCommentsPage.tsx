import React, { useState } from 'react';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Spinner } from '@/components/ui/Spinner';
import { useAdminComments } from '../../adminQueries';
import { adminBlogApi } from '../../adminApi';
import { formatDate, formatNumber } from '@/lib/formatters';

export const AdminCommentsPage: React.FC = () => {
  const [status, setStatus] = useState<string>('pending');
  const [page, setPage] = useState(1);
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [bulkActionLoading, setBulkActionLoading] = useState(false);

  const { data, isLoading, refetch } = useAdminComments({
    status: status === 'all' ? undefined : status,
    page,
  });

  const handleSelectAll = (e: React.ChangeEvent<HTMLInputElement>) => {
    if (e.target.checked && data?.items) {
      setSelectedIds(data.items.map((c) => c.id));
    } else {
      setSelectedIds([]);
    }
  };

  const handleSelectOne = (id: number) => {
    if (selectedIds.includes(id)) {
      setSelectedIds(selectedIds.filter((x) => x !== id));
    } else {
      setSelectedIds([...selectedIds, id]);
    }
  };

  const handleApprove = async (id: number) => {
    await adminBlogApi.approveComment(id);
    setSelectedIds((prev) => prev.filter((x) => x !== id));
    refetch();
  };

  const handleReject = async (id: number) => {
    const reason = window.prompt('Enter rejection reason (optional):') || 'Violation of site guidelines';
    await adminBlogApi.rejectComment(id, reason);
    setSelectedIds((prev) => prev.filter((x) => x !== id));
    refetch();
  };

  const handleDelete = async (id: number) => {
    if (!window.confirm('Are you sure you want to delete this comment?')) return;
    await adminBlogApi.deleteComment(id);
    setSelectedIds((prev) => prev.filter((x) => x !== id));
    refetch();
  };

  const handleBulkAction = async (action: 'approve' | 'reject' | 'delete') => {
    if (!selectedIds.length) return;

    let reason: string | undefined;
    if (action === 'reject') {
      reason = window.prompt('Rejection reason for selected comments:') || 'Violation of site guidelines';
    } else if (action === 'delete') {
      if (!window.confirm(`Are you sure you want to delete ${selectedIds.length} selected comments?`)) return;
    }

    try {
      setBulkActionLoading(true);
      await adminBlogApi.bulkModerateComments({
        action,
        ids: selectedIds,
        reason,
      });
      setSelectedIds([]);
      refetch();
    } finally {
      setBulkActionLoading(false);
    }
  };

  return (
    <div className="space-y-6 p-4 md:p-6 max-w-7xl mx-auto">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-neutral-200 pb-5">
        <div>
          <h1 className="text-xl md:text-2xl font-bold text-neutral-900">Comment Moderation</h1>
          <p className="text-xs md:text-sm text-neutral-500 mt-1">
            Review and moderate user comments submitted on blog posts
          </p>
        </div>

        {/* Status Filters */}
        <div className="flex items-center gap-1 bg-neutral-100 p-1 rounded-xl text-xs font-medium">
          <button
            type="button"
            onClick={() => {
              setStatus('pending');
              setPage(1);
              setSelectedIds([]);
            }}
            className={`px-3 py-1.5 rounded-lg transition-colors cursor-pointer ${
              status === 'pending' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
            }`}
          >
            Pending Review
          </button>
          <button
            type="button"
            onClick={() => {
              setStatus('approved');
              setPage(1);
              setSelectedIds([]);
            }}
            className={`px-3 py-1.5 rounded-lg transition-colors cursor-pointer ${
              status === 'approved' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
            }`}
          >
            Approved
          </button>
          <button
            type="button"
            onClick={() => {
              setStatus('rejected');
              setPage(1);
              setSelectedIds([]);
            }}
            className={`px-3 py-1.5 rounded-lg transition-colors cursor-pointer ${
              status === 'rejected' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
            }`}
          >
            Rejected
          </button>
          <button
            type="button"
            onClick={() => {
              setStatus('all');
              setPage(1);
              setSelectedIds([]);
            }}
            className={`px-3 py-1.5 rounded-lg transition-colors cursor-pointer ${
              status === 'all' ? 'bg-white text-neutral-900 shadow-2xs font-bold' : 'text-neutral-600 hover:text-neutral-900'
            }`}
          >
            All
          </button>
        </div>
      </div>

      {/* Bulk Action Bar */}
      {selectedIds.length > 0 && (
        <div className="flex items-center justify-between bg-neutral-900 text-white px-4 py-3 rounded-xl text-xs shadow-md animate-in fade-in duration-200">
          <span>{formatNumber(selectedIds.length)} comments selected</span>
          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={() => handleBulkAction('approve')}
              disabled={bulkActionLoading}
              className="bg-emerald-600 hover:bg-emerald-700 px-3 py-1.5 rounded-lg font-medium cursor-pointer"
            >
              Bulk Approve
            </button>
            <button
              type="button"
              onClick={() => handleBulkAction('reject')}
              disabled={bulkActionLoading}
              className="bg-amber-600 hover:bg-amber-700 px-3 py-1.5 rounded-lg font-medium cursor-pointer"
            >
              Bulk Reject
            </button>
            <button
              type="button"
              onClick={() => handleBulkAction('delete')}
              disabled={bulkActionLoading}
              className="bg-rose-600 hover:bg-rose-700 px-3 py-1.5 rounded-lg font-medium cursor-pointer"
            >
              Bulk Delete
            </button>
          </div>
        </div>
      )}

      {/* Table / List */}
      <div className="bg-white rounded-2xl border border-neutral-200/80 shadow-2xs overflow-hidden">
        {isLoading ? (
          <div className="p-12 flex justify-center items-center">
            <Spinner className="size-8 text-brand-600" />
          </div>
        ) : !data?.items.length ? (
          <div className="p-12 text-center text-neutral-500 text-xs">
            No comments found in this view.
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-end text-xs text-neutral-700">
              <thead className="bg-neutral-50/80 text-neutral-500 border-b border-neutral-200">
                <tr>
                  <th className="p-4 w-10 text-center">
                    <input
                      type="checkbox"
                      onChange={handleSelectAll}
                      checked={
                        data.items.length > 0 &&
                        data.items.every((item) => selectedIds.includes(item.id))
                      }
                      className="rounded border-neutral-300 text-brand-600 focus:ring-brand-500 cursor-pointer"
                    />
                  </th>
                  <th className="px-4 py-3 font-semibold text-start">User & Article</th>
                  <th className="px-4 py-3 font-semibold text-start">Comment</th>
                  <th className="px-4 py-3 font-semibold text-center">Status</th>
                  <th className="px-4 py-3 font-semibold text-center">Date</th>
                  <th className="px-4 py-3 font-semibold text-end">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-neutral-100">
                {data.items.map((comment) => (
                  <tr key={comment.id} className="hover:bg-neutral-50/60 transition-colors">
                    <td className="p-4 text-center">
                      <input
                        type="checkbox"
                        checked={selectedIds.includes(comment.id)}
                        onChange={() => handleSelectOne(comment.id)}
                        className="rounded border-neutral-300 text-brand-600 focus:ring-brand-500 cursor-pointer"
                      />
                    </td>
                    <td className="px-4 py-3.5 text-start">
                      <p className="font-semibold text-neutral-900">{comment.user_name}</p>
                      <p className="text-2xs text-neutral-500 truncate max-w-xs mt-0.5">
                        Post: {comment.post_title}
                      </p>
                    </td>
                    <td className="px-4 py-3.5 text-start">
                      <p className="text-neutral-700 leading-relaxed max-w-md line-clamp-3">
                        {comment.body}
                      </p>
                      {comment.rejection_reason && (
                        <p className="text-2xs text-rose-600 mt-1">
                          Rejection reason: {comment.rejection_reason}
                        </p>
                      )}
                    </td>
                    <td className="px-4 py-3.5 text-center">
                      {comment.status === 'approved' && <Badge variant="success">Approved</Badge>}
                      {comment.status === 'pending' && <Badge variant="warning">Pending</Badge>}
                      {comment.status === 'rejected' && <Badge variant="danger">Rejected</Badge>}
                    </td>
                    <td className="px-4 py-3.5 text-center text-neutral-500 font-mono">
                      {formatDate(comment.created_at)}
                    </td>
                    <td className="px-4 py-3.5 text-end">
                      <div className="flex items-center justify-end gap-1.5">
                        {comment.status !== 'approved' && (
                          <Button
                            type="button"
                            variant="secondary"
                            size="sm"
                            onClick={() => handleApprove(comment.id)}
                            className="px-2 py-1 text-2xs text-emerald-700 hover:bg-emerald-50"
                          >
                            Approve
                          </Button>
                        )}
                        {comment.status !== 'rejected' && (
                          <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => handleReject(comment.id)}
                            className="px-2 py-1 text-2xs text-amber-700 hover:bg-amber-50"
                          >
                            Reject
                          </Button>
                        )}
                        <Button
                          type="button"
                          variant="danger"
                          size="sm"
                          onClick={() => handleDelete(comment.id)}
                          className="px-2 py-1 text-2xs"
                        >
                          Delete
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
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
  );
};
export default AdminCommentsPage;

import React, { useState, useEffect, useCallback } from 'react';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Spinner } from '@/components/ui/Spinner';
import { formatNumber } from '@/lib/formatters';
import { integrationsApi } from '../api';
import type { AgentDraftItem } from '../types';
import { DraftReviewModal } from '../components/DraftReviewModal';

export const AdminDraftsPage: React.FC = () => {
  const [status, setStatus] = useState<string>('pending');
  const [type, setType] = useState<string>('');
  const [page, setPage] = useState<number>(1);

  const [drafts, setDrafts] = useState<AgentDraftItem[]>([]);
  const [totalCount, setTotalCount] = useState<number>(0);
  const [isLoading, setIsLoading] = useState<boolean>(true);

  const [selectedDraft, setSelectedDraft] = useState<AgentDraftItem | null>(null);
  const [isReviewModalOpen, setIsReviewModalOpen] = useState<boolean>(false);
  const [actionLoading, setActionLoading] = useState<boolean>(false);

  const fetchDrafts = useCallback(async () => {
    setIsLoading(true);
    try {
      const res = await integrationsApi.listDrafts(
        status === 'all' ? undefined : status,
        type || undefined,
        page,
      );
      setDrafts(res.drafts);
      setTotalCount(res.meta.total);
    } catch {
      // Handled by global interceptor
    } finally {
      setIsLoading(false);
    }
  }, [status, type, page]);

  useEffect(() => {
    fetchDrafts();
  }, [fetchDrafts]);

  const handleOpenReview = async (draft: AgentDraftItem) => {
    try {
      const detailed = await integrationsApi.getDraft(draft.id);
      setSelectedDraft(detailed);
      setIsReviewModalOpen(true);
    } catch {
      setSelectedDraft(draft);
      setIsReviewModalOpen(true);
    }
  };

  const handleApprove = async (id: number) => {
    setActionLoading(true);
    try {
      await integrationsApi.approveDraft(id);
      await fetchDrafts();
    } finally {
      setActionLoading(false);
    }
  };

  const handleReject = async (id: number, reason: string) => {
    setActionLoading(true);
    try {
      await integrationsApi.rejectDraft(id, reason);
      await fetchDrafts();
    } finally {
      setActionLoading(false);
    }
  };

  return (
    <div className="p-4 sm:p-6 lg:p-8 space-y-6 max-w-7xl mx-auto">
      {/* Page Header */}
      <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-xl sm:text-2xl font-bold text-neutral-900">
            AI Draft Review Queue
          </h1>
          <p className="text-xs sm:text-sm text-neutral-500 mt-1">
            AI agent proposals requiring human approval before publishing or applying store actions
          </p>
        </div>
        <div className="flex items-center gap-2">
          <Badge variant="outline" className="text-xs px-2.5 py-1">
            Total: {formatNumber(totalCount)} drafts
          </Badge>
        </div>
      </div>

      {/* Filters Bar */}
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-neutral-200 pb-3">
        {/* Status Tabs */}
        <div className="flex gap-2">
          {[
            { id: 'pending', label: 'Pending Review' },
            { id: 'approved', label: 'Approved' },
            { id: 'rejected', label: 'Rejected' },
            { id: 'all', label: 'All' },
          ].map((tab) => (
            <button
              key={tab.id}
              type="button"
              onClick={() => {
                setStatus(tab.id);
                setPage(1);
              }}
              className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer ${
                status === tab.id
                  ? 'bg-brand-600 text-white'
                  : 'bg-neutral-100 text-neutral-600 hover:bg-neutral-200'
              }`}
            >
              {tab.label}
            </button>
          ))}
        </div>

        {/* Type Select */}
        <div className="flex items-center gap-2">
          <label className="text-xs font-semibold text-neutral-600">Type filter:</label>
          <select
            aria-label="Filter by draft type"
            value={type}
            onChange={(e) => {
              setType(e.target.value);
              setPage(1);
            }}
            className="rounded-lg border border-neutral-300 p-1.5 text-xs bg-white text-neutral-800"
          >
            <option value="">All types</option>
            <option value="answer">Question Answer (answer)</option>
            <option value="review_triage">Review Triage (review_triage)</option>
            <option value="order_note">Order Note (order_note)</option>
            <option value="product_faq">Product FAQ (product_faq)</option>
          </select>
        </div>
      </div>

      {/* Table */}
      <div tabIndex={0} aria-label="Drafts table" className="overflow-x-auto rounded-xl border border-neutral-200 bg-white shadow-xs">
        <table className="w-full text-start text-xs">
          <thead className="border-b border-neutral-200 bg-neutral-50 text-neutral-600">
            <tr>
              <th className="py-3 px-4 text-start font-semibold">Subject &amp; Draft Type</th>
              <th className="py-3 px-4 text-start font-semibold">Content Preview</th>
              <th className="py-3 px-4 text-start font-semibold">Agent &amp; Confidence</th>
              <th className="py-3 px-4 text-start font-semibold">Status</th>
              <th className="py-3 px-4 text-start font-semibold">Created At</th>
              <th className="py-3 px-4 text-end font-semibold">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-neutral-100">
            {isLoading ? (
              <tr>
                <td colSpan={6} className="py-12 text-center text-neutral-600">
                  <div className="flex items-center justify-center gap-2">
                    <Spinner className="size-5 text-brand-600" />
                    <span>Loading drafts...</span>
                  </div>
                </td>
              </tr>
            ) : drafts.length === 0 ? (
              <tr>
                <td colSpan={6} className="py-10 text-center text-neutral-600">
                  No drafts match this filter.
                </td>
              </tr>
            ) : (
              drafts.map((d) => {
                const preview =
                  typeof d.content?.text === 'string'
                    ? d.content.text
                    : typeof d.content?.answer === 'string'
                    ? d.content.answer
                    : JSON.stringify(d.content);

                return (
                  <tr key={d.id} className="hover:bg-neutral-50/50">
                    <td className="py-3 px-4">
                      <div className="font-bold text-neutral-900">
                        {d.target_type === 'question'
                          ? 'Answer User Question'
                          : d.target_type === 'review'
                          ? 'Review Triage'
                          : d.target_type === 'order'
                          ? 'Internal Order Note'
                          : 'Content Draft'}
                      </div>
                      <div className="font-mono text-[11px] text-neutral-500 mt-0.5">
                        {d.target_type} #{formatNumber(d.target_id)}
                      </div>
                    </td>

                    <td className="py-3 px-4 max-w-sm truncate text-neutral-700">
                      <span className="line-clamp-2">{preview}</span>
                    </td>

                    <td className="py-3 px-4">
                      <div className="font-medium text-neutral-800">{d.client?.name ?? 'Unknown Agent'}</div>
                      <div className="mt-0.5">
                        <Badge
                          variant={d.confidence >= 0.85 ? 'success' : 'warning'}
                          className="text-[10px] py-0 px-1 font-mono"
                        >
                          Confidence {formatNumber(Math.round(d.confidence * 100))}%
                        </Badge>
                      </div>
                    </td>

                    <td className="py-3 px-4">
                      {d.status === 'pending' ? (
                        <Badge variant="warning">Pending Approval</Badge>
                      ) : d.status === 'approved' ? (
                        <div>
                          <Badge variant="success">Approved</Badge>
                          {d.reviewed_by && (
                            <span className="block text-[10px] text-neutral-500 mt-0.5">
                              by {d.reviewed_by}
                            </span>
                          )}
                        </div>
                      ) : (
                        <div>
                          <Badge variant="danger">Rejected</Badge>
                          {d.rejection_reason && (
                            <span className="block text-[10px] text-red-600 mt-0.5 truncate max-w-xs">
                              {d.rejection_reason}
                            </span>
                          )}
                        </div>
                      )}
                    </td>

                    <td className="py-3 px-4 text-neutral-500 font-mono text-[11px]" dir="ltr">
                      {d.created_at.slice(0, 16).replace('T', ' ')}
                    </td>

                    <td className="py-3 px-4 text-end">
                      <Button
                        type="button"
                        variant={d.status === 'pending' ? 'primary' : 'secondary'}
                        size="sm"
                        onClick={() => handleOpenReview(d)}
                      >
                        {d.status === 'pending' ? 'Review & Decide' : 'View Details'}
                      </Button>
                    </td>
                  </tr>
                );
              })
            )}
          </tbody>
        </table>
      </div>

      {/* Review Modal */}
      <DraftReviewModal
        open={isReviewModalOpen}
        onClose={() => {
          setIsReviewModalOpen(false);
          setSelectedDraft(null);
        }}
        draft={selectedDraft}
        onApprove={handleApprove}
        onReject={handleReject}
        isLoading={actionLoading}
      />
    </div>
  );
};

export default AdminDraftsPage;

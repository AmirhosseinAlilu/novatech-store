import React, { useState } from 'react';
import { Dialog } from '@/components/ui/Dialog';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { formatNumber } from '@/lib/formatters';
import type { AgentDraftItem } from '../types';

interface DraftReviewModalProps {
  open: boolean;
  onClose: () => void;
  draft: AgentDraftItem | null;
  onApprove: (id: number) => Promise<void>;
  onReject: (id: number, reason: string) => Promise<void>;
  isLoading?: boolean;
}

export const DraftReviewModal: React.FC<DraftReviewModalProps> = ({
  open,
  onClose,
  draft,
  onApprove,
  onReject,
  isLoading,
}) => {
  const [rejecting, setRejecting] = useState(false);
  const [rejectionReason, setRejectionReason] = useState('');
  const [actionError, setActionError] = useState<string | null>(null);

  if (!draft) return null;

  const handleApprove = async () => {
    setActionError(null);
    try {
      await onApprove(draft.id);
      onClose();
    } catch (err: unknown) {
      setActionError(err instanceof Error ? err.message : 'Failed to approve draft');
    }
  };

  const handleRejectSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!rejectionReason.trim()) {
      setActionError('Rejection reason is required.');
      return;
    }
    setActionError(null);
    try {
      await onReject(draft.id, rejectionReason.trim());
      setRejecting(false);
      setRejectionReason('');
      onClose();
    } catch (err: unknown) {
      setActionError(err instanceof Error ? err.message : 'Failed to reject draft');
    }
  };

  const proposedText =
    typeof draft.content?.text === 'string'
      ? draft.content.text
      : typeof draft.content?.answer === 'string'
      ? draft.content.answer
      : JSON.stringify(draft.content, null, 2);

  return (
    <Dialog open={open} onClose={onClose} title="Review AI Agent Draft">
      <div className="space-y-4 text-xs">
        {actionError && (
          <div className="rounded-lg bg-red-50 p-2.5 text-red-700 border border-red-200">
            {actionError}
          </div>
        )}

        {/* Metadata Bar */}
        <div className="flex flex-wrap items-center justify-between gap-2 p-3 rounded-lg border bg-neutral-50">
          <div>
            <span className="text-neutral-500">Client: </span>
            <span className="font-bold text-neutral-800">{draft.client?.name ?? 'Unknown Agent'}</span>
          </div>
          <div className="flex items-center gap-2">
            <Badge variant="outline" className="font-mono">
              Type: {draft.type}
            </Badge>
            <Badge variant={draft.confidence >= 0.8 ? 'success' : 'warning'}>
              Confidence: {formatNumber(Math.round(draft.confidence * 100))}%
            </Badge>
          </div>
        </div>

        {/* Side-by-Side or Stacked Diff */}
        <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
          {/* Live entity context */}
          <div className="rounded-lg border border-neutral-200 p-3 bg-white space-y-2">
            <div className="font-bold text-neutral-700 pb-1 border-b border-neutral-100 flex items-center justify-between">
              <span>Live Site Context</span>
              <span className="text-[10px] text-neutral-400 font-mono">
                {draft.target_type} #{draft.target_id}
              </span>
            </div>
            {draft.live_target ? (
              <div className="space-y-1.5 text-neutral-700">
                {draft.live_target.product_name && (
                  <p className="font-semibold text-brand-700">
                    Product: {draft.live_target.product_name}
                  </p>
                )}
                {draft.live_target.body && (
                  <p className="bg-neutral-50 p-2 rounded-md border text-neutral-800">
                    {draft.live_target.body}
                  </p>
                )}
                {draft.live_target.comment && (
                  <p className="bg-neutral-50 p-2 rounded-md border text-neutral-800">
                    {draft.live_target.comment}
                  </p>
                )}
                {draft.live_target.number && (
                  <p className="font-mono">Order: {draft.live_target.number}</p>
                )}
              </div>
            ) : (
              <p className="text-neutral-400 italic">Live entity context unavailable.</p>
            )}
          </div>

          {/* Proposed agent action */}
          <div className="rounded-lg border border-brand-200 p-3 bg-brand-50/30 space-y-2">
            <div className="font-bold text-brand-900 pb-1 border-b border-brand-100">
              Proposed Agent Draft
            </div>
            <div className="p-2.5 rounded-md bg-white border border-brand-100 text-neutral-900 leading-relaxed whitespace-pre-wrap font-sans">
              {proposedText}
            </div>
          </div>
        </div>

        {/* Agent Reasoning */}
        {draft.reasoning && (
          <div className="rounded-lg bg-neutral-100 p-2.5 text-neutral-700 border border-neutral-200">
            <span className="font-bold block mb-1">Agent Reasoning / Source:</span>
            <p className="text-neutral-600">{draft.reasoning}</p>
          </div>
        )}

        {rejecting ? (
          <form onSubmit={handleRejectSubmit} className="space-y-3 pt-2 border-t border-neutral-200">
            <label className="block font-semibold text-neutral-800">
              Rejection reason (recorded in audit log): <span className="text-red-500">*</span>
            </label>
            <textarea
              value={rejectionReason}
              onChange={(e) => setRejectionReason(e.target.value)}
              rows={2}
              placeholder="e.g. Technical specification inaccurate / off-brand tone"
              className="w-full rounded-md border border-neutral-300 p-2 text-xs text-neutral-900 focus:border-red-500"
              disabled={isLoading}
            />
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" size="sm" onClick={() => setRejecting(false)}>
                Cancel
              </Button>
              <Button type="submit" variant="danger" size="sm" disabled={isLoading}>
                {isLoading ? 'Submitting...' : 'Confirm Rejection'}
              </Button>
            </div>
          </form>
        ) : (
          <div className="flex items-center justify-between pt-3 border-t border-neutral-200">
            <Button
              type="button"
              variant="secondary"
              size="sm"
              className="text-red-600 hover:text-red-700"
              onClick={() => setRejecting(true)}
              disabled={isLoading || draft.status !== 'pending'}
            >
              Reject Draft
            </Button>

            <div className="flex items-center gap-2">
              <Button type="button" variant="ghost" size="sm" onClick={onClose} disabled={isLoading}>
                Close
              </Button>
              <Button
                type="button"
                variant="primary"
                size="sm"
                onClick={handleApprove}
                disabled={isLoading || draft.status !== 'pending'}
              >
                {isLoading ? 'Approving...' : 'Approve & Publish'}
              </Button>
            </div>
          </div>
        )}
      </div>
    </Dialog>
  );
};

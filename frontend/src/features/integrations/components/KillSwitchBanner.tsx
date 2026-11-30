import React, { useState } from 'react';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';

interface KillSwitchBannerProps {
  enabled: boolean;
  onToggle: (newState: boolean) => Promise<void>;
  isLoading?: boolean;
}

export const KillSwitchBanner: React.FC<KillSwitchBannerProps> = ({ enabled, onToggle, isLoading }) => {
  const [showConfirm, setShowConfirm] = useState(false);
  const [pendingState, setPendingState] = useState(enabled);

  const handleOpenConfirm = () => {
    setPendingState(!enabled);
    setShowConfirm(true);
  };

  const handleConfirm = async () => {
    setShowConfirm(false);
    await onToggle(pendingState);
  };

  return (
    <>
      <div
        className={`flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 p-4 rounded-xl border transition-colors ${
          enabled ? 'bg-emerald-50/70 border-emerald-200 text-emerald-950' : 'bg-amber-50 border-amber-300 text-amber-950'
        }`}
        role="region"
        aria-label="Integrations emergency kill switch"
      >
        <div className="flex items-start gap-3">
          <span
            className={`mt-1 flex size-3 shrink-0 rounded-full ${
              enabled ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500'
            }`}
            aria-hidden="true"
          />
          <div>
            <div className="flex items-center gap-2">
              <h2 className="text-sm font-bold">
                {enabled ? 'Integrations & AI Agent Layer Active' : 'Kill Switch Active: External Integrations Disabled'}
              </h2>
            </div>
            <p className="mt-1 text-xs text-neutral-600">
              {enabled
                ? 'Outbound webhook deliveries and authorized AI tool requests are actively processed per client API keys.'
                : 'All external API clients and webhook deliveries are temporarily paused (HTTP 503). No database state is modified.'}
            </p>
          </div>
        </div>

        <Button
          type="button"
          variant={enabled ? 'danger' : 'primary'}
          size="sm"
          onClick={handleOpenConfirm}
          disabled={isLoading}
          className="shrink-0"
        >
          {enabled ? 'Activate Kill Switch' : 'Re-enable Integrations'}
        </Button>
      </div>

      <Dialog
        open={showConfirm}
        onClose={() => setShowConfirm(false)}
        title={pendingState ? 'Re-enable External Integrations' : 'Confirm Emergency Kill Switch'}
      >
        <div className="space-y-4 text-sm text-neutral-700">
          <p>
            {pendingState
              ? 'Re-enabling will immediately resume processing queued webhooks and authorized API client requests.'
              : 'Are you sure you want to pause all integrations and connected agent tools? External requests will fail with HTTP 503.'}
          </p>
          <div className="flex justify-end gap-2 pt-2">
            <Button type="button" variant="ghost" onClick={() => setShowConfirm(false)}>
              Cancel
            </Button>
            <Button
              type="button"
              variant={pendingState ? 'primary' : 'danger'}
              onClick={handleConfirm}
              disabled={isLoading}
            >
              {pendingState ? 'Yes, Enable Integrations' : 'Yes, Pause All Connections'}
            </Button>
          </div>
        </div>
      </Dialog>
    </>
  );
};

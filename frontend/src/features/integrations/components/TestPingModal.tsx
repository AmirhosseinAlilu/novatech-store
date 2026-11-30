import React from 'react';
import { Dialog } from '@/components/ui/Dialog';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { formatNumber } from '@/lib/formatters';

interface TestPingResult {
  success: boolean;
  http_status?: number;
  duration_ms?: number;
  response_body_snippet?: string;
  error?: string;
}

interface TestPingModalProps {
  open: boolean;
  onClose: () => void;
  result: TestPingResult | null;
  isLoading: boolean;
  targetUrl: string;
}

export const TestPingModal: React.FC<TestPingModalProps> = ({
  open,
  onClose,
  result,
  isLoading,
  targetUrl,
}) => {
  return (
    <Dialog open={open} onClose={onClose} title="Webhook Test Ping Result">
      <div className="space-y-4 text-xs">
        <div>
          <span className="font-semibold text-neutral-600 block mb-1">Tested URL:</span>
          <code className="block rounded-md bg-neutral-100 p-2 font-mono text-[11px] text-neutral-800 break-all" dir="ltr">
            {targetUrl}
          </code>
        </div>

        {isLoading ? (
          <div className="py-8 text-center text-neutral-500 space-y-2">
            <div className="inline-block size-6 animate-spin rounded-full border-2 border-brand-600 border-t-transparent" />
            <p>Sending signed test ping to target endpoint...</p>
          </div>
        ) : result ? (
          <div className="space-y-3">
            <div className="flex items-center justify-between p-3 rounded-lg border bg-neutral-50">
              <span className="font-semibold text-neutral-700">Delivery Result:</span>
              <div className="flex items-center gap-2">
                {result.success ? (
                  <Badge variant="success">Success (2xx)</Badge>
                ) : (
                  <Badge variant="danger">Failed</Badge>
                )}
                {result.http_status && (
                  <span className="font-mono text-neutral-700">
                    HTTP {formatNumber(result.http_status)}
                  </span>
                )}
                {result.duration_ms && (
                  <span className="font-mono text-neutral-500">
                    ({formatNumber(result.duration_ms)} ms)
                  </span>
                )}
              </div>
            </div>

            {result.error && (
              <div className="rounded-lg bg-red-50 p-3 text-red-700 border border-red-200">
                <span className="font-bold block mb-1">Error Reason:</span>
                <span className="font-mono">{result.error}</span>
              </div>
            )}

            {result.response_body_snippet && (
              <div>
                <span className="font-semibold text-neutral-700 block mb-1">Response Body Snippet:</span>
                <pre className="rounded-lg bg-neutral-900 p-3 text-neutral-100 font-mono text-[11px] overflow-x-auto max-h-40" dir="ltr">
                  {result.response_body_snippet}
                </pre>
              </div>
            )}
          </div>
        ) : null}

        <div className="flex justify-end pt-2 border-t border-neutral-200">
          <Button type="button" variant="primary" onClick={onClose} disabled={isLoading}>
            Close
          </Button>
        </div>
      </div>
    </Dialog>
  );
};

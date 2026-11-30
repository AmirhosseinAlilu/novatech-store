import { useState } from 'react';
import { Container } from '@/components/layout/Container';
import { Seo } from '@/components/common/Seo';
import { TriangleAlert, Copy, Check } from 'lucide-react';
import { Button } from '@/components/ui/Button';

/**
 * The catch-all — an unexpected error that reached the boundary.
 */
export function ErrorPage({ error, reset }: { error?: Error; reset?: () => void }) {
  const [copied, setCopied] = useState(false);
  const requestId = (error as { requestId?: string } | undefined)?.requestId;

  const handleCopy = () => {
    if (requestId) {
      void navigator.clipboard.writeText(requestId);
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    }
  };
  return (
    <Container size="sm" className="py-24">
      <Seo title="Unexpected Error" />
      <div className="flex flex-col items-center gap-6 text-center">
        <div className="text-danger-300">
          <TriangleAlert className="size-20" aria-hidden="true" />
        </div>
        <div>
          <h1 className="text-2xl font-bold text-neutral-800">Something went wrong</h1>
          <p className="mt-2 text-neutral-600">
            An unexpected error occurred. Please try again or refresh the page.
          </p>
          {requestId && (
            <div className="mt-4 inline-flex items-center gap-2 rounded-md border border-neutral-200 bg-neutral-50 px-3 py-1.5 text-xs text-neutral-600">
              <span className="font-medium text-neutral-700">Request ID:</span>
              <code className="font-mono text-neutral-800">{requestId}</code>
              <button
                type="button"
                onClick={handleCopy}
                className="ms-2 inline-flex items-center gap-1 font-medium text-primary-400 hover:text-primary-500 transition-colors"
                aria-label="Copy Request ID"
              >
                {copied ? <Check className="size-3.5 text-success-300" /> : <Copy className="size-3.5" />}
                <span>{copied ? 'Copied' : 'Copy'}</span>
              </button>
            </div>
          )}
          {import.meta.env.DEV && error && (
            <pre className="mt-4 max-h-40 overflow-auto rounded-md bg-neutral-100 p-4 text-start text-xs text-neutral-700">
              {error.message}
            </pre>
          )}
        </div>
        <div className="flex gap-3">
          {reset && (
            <Button variant="secondary" onClick={reset}>
              Try Again
            </Button>
          )}
          <Button onClick={() => window.location.reload()}>Refresh Page</Button>
        </div>
      </div>
    </Container>
  );
}

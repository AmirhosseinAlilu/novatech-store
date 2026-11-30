import React, { useState } from 'react';
import { Dialog } from '@/components/ui/Dialog';
import { Button } from '@/components/ui/Button';

interface SecretRevealDialogProps {
  open: boolean;
  onClose: () => void;
  title: string;
  secret: string;
  description?: string;
}

export const SecretRevealDialog: React.FC<SecretRevealDialogProps> = ({
  open,
  onClose,
  title,
  secret,
  description,
}) => {
  const [copied, setCopied] = useState(false);
  const [confirmed, setConfirmed] = useState(false);

  const handleCopy = async () => {
    try {
      await navigator.clipboard.writeText(secret);
      setCopied(true);
      setTimeout(() => setCopied(false), 2500);
    } catch {
      // Fallback
      setCopied(true);
    }
  };

  const handleClose = () => {
    if (confirmed) {
      setConfirmed(false);
      onClose();
    }
  };

  return (
    <Dialog open={open} onClose={() => {}} title={title}>
      <div className="space-y-4">
        {description && <p className="text-sm text-neutral-600">{description}</p>}

        <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 leading-relaxed">
          <p className="font-bold">⚠️ Important Security Warning:</p>
          <p className="mt-1">
            This secret is one-way hashed in our database and once you close this dialog, it{' '}
            <span className="font-bold underline">can never be viewed again</span>. Please copy and store it now in a
            password manager or secure environment variable (such as your n8n credentials or `.env`).
          </p>
        </div>

        <div>
          <label className="block text-xs font-semibold text-neutral-700 mb-1">API Key / Signing Secret:</label>
          <div className="flex items-center gap-2">
            <input
              type="text"
              readOnly
              value={secret}
              className="flex-1 rounded-lg border border-neutral-300 bg-neutral-100 px-3 py-2 text-xs font-mono select-all text-neutral-900"
              dir="ltr"
            />
            <Button type="button" variant="secondary" size="sm" onClick={handleCopy}>
              {copied ? 'Copied!' : 'Copy Secret'}
            </Button>
          </div>
        </div>

        <div className="pt-2 border-t border-neutral-200">
          <label className="flex items-center gap-2 text-xs text-neutral-700 cursor-pointer">
            <input
              type="checkbox"
              checked={confirmed}
              onChange={(e) => setConfirmed(e.target.checked)}
              className="rounded border-neutral-300 text-brand-600 focus:ring-brand-500"
            />
            <span>I have securely stored this secret and understand it cannot be recovered later.</span>
          </label>
        </div>

        <div className="flex justify-end pt-2">
          <Button type="button" variant="primary" disabled={!confirmed} onClick={handleClose}>
            Close &amp; Continue
          </Button>
        </div>
      </div>
    </Dialog>
  );
};

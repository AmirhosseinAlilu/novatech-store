import React, { useState } from 'react';
import { Dialog } from '@/components/ui/Dialog';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { FormField } from '@/components/ui/FormField';
import { SCOPE_LABELS, type CreateApiClientPayload } from '../types';

interface CreateClientDialogProps {
  open: boolean;
  onClose: () => void;
  onSubmit: (payload: CreateApiClientPayload) => Promise<void>;
  isLoading?: boolean;
}

export const CreateClientDialog: React.FC<CreateClientDialogProps> = ({
  open,
  onClose,
  onSubmit,
  isLoading,
}) => {
  const [name, setName] = useState('');
  const [selectedScopes, setSelectedScopes] = useState<string[]>(['catalog:read']);
  const [ipListRaw, setIpListRaw] = useState('');
  const [expiresAt, setExpiresAt] = useState('');
  const [error, setError] = useState<string | null>(null);

  const toggleScope = (scope: string) => {
    setSelectedScopes((prev) =>
      prev.includes(scope) ? prev.filter((s) => s !== scope) : [...prev, scope],
    );
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!name.trim()) {
      setError('Client name is required.');
      return;
    }
    if (selectedScopes.length === 0) {
      setError('At least one scope must be selected.');
      return;
    }

    const ipList = ipListRaw
      .split('\n')
      .map((ip) => ip.trim())
      .filter(Boolean);

    setError(null);
    try {
      await onSubmit({
        name: name.trim(),
        scopes: selectedScopes,
        ip_allowlist: ipList.length > 0 ? ipList : undefined,
        expires_at: expiresAt || null,
      });
      setName('');
      setSelectedScopes(['catalog:read']);
      setIpListRaw('');
      setExpiresAt('');
    } catch (err: unknown) {
      setError(err instanceof Error ? err.message : 'Failed to create client');
    }
  };

  return (
    <Dialog open={open} onClose={onClose} title="Create New API Client">
      <form onSubmit={handleSubmit} className="space-y-4">
        {error && (
          <div className="rounded-lg bg-red-50 p-3 text-xs text-red-700 border border-red-200">
            {error}
          </div>
        )}

        <FormField label="Client Name / Purpose" required>
          <Input
            value={name}
            onChange={(e) => setName(e.target.value)}
            placeholder="e.g. Support n8n Automation Server"
            disabled={isLoading}
          />
        </FormField>

        <div>
          <label className="block text-xs font-semibold text-neutral-700 mb-2">
            Permission Scopes <span className="text-red-500">*</span>
          </label>
          <div className="space-y-2 rounded-lg border border-neutral-200 p-3 bg-neutral-50/50 max-h-56 overflow-y-auto">
            {Object.entries(SCOPE_LABELS).map(([scope, meta]) => {
              const isChecked = selectedScopes.includes(scope);
              return (
                <label
                  key={scope}
                  className={`flex items-start gap-2 p-2 rounded-md cursor-pointer transition-colors ${
                    isChecked ? 'bg-brand-50 border border-brand-200' : 'hover:bg-neutral-100'
                  }`}
                >
                  <input
                    type="checkbox"
                    checked={isChecked}
                    onChange={() => toggleScope(scope)}
                    className="mt-0.5 rounded border-neutral-300 text-brand-600 focus:ring-brand-500"
                  />
                  <div className="text-xs">
                    <span className="font-bold text-neutral-900">{meta.label}</span>
                    <span className="ms-2 font-mono text-[10px] text-neutral-500" dir="ltr">
                      ({scope})
                    </span>
                    <p className="text-neutral-500 mt-0.5">{meta.desc}</p>
                  </div>
                </label>
              );
            })}
          </div>
        </div>

        <FormField
          label="Allowed IP / CIDR List (Optional)"
          hint="Enter one IP or CIDR range per line (e.g. 192.168.1.10 or 10.0.0.0/24). Leave blank to allow any IP."
        >
          <textarea
            value={ipListRaw}
            onChange={(e) => setIpListRaw(e.target.value)}
            rows={3}
            placeholder="192.168.1.100&#10;10.0.0.0/24"
            className="w-full rounded-lg border border-neutral-300 p-2 text-xs font-mono text-neutral-900 focus:border-brand-500 focus:ring-brand-500"
            dir="ltr"
            disabled={isLoading}
          />
        </FormField>

        <FormField label="Expiration Date (Optional)" hint="Format: YYYY-MM-DD">
          <Input
            type="date"
            value={expiresAt}
            onChange={(e) => setExpiresAt(e.target.value)}
            disabled={isLoading}
          />
        </FormField>

        <div className="flex justify-end gap-2 pt-3 border-t border-neutral-200">
          <Button type="button" variant="ghost" onClick={onClose} disabled={isLoading}>
            Cancel
          </Button>
          <Button type="submit" variant="primary" disabled={isLoading}>
            {isLoading ? 'Creating...' : 'Create Client & Generate Secret'}
          </Button>
        </div>
      </form>
    </Dialog>
  );
};

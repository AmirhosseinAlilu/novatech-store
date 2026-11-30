import React, { useState } from 'react';
import { Dialog } from '@/components/ui/Dialog';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { FormField } from '@/components/ui/FormField';
import { SUPPORTED_EVENTS, type CreateWebhookEndpointPayload } from '../types';

interface CreateWebhookDialogProps {
  open: boolean;
  onClose: () => void;
  onSubmit: (payload: CreateWebhookEndpointPayload) => Promise<void>;
  isLoading?: boolean;
}

export const CreateWebhookDialog: React.FC<CreateWebhookDialogProps> = ({
  open,
  onClose,
  onSubmit,
  isLoading,
}) => {
  const [name, setName] = useState('');
  const [targetUrl, setTargetUrl] = useState('');
  const [selectedEvents, setSelectedEvents] = useState<string[]>(['order.paid', 'inventory.low_stock']);
  const [description, setDescription] = useState('');
  const [includeContact, setIncludeContact] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const toggleEvent = (event: string) => {
    setSelectedEvents((prev) =>
      prev.includes(event) ? prev.filter((e) => e !== event) : [...prev, event],
    );
  };

  const handleSelectAll = () => {
    if (selectedEvents.length === SUPPORTED_EVENTS.length) {
      setSelectedEvents([]);
    } else {
      setSelectedEvents(SUPPORTED_EVENTS.map((e) => e.event));
    }
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const cleanUrl = targetUrl.trim();
    const cleanName = name.trim() || description.trim();

    if (!cleanName) {
      setError('Endpoint name is required.');
      return;
    }

    if (!cleanUrl) {
      setError('Webhook URL is required.');
      return;
    }

    try {
      const parsed = new URL(cleanUrl);
      const isLocal =
        parsed.hostname === 'localhost' ||
        parsed.hostname === '127.0.0.1' ||
        parsed.hostname.endsWith('.local') ||
        parsed.hostname === 'host.docker.internal';
      if (parsed.protocol !== 'https:' && !isLocal) {
        setError('Webhook endpoints must use HTTPS (except localhost / .local during development).');
        return;
      }
    } catch {
      setError('Please enter a valid target URL.');
      return;
    }

    if (selectedEvents.length === 0) {
      setError('Please select at least one event subscription.');
      return;
    }

    setError(null);
    try {
      await onSubmit({
        name: cleanName,
        url: cleanUrl,
        target_url: cleanUrl,
        events: selectedEvents,
        subscribed_events: selectedEvents,
        description: description.trim() || cleanName,
        include_contact: includeContact,
      });
      setName('');
      setTargetUrl('');
      setSelectedEvents(['order.paid', 'inventory.low_stock']);
      setDescription('');
      setIncludeContact(false);
    } catch (err: unknown) {
      setError(err instanceof Error ? err.message : 'Failed to create webhook endpoint');
    }
  };

  return (
    <Dialog open={open} onClose={onClose} title="Add Webhook Endpoint">
      <form onSubmit={handleSubmit} className="space-y-4">
        {error && (
          <div className="rounded-lg bg-red-50 p-3 text-xs text-red-700 border border-red-200">
            {error}
          </div>
        )}

        <FormField
          label="Endpoint Name"
          hint="e.g. n8n Order Automation or Slack Alert Bot"
          required
        >
          <Input
            value={name}
            onChange={(e) => setName(e.target.value)}
            placeholder="e.g. n8n Order Events Webhook"
            disabled={isLoading}
          />
        </FormField>

        <FormField
          label="Target URL"
          hint="Webhook receiver URL in n8n or external service (HTTPS required)"
          required
        >
          <Input
            value={targetUrl}
            onChange={(e) => setTargetUrl(e.target.value)}
            placeholder="https://automation.shop.example.com/webhook/orders"
            dir="ltr"
            disabled={isLoading}
          />
        </FormField>

        <div>
          <div className="flex items-center justify-between mb-2">
            <label className="text-xs font-semibold text-neutral-700">
              Subscribed Events <span className="text-red-500">*</span>
            </label>
            <button
              type="button"
              onClick={handleSelectAll}
              className="text-[11px] text-brand-600 hover:underline"
            >
              {selectedEvents.length === SUPPORTED_EVENTS.length ? 'Deselect all' : 'Select all'}
            </button>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 rounded-lg border border-neutral-200 p-3 bg-neutral-50/50 max-h-56 overflow-y-auto">
            {SUPPORTED_EVENTS.map(({ event, label }) => {
              const isChecked = selectedEvents.includes(event);
              return (
                <label
                  key={event}
                  className={`flex items-start gap-2 p-2 rounded-md cursor-pointer transition-colors ${
                    isChecked ? 'bg-brand-50 border border-brand-200' : 'hover:bg-neutral-100'
                  }`}
                >
                  <input
                    type="checkbox"
                    checked={isChecked}
                    onChange={() => toggleEvent(event)}
                    className="mt-0.5 rounded border-neutral-300 text-brand-600 focus:ring-brand-500"
                  />
                  <div className="text-xs">
                    <span className="font-bold text-neutral-900">{label}</span>
                    <span className="block font-mono text-[10px] text-neutral-500" dir="ltr">
                      {event}
                    </span>
                  </div>
                </label>
              );
            })}
          </div>
        </div>

        <label className="flex items-center gap-2 p-2 rounded-lg border border-neutral-200 bg-neutral-50 cursor-pointer text-xs">
          <input
            type="checkbox"
            checked={includeContact}
            onChange={(e) => setIncludeContact(e.target.checked)}
            className="rounded border-neutral-300 text-brand-600 focus:ring-brand-500"
            disabled={isLoading}
          />
          <span className="text-neutral-700 font-medium">
            Include customer contact details (phone &amp; email PII) in webhook payloads
          </span>
        </label>

        <FormField label="Description (Optional)" hint="Notes on the workflow connected to this URL">
          <Input
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            placeholder="e.g. Sync paid orders into fulfillment sheet"
            disabled={isLoading}
          />
        </FormField>

        <div className="flex justify-end gap-2 pt-3 border-t border-neutral-200">
          <Button type="button" variant="ghost" onClick={onClose} disabled={isLoading}>
            Cancel
          </Button>
          <Button type="submit" variant="primary" disabled={isLoading}>
            {isLoading ? 'Creating...' : 'Create Webhook & Get Secret'}
          </Button>
        </div>
      </form>
    </Dialog>
  );
};

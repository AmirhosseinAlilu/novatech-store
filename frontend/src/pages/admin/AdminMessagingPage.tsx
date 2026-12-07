import { useState } from 'react';
import {
  useAdminMessagingOverview,
  useAdminMessagingSettings,
  useUpdateAdminMessagingSettings,
  useAdminOutbox,
  useResendSms,
  useAdminSuppressions,
  useStoreAdminSuppression,
  useDeleteAdminSuppression,
} from '@/features/messaging/queries';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { FormField } from '@/components/ui/FormField';
import { Dialog } from '@/components/ui/Dialog';
import { Seo } from '@/components/common/Seo';
import { formatDateTime, formatNumber } from '@/lib/formatters';
import { toastStore } from '@/stores/toastStore';
import type { AdminSmsMessage, AdminSuppression } from '@/features/messaging/types';

export default function AdminMessagingPage() {
  const [activeTab, setActiveTab] = useState<'overview' | 'settings' | 'outbox' | 'suppressions'>('overview');

  // Overview
  const { data: overview } = useAdminMessagingOverview();

  // Settings
  const { data: settingsData } = useAdminMessagingSettings();
  const updateSettingsMutation = useUpdateAdminMessagingSettings();
  const [dailyCap, setDailyCap] = useState<number | ''>('');
  const [isSmsEnabled, setIsSmsEnabled] = useState(true);

  // Outbox
  const [purposeFilter, setPurposeFilter] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [recipientFilter, setRecipientFilter] = useState('');
  const { data: outboxData, isLoading: isOutboxLoading } = useAdminOutbox({
    purpose: purposeFilter || undefined,
    status: statusFilter || undefined,
    recipient: recipientFilter || undefined,
  });
  const resendMutation = useResendSms();
  const [selectedMessage, setSelectedMessage] = useState<AdminSmsMessage | null>(null);

  // Suppressions
  const { data: suppressionsData, isLoading: isSuppressionsLoading } = useAdminSuppressions();
  const storeSuppressionMutation = useStoreAdminSuppression();
  const deleteSuppressionMutation = useDeleteAdminSuppression();
  const [isAddSuppressionOpen, setIsAddSuppressionOpen] = useState(false);
  const [suppressionPhone, setSuppressionPhone] = useState('');
  const [suppressionReason, setSuppressionReason] = useState('verbal_staff_request');

  const handleToggleKillSwitch = async (enabled: boolean) => {
    try {
      await updateSettingsMutation.mutateAsync({ 'messaging.sms.enabled': enabled });
      toastStore.getState().success(`SMS gateway ${enabled ? 'enabled' : 'disabled (Kill Switch)'}.`);
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to update SMS gateway status.';
      toastStore.getState().error(message);
    }
  };

  const handleSaveSettings = async (e: React.FormEvent) => {
    e.preventDefault();
    try {
      const payload: Record<string, unknown> = {};
      if (dailyCap !== '') {
        payload['messaging.sms.daily_cap'] = Number(dailyCap);
      }
      payload['messaging.sms.enabled'] = isSmsEnabled;

      await updateSettingsMutation.mutateAsync(payload);
      toastStore.getState().success('Messaging settings saved.');
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to save settings.';
      toastStore.getState().error(message);
    }
  };

  const handleResend = async (id: number) => {
    try {
      await resendMutation.mutateAsync(id);
      toastStore.getState().success('SMS queued for delivery retry.');
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to retry SMS delivery.';
      toastStore.getState().error(message);
    }
  };

  const handleAddSuppression = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!suppressionPhone) {
      toastStore.getState().error('Phone number is required.');
      return;
    }
    try {
      await storeSuppressionMutation.mutateAsync({
        channel: 'sms',
        recipient: suppressionPhone,
        reason: suppressionReason,
      });
      setIsAddSuppressionOpen(false);
      setSuppressionPhone('');
      toastStore.getState().success('Recipient added to suppression list.');
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to add suppression.';
      toastStore.getState().error(message);
    }
  };

  const handleDeleteSuppression = async (id: number) => {
    try {
      await deleteSuppressionMutation.mutateAsync(id);
      toastStore.getState().success('Suppression removed.');
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to remove suppression.';
      toastStore.getState().error(message);
    }
  };

  return (
    <div className="flex flex-col gap-6 py-6 px-4 sm:px-6">
      <Seo title="SMS & Messaging Management" />
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-foreground">
            SMS &amp; Messaging
          </h1>
          <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
            Monitor SMS deliveries, daily budget caps, suppression lists, and gateway settings
          </p>
        </div>

        {/* Global Kill Switch Status Badge */}
        {overview && (
          <div className="flex items-center gap-3">
            <span
              className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ${
                overview.active_kill_switch
                  ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400'
                  : 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-400'
              }`}
            >
              <span
                className={`h-2 w-2 rounded-full ${
                  overview.active_kill_switch ? 'bg-emerald-500' : 'bg-red-500'
                }`}
              />
              {overview.active_kill_switch ? 'SMS Gateway Active' : 'Gateway Paused (Kill Switch)'}
            </span>

            <Button
              variant="secondary"
              size="sm"
              className={
                overview.active_kill_switch
                  ? 'text-red-600 hover:bg-red-50 dark:text-red-400'
                  : 'text-emerald-600 hover:bg-emerald-50 dark:text-emerald-400'
              }
              onClick={() => handleToggleKillSwitch(!overview.active_kill_switch)}
            >
              {overview.active_kill_switch ? 'Emergency Pause' : 'Re-enable Gateway'}
            </Button>
          </div>
        )}
      </div>

      {/* Tabs */}
      <div className="flex border-b border-border text-sm font-medium">
        <button
          onClick={() => setActiveTab('overview')}
          className={`px-4 py-2 border-b-2 transition-colors ${
            activeTab === 'overview'
              ? 'border-primary-600 text-primary-600 font-semibold dark:border-primary-400 dark:text-primary-400'
              : 'border-transparent text-muted-foreground hover:text-foreground'
          }`}
        >
          Overview &amp; Metrics
        </button>
        <button
          onClick={() => {
            setActiveTab('settings');
            if (settingsData) {
              setDailyCap(
                typeof settingsData['messaging.sms.daily_cap'] === 'number'
                  ? settingsData['messaging.sms.daily_cap']
                  : 5000,
              );
              setIsSmsEnabled(
                typeof settingsData['messaging.sms.enabled'] === 'boolean'
                  ? settingsData['messaging.sms.enabled']
                  : true,
              );
            }
          }}
          className={`px-4 py-2 border-b-2 transition-colors ${
            activeTab === 'settings'
              ? 'border-primary-600 text-primary-600 font-semibold dark:border-primary-400 dark:text-primary-400'
              : 'border-transparent text-muted-foreground hover:text-foreground'
          }`}
        >
          Settings &amp; Budget
        </button>
        <button
          onClick={() => setActiveTab('outbox')}
          className={`px-4 py-2 border-b-2 transition-colors ${
            activeTab === 'outbox'
              ? 'border-primary-600 text-primary-600 font-semibold dark:border-primary-400 dark:text-primary-400'
              : 'border-transparent text-muted-foreground hover:text-foreground'
          }`}
        >
          Outbox Log
        </button>
        <button
          onClick={() => setActiveTab('suppressions')}
          className={`px-4 py-2 border-b-2 transition-colors ${
            activeTab === 'suppressions'
              ? 'border-primary-600 text-primary-600 font-semibold dark:border-primary-400 dark:text-primary-400'
              : 'border-transparent text-muted-foreground hover:text-foreground'
          }`}
        >
          Unsubscribes &amp; Suppressions
        </button>
      </div>

      {/* Tab 1: Overview */}
      {activeTab === 'overview' && (
        <div className="flex flex-col gap-6">
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card className="p-5">
              <span className="text-xs text-muted-foreground">Sent Today</span>
              <div className="mt-2 text-2xl font-bold font-mono text-foreground">
                {formatNumber(overview?.total_sent_today ?? 0)}
                <span className="text-xs font-normal text-muted-foreground ms-1">
                  / {formatNumber(overview?.daily_budget_cap ?? 5000)} SMS
                </span>
              </div>
            </Card>

            <Card className="p-5">
              <span className="text-xs text-muted-foreground">Daily Budget Used</span>
              <div className="mt-2 text-2xl font-bold font-mono text-foreground">
                {formatNumber(overview?.budget_usage_pct ?? 0)}%
              </div>
            </Card>

            <Card className="p-5">
              <span className="text-xs text-muted-foreground">Failure Rate</span>
              <div className="mt-2 text-2xl font-bold font-mono text-foreground">
                {formatNumber(overview?.failure_rate_pct ?? 0)}%
              </div>
            </Card>

            <Card className="p-5">
              <span className="text-xs text-muted-foreground">Active Suppressions</span>
              <div className="mt-2 text-2xl font-bold font-mono text-foreground">
                {formatNumber(overview?.total_suppressions ?? 0)}
              </div>
            </Card>
          </div>
        </div>
      )}

      {/* Tab 2: Settings */}
      {activeTab === 'settings' && (
        <Card className="p-6 max-w-xl">
          <form onSubmit={handleSaveSettings} className="flex flex-col gap-5">
            <h2 className="text-base font-semibold text-foreground">SMS Gateway Configuration</h2>

            <label className="flex items-center gap-3 cursor-pointer">
              <input
                type="checkbox"
                checked={isSmsEnabled}
                onChange={(e) => setIsSmsEnabled(e.target.checked)}
                className="h-4 w-4 rounded border-border text-primary-600 focus:ring-primary-500"
              />
              <span className="text-sm font-medium text-foreground">
                Enable SMS Gateway (Kill Switch)
              </span>
            </label>

            <FormField label="Daily SMS Limit (Daily Cap)" htmlFor="daily-cap">
              <Input
                id="daily-cap"
                type="number"
                min={1}
                max={50000}
                value={dailyCap}
                onChange={(e) => setDailyCap(e.target.value === '' ? '' : Number(e.target.value))}
              />
            </FormField>

            <Button
              type="submit"
              loading={updateSettingsMutation.isPending}
              className="w-fit"
            >
              Save Settings
            </Button>
          </form>
        </Card>
      )}

      {/* Tab 3: Outbox */}
      {activeTab === 'outbox' && (
        <div className="flex flex-col gap-4">
          <div className="flex flex-wrap items-center gap-3">
            <select
              value={purposeFilter}
              onChange={(e) => setPurposeFilter(e.target.value)}
              className="h-9 rounded-md border border-border bg-card px-3 text-xs"
            >
              <option value="">All Purposes</option>
              <option value="otp">Verification Code (OTP)</option>
              <option value="transactional">Transactional (Orders)</option>
              <option value="security">Security</option>
              <option value="marketing">Promotional</option>
              <option value="stock_alert">Stock Alerts</option>
            </select>

            <select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="h-9 rounded-md border border-border bg-card px-3 text-xs"
            >
              <option value="">All Statuses</option>
              <option value="sent">Sent</option>
              <option value="queued">Queued</option>
              <option value="failed">Failed</option>
              <option value="suppressed">Suppressed</option>
              <option value="skipped_disabled">Skipped (Kill Switch)</option>
              <option value="skipped_budget">Budget Exceeded</option>
            </select>

            <Input
              placeholder="Search by recipient..."
              value={recipientFilter}
              onChange={(e) => setRecipientFilter(e.target.value)}
              className="h-9 text-xs max-w-xs"
            />
          </div>

          <Card tabIndex={0} aria-label="SMS messages table" className="overflow-x-auto">
            <table className="w-full text-start text-xs">
              <thead className="bg-muted/50 border-b border-border text-muted-foreground">
                <tr>
                  <th className="py-3 px-4">ID</th>
                  <th className="py-3 px-4">Purpose</th>
                  <th className="py-3 px-4">Recipient</th>
                  <th className="py-3 px-4">Template</th>
                  <th className="py-3 px-4">Status</th>
                  <th className="py-3 px-4">Date</th>
                  <th className="py-3 px-4">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {isOutboxLoading ? (
                  <tr>
                    <td colSpan={7} className="py-8 text-center text-muted-foreground">
                      Loading SMS logs...
                    </td>
                  </tr>
                ) : !outboxData?.data?.length ? (
                  <tr>
                    <td colSpan={7} className="py-8 text-center text-muted-foreground">
                      No messages found.
                    </td>
                  </tr>
                ) : (
                  outboxData.data.map((msg: AdminSmsMessage) => (
                    <tr key={msg.id} className="hover:bg-muted/20">
                      <td className="py-3 px-4 font-mono">{msg.id}</td>
                      <td className="py-3 px-4">{msg.purpose}</td>
                      <td className="py-3 px-4 font-mono font-medium">{msg.recipient_masked}</td>
                      <td className="py-3 px-4 font-mono">{msg.template}</td>
                      <td className="py-3 px-4">
                        <span
                          className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${
                            msg.status === 'sent'
                              ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400'
                              : msg.status === 'failed'
                                ? 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-400'
                                : 'bg-muted text-muted-foreground'
                          }`}
                        >
                          {msg.status}
                        </span>
                      </td>
                      <td className="py-3 px-4 text-muted-foreground">
                        {formatDateTime(msg.created_at)}
                      </td>
                      <td className="py-3 px-4 flex items-center gap-2">
                        <Button
                          variant="secondary"
                          size="sm"
                          onClick={() => setSelectedMessage(msg)}
                        >
                          View
                        </Button>
                        {msg.status === 'failed' && (
                          <Button
                            variant="secondary"
                            size="sm"
                            className="text-primary-600 hover:bg-primary-50"
                            onClick={() => handleResend(msg.id)}
                            loading={resendMutation.isPending}
                          >
                            Resend
                          </Button>
                        )}
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </Card>
        </div>
      )}

      {/* Tab 4: Suppressions */}
      {activeTab === 'suppressions' && (
        <div className="flex flex-col gap-4">
          <div className="flex justify-end">
            <Button size="sm" onClick={() => setIsAddSuppressionOpen(true)}>
              Add Suppression
            </Button>
          </div>

          <Card tabIndex={0} aria-label="Suppressions table" className="overflow-x-auto">
            <table className="w-full text-start text-xs">
              <thead className="bg-muted/50 border-b border-border text-muted-foreground">
                <tr>
                  <th className="py-3 px-4">ID</th>
                  <th className="py-3 px-4">Channel</th>
                  <th className="py-3 px-4">Recipient</th>
                  <th className="py-3 px-4">Reason</th>
                  <th className="py-3 px-4">Created</th>
                  <th className="py-3 px-4">Actions</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {isSuppressionsLoading ? (
                  <tr>
                    <td colSpan={6} className="py-8 text-center text-muted-foreground">
                      Loading suppression list...
                    </td>
                  </tr>
                ) : !suppressionsData?.data?.length ? (
                  <tr>
                    <td colSpan={6} className="py-8 text-center text-muted-foreground">
                      The suppression list is empty.
                    </td>
                  </tr>
                ) : (
                  suppressionsData.data.map((item: AdminSuppression) => (
                    <tr key={item.id} className="hover:bg-muted/20">
                      <td className="py-3 px-4 font-mono">{item.id}</td>
                      <td className="py-3 px-4 uppercase">{item.channel}</td>
                      <td className="py-3 px-4 font-mono font-medium">
                        {item.recipient_masked || ''}
                      </td>
                      <td className="py-3 px-4">{item.reason}</td>
                      <td className="py-3 px-4 text-muted-foreground">
                        {formatDateTime(item.created_at)}
                      </td>
                      <td className="py-3 px-4">
                        <Button
                          variant="secondary"
                          size="sm"
                          className="text-red-600 hover:bg-red-50"
                          onClick={() => handleDeleteSuppression(item.id)}
                          loading={deleteSuppressionMutation.isPending}
                        >
                          Remove
                        </Button>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </Card>
        </div>
      )}

      {/* Message Detail Dialog */}
      <Dialog
        open={Boolean(selectedMessage)}
        onClose={() => setSelectedMessage(null)}
        title="SMS Message Details"
      >
        {selectedMessage && (
          <div className="flex flex-col gap-3 text-xs">
            <div>
              <span className="font-semibold text-foreground">Purpose: </span>
              <span>{selectedMessage.purpose}</span>
            </div>
            <div>
              <span className="font-semibold text-foreground">Recipient: </span>
              <span className="font-mono">{selectedMessage.recipient_masked}</span>
            </div>
            <div>
              <span className="font-semibold text-foreground">Template: </span>
              <span className="font-mono">{selectedMessage.template}</span>
            </div>
            <div>
              <span className="font-semibold text-foreground">Status: </span>
              <span>{selectedMessage.status}</span>
            </div>
            {selectedMessage.error && (
              <div>
                <span className="font-semibold text-red-600">Error: </span>
                <span className="text-red-500">{selectedMessage.error}</span>
              </div>
            )}
            {selectedMessage.body && (
              <div className="mt-2 flex flex-col gap-1">
                <span className="font-semibold text-foreground">Message Body:</span>
                <div className="rounded border border-border bg-muted/40 p-3 whitespace-pre-wrap font-sans text-xs">
                  {selectedMessage.body}
                </div>
              </div>
            )}
            <div className="mt-4 flex justify-end">
              <Button variant="secondary" onClick={() => setSelectedMessage(null)}>
                Close
              </Button>
            </div>
          </div>
        )}
      </Dialog>

      {/* Add Suppression Dialog */}
      <Dialog
        open={isAddSuppressionOpen}
        onClose={() => setIsAddSuppressionOpen(false)}
        title="Add Phone Number to Suppression List"
      >
        <form onSubmit={handleAddSuppression} className="flex flex-col gap-4">
          <FormField label="Phone Number" htmlFor="supp-phone" required>
            <Input
              id="supp-phone"
              type="tel"
              ltr
              placeholder="+1 555 234 5678"
              value={suppressionPhone}
              onChange={(e) => setSuppressionPhone(e.target.value)}
              autoFocus
            />
          </FormField>

          <FormField label="Reason" htmlFor="supp-reason">
            <Input
              id="supp-reason"
              value={suppressionReason}
              onChange={(e) => setSuppressionReason(e.target.value)}
            />
          </FormField>

          <div className="mt-2 flex justify-end gap-2">
            <Button
              type="button"
              variant="secondary"
              onClick={() => setIsAddSuppressionOpen(false)}
            >
              Cancel
            </Button>
            <Button type="submit" loading={storeSuppressionMutation.isPending}>
              Save Suppression
            </Button>
          </div>
        </form>
      </Dialog>
    </div>
  );
}

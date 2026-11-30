import React, { useState, useEffect, useCallback } from 'react';
import { Container } from '@/components/layout/Container';
import { Spinner } from '@/components/ui/Spinner';
import { Card } from '@/components/ui/Card';
import { formatNumber } from '@/lib/formatters';
import { integrationsApi } from '../api';
import type {
  ApiClientItem,
  CreateApiClientPayload,
  CreateWebhookEndpointPayload,
  IntegrationSettings,
  WebhookDeliveryItem,
  WebhookEndpointItem,
} from '../types';
import { KillSwitchBanner } from '../components/KillSwitchBanner';
import { ApiClientsTable } from '../components/ApiClientsTable';
import { CreateClientDialog } from '../components/CreateClientDialog';
import { SecretRevealDialog } from '../components/SecretRevealDialog';
import { WebhookEndpointsTable } from '../components/WebhookEndpointsTable';
import { CreateWebhookDialog } from '../components/CreateWebhookDialog';
import { TestPingModal } from '../components/TestPingModal';
import { WebhookDeliveriesDrawer } from '../components/WebhookDeliveriesDrawer';

export const AdminIntegrationsPage: React.FC = () => {
  const [activeTab, setActiveTab] = useState<'clients' | 'webhooks'>('clients');

  // State
  const [settings, setSettings] = useState<IntegrationSettings | null>(null);
  const [clients, setClients] = useState<ApiClientItem[]>([]);
  const [endpoints, setEndpoints] = useState<WebhookEndpointItem[]>([]);
  const [isLoading, setIsLoading] = useState(true);

  // Modals & Drawers
  const [isCreateClientOpen, setIsCreateClientOpen] = useState(false);
  const [isCreateWebhookOpen, setIsCreateWebhookOpen] = useState(false);
  const [secretReveal, setSecretReveal] = useState<{ open: boolean; title: string; secret: string } | null>(null);

  // Ping modal
  const [pingState, setPingState] = useState<{
    open: boolean;
    targetUrl: string;
    loading: boolean;
    result: { success: boolean; http_status?: number; duration_ms?: number; response_body_snippet?: string; error?: string } | null;
  }>({
    open: false,
    targetUrl: '',
    loading: false,
    result: null,
  });

  // Deliveries Drawer
  const [deliveriesDrawer, setDeliveriesDrawer] = useState<{
    open: boolean;
    endpoint: WebhookEndpointItem | null;
    deliveries: WebhookDeliveryItem[];
    loading: boolean;
  }>({
    open: false,
    endpoint: null,
    deliveries: [],
    loading: false,
  });

  const fetchData = useCallback(async () => {
    try {
      const [fetchedSettings, fetchedClients, fetchedEndpoints] = await Promise.all([
        integrationsApi.getSettings(),
        integrationsApi.listApiClients(),
        integrationsApi.listWebhookEndpoints(),
      ]);
      setSettings(fetchedSettings);
      setClients(fetchedClients);
      setEndpoints(fetchedEndpoints);
    } catch {
      // Handled by global toast / interceptor
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    fetchData();
  }, [fetchData]);

  // Kill Switch Toggle
  const handleToggleKillSwitch = async (newState: boolean) => {
    setIsLoading(true);
    try {
      const updated = await integrationsApi.updateSettings({ 'integrations.enabled': newState });
      setSettings(updated);
    } finally {
      setIsLoading(false);
    }
  };

  // API Client Actions
  const handleCreateClient = async (payload: CreateApiClientPayload) => {
    const res = await integrationsApi.createApiClient(payload);
    setIsCreateClientOpen(false);
    setClients((prev) => [res.client, ...prev]);
    setSecretReveal({
      open: true,
      title: `New Key for "${res.client.name}"`,
      secret: res.key,
    });
  };

  const handleRotateClientSecret = async (id: number, graceHours: number) => {
    const res = await integrationsApi.rotateApiClientSecret(id, graceHours);
    setClients((prev) => prev.map((c) => (c.id === id ? res.client : c)));
    setSecretReveal({
      open: true,
      title: `New Secret for "${res.client.name}"`,
      secret: res.key,
    });
  };

  const handleRevokeClient = async (id: number) => {
    await integrationsApi.revokeApiClient(id);
    setClients((prev) => prev.map((c) => (c.id === id ? { ...c, is_active: false } : c)));
  };

  // Webhook Actions
  const handleCreateWebhook = async (payload: CreateWebhookEndpointPayload) => {
    const res = await integrationsApi.createWebhookEndpoint(payload);
    setIsCreateWebhookOpen(false);
    setEndpoints((prev) => [res.endpoint, ...prev]);
    setSecretReveal({
      open: true,
      title: 'Webhook Signing Secret',
      secret: res.secret,
    });
  };

  const handleRotateWebhookSecret = async (id: number, graceHours: number) => {
    const res = await integrationsApi.rotateWebhookSecret(id, graceHours);
    setEndpoints((prev) => prev.map((ep) => (ep.id === id ? res.endpoint : ep)));
    setSecretReveal({
      open: true,
      title: 'New Webhook Signing Secret',
      secret: res.secret,
    });
  };

  const handleDeleteWebhook = async (id: number) => {
    await integrationsApi.deleteWebhookEndpoint(id);
    setEndpoints((prev) => prev.filter((ep) => ep.id !== id));
  };

  const handleTestPing = async (ep: WebhookEndpointItem) => {
    setPingState({
      open: true,
      targetUrl: ep.target_url,
      loading: true,
      result: null,
    });
    try {
      const pingResult = await integrationsApi.testWebhookEndpoint(ep.id);
      setPingState((prev) => ({ ...prev, loading: false, result: pingResult }));
    } catch (err: unknown) {
      setPingState((prev) => ({
        ...prev,
        loading: false,
        result: {
          success: false,
          error: err instanceof Error ? err.message : 'Server communication error',
        },
      }));
    }
  };

  const handleViewDeliveries = async (ep: WebhookEndpointItem) => {
    setDeliveriesDrawer({
      open: true,
      endpoint: ep,
      deliveries: [],
      loading: true,
    });
    try {
      const res = await integrationsApi.listWebhookDeliveries(ep.id);
      setDeliveriesDrawer((prev) => ({ ...prev, loading: false, deliveries: res.deliveries }));
    } catch {
      setDeliveriesDrawer((prev) => ({ ...prev, loading: false }));
    }
  };

  const handleResendDelivery = async (deliveryId: number) => {
    const res = await integrationsApi.resendWebhookDelivery(deliveryId);
    setDeliveriesDrawer((prev) => ({
      ...prev,
      deliveries: prev.deliveries.map((d) => (d.id === deliveryId ? res : d)),
    }));
  };

  if (isLoading && !settings) {
    return (
      <Container className="py-12 flex justify-center">
        <Spinner className="size-8 text-brand-600" />
      </Container>
    );
  }

  const activeClientsCount = clients.filter((c) => c.is_active).length;
  const activeWebhooksCount = endpoints.filter((ep) => ep.is_active).length;

  return (
    <div className="p-4 sm:p-6 lg:p-8 space-y-6 max-w-7xl mx-auto">
      {/* Header */}
      <div>
        <h1 className="text-xl sm:text-2xl font-bold text-neutral-900">
          Webhooks, API Keys &amp; AI Automation
        </h1>
        <p className="text-xs sm:text-sm text-neutral-500 mt-1">
          Configure scoped API clients, HMAC-signed webhook outbox delivery, and emergency kill switch controls
        </p>
      </div>

      {/* Kill Switch Banner */}
      <KillSwitchBanner
        enabled={settings?.['integrations.enabled'] ?? true}
        onToggle={handleToggleKillSwitch}
        isLoading={isLoading}
      />

      {/* Metric Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <Card className="p-4 bg-white border border-neutral-200">
          <span className="text-xs text-neutral-500 font-medium">Active API Clients</span>
          <div className="text-2xl font-bold text-neutral-900 mt-1 font-mono">
            {formatNumber(activeClientsCount)}
          </div>
          <span className="text-[11px] text-neutral-400 mt-0.5 block">
            out of {formatNumber(clients.length)} configured keys
          </span>
        </Card>

        <Card className="p-4 bg-white border border-neutral-200">
          <span className="text-xs text-neutral-500 font-medium">Active Webhook Endpoints</span>
          <div className="text-2xl font-bold text-neutral-900 mt-1 font-mono">
            {formatNumber(activeWebhooksCount)}
          </div>
          <span className="text-[11px] text-neutral-400 mt-0.5 block">
            HMAC signed with resilient outbox queue
          </span>
        </Card>

        <Card className="p-4 bg-white border border-neutral-200">
          <span className="text-xs text-neutral-500 font-medium">Security Posture</span>
          <div className="text-sm font-bold text-emerald-700 mt-2">
            Scoped Auth + SSRF Guard
          </div>
          <span className="text-[11px] text-neutral-400 mt-0.5 block">
            Anti-DNS-rebinding IP pinning enabled
          </span>
        </Card>
      </div>

      {/* Tab Navigation */}
      <div className="border-b border-neutral-200 flex gap-4">
        <button
          type="button"
          onClick={() => setActiveTab('clients')}
          className={`pb-2.5 text-sm font-semibold border-b-2 transition-colors cursor-pointer ${
            activeTab === 'clients'
              ? 'border-brand-600 text-brand-600'
              : 'border-transparent text-neutral-500 hover:text-neutral-900'
          }`}
        >
          API Clients ({formatNumber(clients.length)})
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('webhooks')}
          className={`pb-2.5 text-sm font-semibold border-b-2 transition-colors cursor-pointer ${
            activeTab === 'webhooks'
              ? 'border-brand-600 text-brand-600'
              : 'border-transparent text-neutral-500 hover:text-neutral-900'
          }`}
        >
          Webhook Endpoints ({formatNumber(endpoints.length)})
        </button>
      </div>

      {/* Tab Content */}
      {activeTab === 'clients' ? (
        <ApiClientsTable
          clients={clients}
          onCreateClick={() => setIsCreateClientOpen(true)}
          onRotateSecret={handleRotateClientSecret}
          onRevoke={handleRevokeClient}
          isLoading={isLoading}
        />
      ) : (
        <WebhookEndpointsTable
          endpoints={endpoints}
          onCreateClick={() => setIsCreateWebhookOpen(true)}
          onTestPing={handleTestPing}
          onViewDeliveries={handleViewDeliveries}
          onRotateSecret={handleRotateWebhookSecret}
          onDelete={handleDeleteWebhook}
          isLoading={isLoading}
        />
      )}

      {/* Modals & Dialogs */}
      <CreateClientDialog
        open={isCreateClientOpen}
        onClose={() => setIsCreateClientOpen(false)}
        onSubmit={handleCreateClient}
      />

      <CreateWebhookDialog
        open={isCreateWebhookOpen}
        onClose={() => setIsCreateWebhookOpen(false)}
        onSubmit={handleCreateWebhook}
      />

      {secretReveal && (
        <SecretRevealDialog
          open={secretReveal.open}
          onClose={() => setSecretReveal(null)}
          title={secretReveal.title}
          secret={secretReveal.secret}
        />
      )}

      <TestPingModal
        open={pingState.open}
        onClose={() => setPingState((p) => ({ ...p, open: false }))}
        result={pingState.result}
        isLoading={pingState.loading}
        targetUrl={pingState.targetUrl}
      />

      <WebhookDeliveriesDrawer
        open={deliveriesDrawer.open}
        onClose={() => setDeliveriesDrawer((d) => ({ ...d, open: false }))}
        endpoint={deliveriesDrawer.endpoint}
        deliveries={deliveriesDrawer.deliveries}
        onResend={handleResendDelivery}
        isLoading={deliveriesDrawer.loading}
      />
    </div>
  );
};

export default AdminIntegrationsPage;

import { useState } from 'react';
import {
  useSearchStatus,
  useUpdateSearchSettings,
  useResetCircuitBreaker,
  useTriggerReindex,
  useTriggerVerify,
  useSearchRuns,
  useSearchSynonyms,
  useCreateSynonym,
  useUpdateSynonym,
  useDeleteSynonym,
  usePreviewSynonym,
  useSearchAnalytics,
} from '@/features/search/queries';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { FormField } from '@/components/ui/FormField';
import { Dialog } from '@/components/ui/Dialog';
import { Badge } from '@/components/ui/Badge';
import { Spinner } from '@/components/ui/Spinner';
import { Seo } from '@/components/common/Seo';
import { formatDate, formatDateTime, formatNumber } from '@/lib/formatters';
import { toastStore } from '@/stores/toastStore';
import type { SearchSynonym } from '@/features/search/types';

export default function AdminSearchPage() {
  const [activeTab, setActiveTab] = useState<'status' | 'synonyms' | 'analytics'>('status');

  // Status & Settings queries
  const { data: statusData, isLoading: isStatusLoading } = useSearchStatus();
  const updateSettingsMutation = useUpdateSearchSettings();
  const resetCircuitBreakerMutation = useResetCircuitBreaker();
  const triggerReindexMutation = useTriggerReindex();
  const triggerVerifyMutation = useTriggerVerify();

  // Runs query
  const { data: runsData, isLoading: isRunsLoading } = useSearchRuns({ per_page: 10 });

  // Synonyms queries
  const [synonymSearch, setSynonymSearch] = useState('');
  const { data: synonymsData, isLoading: isSynonymsLoading } = useSearchSynonyms({ q: synonymSearch || undefined });
  const createSynonymMutation = useCreateSynonym();
  const updateSynonymMutation = useUpdateSynonym();
  const deleteSynonymMutation = useDeleteSynonym();

  // Synonym Modal State
  const [isSynonymModalOpen, setIsSynonymModalOpen] = useState(false);
  const [editingSynonym, setEditingSynonym] = useState<SearchSynonym | null>(null);
  const [synonymTermsInput, setSynonymTermsInput] = useState('');
  const [synonymIsActive, setSynonymIsActive] = useState(true);

  // Synonym Preview Tester State
  const [previewTerm, setPreviewTerm] = useState('');
  const { data: previewData, isFetching: isPreviewFetching } = usePreviewSynonym(previewTerm);

  // Analytics query
  const { data: analyticsData, isLoading: isAnalyticsLoading } = useSearchAnalytics();

  // Handlers
  const handleToggleKillSwitch = async (enabled: boolean) => {
    try {
      await updateSettingsMutation.mutateAsync({ meilisearch_enabled: enabled });
      toastStore.getState().success(`Meilisearch engine ${enabled ? 'enabled' : 'disabled (fell back to database)'}.`);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to update search engine status.';
      toastStore.getState().error(msg);
    }
  };

  const handleResetCircuitBreaker = async () => {
    try {
      await resetCircuitBreakerMutation.mutateAsync();
      toastStore.getState().success('Circuit breaker reset successfully.');
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to reset circuit breaker.';
      toastStore.getState().error(msg);
    }
  };

  const handleReindex = async () => {
    if (!confirm('Are you sure you want to run a full reindex? It builds into a temporary index and performs a zero-downtime swap.')) {
      return;
    }
    try {
      const res = await triggerReindexMutation.mutateAsync();
      toastStore.getState().success(res.message);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to trigger reindex.';
      toastStore.getState().error(msg);
    }
  };

  const handleVerify = async (repair: boolean) => {
    try {
      const res = await triggerVerifyMutation.mutateAsync(repair);
      toastStore.getState().success(res.message);
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to verify index drift.';
      toastStore.getState().error(msg);
    }
  };

  const handleSaveSynonym = async (e: React.FormEvent) => {
    e.preventDefault();
    const terms = synonymTermsInput
      .split(/[,،\n]+/)
      .map((t) => t.trim())
      .filter((t) => t.length > 0);

    if (terms.length < 2) {
      toastStore.getState().error('Enter at least two terms for a synonym group.');
      return;
    }

    try {
      if (editingSynonym) {
        await updateSynonymMutation.mutateAsync({
          id: editingSynonym.id,
          data: { terms, is_active: synonymIsActive },
        });
        toastStore.getState().success('Synonym group updated successfully.');
      } else {
        await createSynonymMutation.mutateAsync({
          terms,
          is_active: synonymIsActive,
        });
        toastStore.getState().success('New synonym group created.');
      }
      setIsSynonymModalOpen(false);
      setEditingSynonym(null);
      setSynonymTermsInput('');
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to save synonym group.';
      toastStore.getState().error(msg);
    }
  };

  const handleDeleteSynonym = async (id: number) => {
    if (!confirm('Are you sure you want to delete this synonym group?')) return;
    try {
      await deleteSynonymMutation.mutateAsync(id);
      toastStore.getState().success('Synonym group deleted.');
    } catch (err: unknown) {
      const msg = err instanceof Error ? err.message : 'Failed to delete synonym group.';
      toastStore.getState().error(msg);
    }
  };

  const openCreateSynonym = () => {
    setEditingSynonym(null);
    setSynonymTermsInput('');
    setSynonymIsActive(true);
    setIsSynonymModalOpen(true);
  };

  const openEditSynonym = (synonym: SearchSynonym) => {
    setEditingSynonym(synonym);
    setSynonymTermsInput(synonym.terms.join(', '));
    setSynonymIsActive(synonym.is_active);
    setIsSynonymModalOpen(true);
  };

  return (
    <div className="space-y-6">
      <Seo title="Search Management (Meilisearch) | Admin Panel" description="Search engine health, synonyms, reindex operations, and query analytics" />

      {/* Header */}
      <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold tracking-tight text-slate-900">Search Management (Meilisearch &amp; Hybrid)</h1>
          <p className="mt-1 text-sm text-slate-500">
            Configure the search engine, outbox sync pipeline, search synonyms, and query analytics
          </p>
        </div>
      </div>

      {/* Tab Navigation */}
      <div className="flex border-b border-slate-200">
        <button
          type="button"
          onClick={() => setActiveTab('status')}
          className={`px-4 py-2.5 text-sm font-medium border-b-2 transition-colors ${
            activeTab === 'status'
              ? 'border-brand-600 text-brand-600'
              : 'border-transparent text-slate-500 hover:text-slate-700'
          }`}
        >
          Index Status &amp; Operations
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('synonyms')}
          className={`px-4 py-2.5 text-sm font-medium border-b-2 transition-colors ${
            activeTab === 'synonyms'
              ? 'border-brand-600 text-brand-600'
              : 'border-transparent text-slate-500 hover:text-slate-700'
          }`}
        >
          Search Synonyms
        </button>
        <button
          type="button"
          onClick={() => setActiveTab('analytics')}
          className={`px-4 py-2.5 text-sm font-medium border-b-2 transition-colors ${
            activeTab === 'analytics'
              ? 'border-brand-600 text-brand-600'
              : 'border-transparent text-slate-500 hover:text-slate-700'
          }`}
        >
          Search Analytics
        </button>
      </div>

      {/* TAB 1: STATUS & OPERATIONS */}
      {activeTab === 'status' && (
        <div className="space-y-6">
          {isStatusLoading ? (
            <div className="flex justify-center py-12">
              <Spinner className="size-8 text-brand-600" />
            </div>
          ) : (
            <>
              {/* Health & Engine State Banner */}
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card className="p-4 space-y-2">
                  <div className="text-xs text-slate-500 font-medium">Meilisearch Server Health</div>
                  <div className="flex items-center gap-2">
                    <Badge variant={statusData?.health === 'available' ? 'success' : 'danger'}>
                      {statusData?.health === 'available' ? 'Healthy (Available)' : 'Unavailable'}
                    </Badge>
                    {statusData?.version && (
                      <span className="text-xs text-slate-400">v{statusData.version}</span>
                    )}
                  </div>
                  {statusData?.error && (
                    <p className="text-xs text-red-600 truncate" title={statusData.error}>
                      {statusData.error}
                    </p>
                  )}
                </Card>

                <Card className="p-4 space-y-2">
                  <div className="text-xs text-slate-500 font-medium">Active Search Engine</div>
                  <div className="flex items-center gap-2">
                    <span className="text-lg font-bold text-slate-900">
                      {statusData?.engine.active === 'meilisearch' ? 'Meilisearch (Primary)' : 'Database (Fallback)'}
                    </span>
                    <Badge variant={statusData?.engine.active === 'meilisearch' ? 'brand' : 'warning'}>
                      {statusData?.engine.active}
                    </Badge>
                  </div>
                  <div className="text-xs text-slate-600">
                    Configured: {statusData?.engine.configured}
                  </div>
                </Card>

                <Card className="p-4 space-y-2">
                  <div className="text-xs text-slate-500 font-medium">Circuit Breaker</div>
                  <div className="flex items-center justify-between">
                    <Badge variant={statusData?.engine.circuit_breaker_open ? 'danger' : 'success'}>
                      {statusData?.engine.circuit_breaker_open ? 'Open (Tripped)' : 'Closed (Normal)'}
                    </Badge>
                    {statusData?.engine.circuit_breaker_open && (
                      <Button
                        size="sm"
                        variant="secondary"
                        onClick={handleResetCircuitBreaker}
                        disabled={resetCircuitBreakerMutation.isPending}
                      >
                        Reset
                      </Button>
                    )}
                  </div>
                  <div className="text-xs text-slate-600">
                    5 consecutive failures open the circuit for 30s.
                  </div>
                </Card>

                <Card className="p-4 space-y-2">
                  <div className="text-xs text-slate-500 font-medium">Kill Switch</div>
                  <div className="flex items-center justify-between">
                    <span className="text-sm font-medium text-slate-700">
                      {statusData?.engine.meilisearch_enabled ? 'Enabled' : 'Disabled (Manual Bypass)'}
                    </span>
                    <Button
                      size="sm"
                      variant={statusData?.engine.meilisearch_enabled ? 'danger' : 'primary'}
                      onClick={() => handleToggleKillSwitch(!statusData?.engine.meilisearch_enabled)}
                      disabled={updateSettingsMutation.isPending}
                    >
                      {statusData?.engine.meilisearch_enabled ? 'Disable' : 'Enable'}
                    </Button>
                  </div>
                  <div className="text-xs text-slate-600">
                    Instantly route queries to the database engine with zero downtime.
                  </div>
                </Card>
              </div>

              {/* Counts & Outbox Status */}
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card className="p-4">
                  <div className="text-xs text-slate-500">Published Products in DB</div>
                  <div className="mt-2 text-2xl font-bold text-slate-900">
                    {formatNumber(statusData?.counts.db_published_products ?? 0)}
                  </div>
                </Card>

                <Card className="p-4">
                  <div className="text-xs text-slate-500">Categories &amp; Brands</div>
                  <div className="mt-2 text-2xl font-bold text-slate-900">
                    {formatNumber(statusData?.counts.db_categories ?? 0)} categories /{' '}
                    {formatNumber(statusData?.counts.db_brands ?? 0)} brands
                  </div>
                </Card>

                <Card className="p-4">
                  <div className="text-xs text-slate-500">Outbox Pending Sync</div>
                  <div className="mt-2 text-2xl font-bold text-slate-900">
                    {formatNumber(statusData?.counts.outbox_pending ?? 0)}
                  </div>
                </Card>

                <Card className="p-4">
                  <div className="text-xs text-slate-500">Parked Outbox Rows (Repeated Errors)</div>
                  <div className="mt-2 text-2xl font-bold text-red-600">
                    {formatNumber(statusData?.counts.outbox_parked ?? 0)}
                  </div>
                </Card>
              </div>

              {/* Actions Card */}
              <Card className="p-6">
                <h2 className="text-base font-semibold text-slate-900 mb-2">Index Maintenance &amp; Rebuilding</h2>
                <p className="text-sm text-slate-500 mb-4">
                  Rebuilding runs asynchronously into a temporary index and performs a zero-downtime atomic swap after validating document counts.
                </p>
                <div className="flex flex-wrap gap-3">
                  <Button
                    onClick={handleReindex}
                    disabled={triggerReindexMutation.isPending}
                    variant="primary"
                  >
                    {triggerReindexMutation.isPending ? 'Reindexing...' : 'Full Reindex (Zero-Downtime Swap)'}
                  </Button>
                  <Button
                    onClick={() => handleVerify(false)}
                    disabled={triggerVerifyMutation.isPending}
                    variant="secondary"
                  >
                    {triggerVerifyMutation.isPending ? 'Verifying...' : 'Verify Drift'}
                  </Button>
                  <Button
                    onClick={() => handleVerify(true)}
                    disabled={triggerVerifyMutation.isPending}
                    variant="secondary"
                  >
                    Verify &amp; Auto-Repair
                  </Button>
                </div>
              </Card>

              {/* Runs Table */}
              <Card className="overflow-hidden">
                <div className="px-6 py-4 border-b border-slate-200">
                  <h2 className="text-base font-semibold text-slate-900">Recent Search Runs</h2>
                </div>
                <div tabIndex={0} aria-label="Recent search runs table" className="overflow-x-auto">
                  <table className="w-full text-start text-sm">
                    <thead className="bg-slate-50 text-slate-600 border-b border-slate-200">
                      <tr>
                        <th className="py-3 px-4 text-start font-medium">ID</th>
                        <th className="py-3 px-4 text-start font-medium">Operation</th>
                        <th className="py-3 px-4 text-start font-medium">Status</th>
                        <th className="py-3 px-4 text-start font-medium">Indexed / Total Docs</th>
                        <th className="py-3 px-4 text-start font-medium">Started At</th>
                        <th className="py-3 px-4 text-start font-medium">Notes / Error</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {isRunsLoading ? (
                        <tr>
                          <td colSpan={6} className="text-center py-8 text-slate-400">
                            Loading...
                          </td>
                        </tr>
                      ) : runsData?.data && runsData.data.length > 0 ? (
                        runsData.data.map((run) => (
                          <tr key={run.id} className="hover:bg-slate-50/50">
                            <td className="py-3 px-4 text-slate-500 font-mono text-xs">{run.id}</td>
                            <td className="py-3 px-4 font-medium text-slate-800">
                              {run.type === 'reindex' ? 'Reindex' : run.type === 'verify' ? 'Verify Drift' : 'Repair'}
                            </td>
                            <td className="py-3 px-4">
                              <Badge
                                variant={
                                  run.status === 'succeeded'
                                    ? 'success'
                                    : run.status === 'failed'
                                    ? 'danger'
                                    : 'neutral'
                                }
                              >
                                {run.status === 'succeeded'
                                  ? 'Succeeded'
                                  : run.status === 'failed'
                                  ? 'Failed'
                                  : run.status === 'running'
                                  ? 'Running'
                                  : run.status}
                              </Badge>
                            </td>
                            <td className="py-3 px-4 text-slate-700">
                              {formatNumber(run.docs_indexed)} of {formatNumber(run.docs_total)}
                            </td>
                            <td className="py-3 px-4 text-xs text-slate-500 font-mono">
                              {run.started_at ? formatDateTime(run.started_at) : '-'}
                            </td>
                            <td className="py-3 px-4 text-xs text-slate-600 max-w-xs truncate" title={run.error || ''}>
                              {run.error ? (
                                <span className="text-red-600">{run.error}</span>
                              ) : (
                                <span className="text-slate-600">OK</span>
                              )}
                            </td>
                          </tr>
                        ))
                      ) : (
                        <tr>
                          <td colSpan={6} className="text-center py-8 text-slate-600">
                            No search runs recorded yet.
                          </td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </div>
              </Card>
            </>
          )}
        </div>
      )}

      {/* TAB 2: SYNONYMS */}
      {activeTab === 'synonyms' && (
        <div className="space-y-6">
          {/* Top Actions & Real-Time Synonym Preview Tester */}
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
            <Card className="p-4 lg:col-span-1 space-y-3">
              <h2 className="text-sm font-bold text-slate-900">Live Synonym Tester</h2>
              <p className="text-xs text-slate-500">
                Enter a term to preview its expanded synonyms in real time:
              </p>
              <Input
                placeholder="e.g. phone, laptop, earbuds..."
                value={previewTerm}
                onChange={(e) => setPreviewTerm(e.target.value)}
              />
              <div className="min-h-12 rounded border border-slate-100 bg-slate-50 p-2">
                {isPreviewFetching ? (
                  <span className="text-xs text-slate-400">Searching...</span>
                ) : previewData?.synonyms && previewData.synonyms.length > 0 ? (
                  <div className="flex flex-wrap gap-1.5">
                    {previewData.synonyms.map((s, i) => (
                      <span key={i} className="inline-flex items-center rounded bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700">
                        {s}
                      </span>
                    ))}
                  </div>
                ) : previewTerm.trim().length >= 2 ? (
                  <span className="text-xs text-slate-400">No synonyms found for this term.</span>
                ) : (
                  <span className="text-xs text-slate-400">Type a keyword...</span>
                )}
              </div>
            </Card>

            <Card className="p-4 lg:col-span-2 flex flex-col justify-between space-y-4">
              <div>
                <h2 className="text-sm font-bold text-slate-900">Synonym Group Management</h2>
                <p className="text-xs text-slate-500 mt-1">
                  Terms grouped together are recognized symmetrically by Meilisearch.
                  Any changes are queued in the Outbox and synced automatically to the index.
                </p>
              </div>
              <div className="flex items-center justify-between gap-3">
                <Input
                  className="max-w-xs"
                  placeholder="Search terms..."
                  value={synonymSearch}
                  onChange={(e) => setSynonymSearch(e.target.value)}
                />
                <Button onClick={openCreateSynonym} variant="primary">
                  + Add Synonym Group
                </Button>
              </div>
            </Card>
          </div>

          {/* Synonyms Table */}
          <Card className="overflow-hidden">
            <div tabIndex={0} aria-label="Search synonyms table" className="overflow-x-auto">
              <table className="w-full text-start text-sm">
                <thead className="bg-slate-50 text-slate-600 border-b border-slate-200">
                  <tr>
                    <th className="py-3 px-4 text-start font-medium w-16">ID</th>
                    <th className="py-3 px-4 text-start font-medium">Synonyms (Group)</th>
                    <th className="py-3 px-4 text-start font-medium w-28">Status</th>
                    <th className="py-3 px-4 text-start font-medium w-36">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {isSynonymsLoading ? (
                    <tr>
                      <td colSpan={4} className="text-center py-8 text-slate-600">
                        Loading...
                      </td>
                    </tr>
                  ) : synonymsData?.data && synonymsData.data.length > 0 ? (
                    synonymsData.data.map((syn) => (
                      <tr key={syn.id} className="hover:bg-slate-50/50">
                        <td className="py-3 px-4 text-slate-500 font-mono text-xs">{syn.id}</td>
                        <td className="py-3 px-4">
                          <div className="flex flex-wrap gap-1.5">
                            {syn.terms.map((term, idx) => (
                              <span
                                key={idx}
                                className="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-xs text-slate-700"
                              >
                                {term}
                              </span>
                            ))}
                          </div>
                        </td>
                        <td className="py-3 px-4">
                          <Badge variant={syn.is_active ? 'success' : 'neutral'}>
                            {syn.is_active ? 'Active' : 'Inactive'}
                          </Badge>
                        </td>
                        <td className="py-3 px-4">
                          <div className="flex items-center gap-2">
                            <Button size="sm" variant="secondary" onClick={() => openEditSynonym(syn)}>
                              Edit
                            </Button>
                            <Button size="sm" variant="danger" onClick={() => handleDeleteSynonym(syn.id)}>
                              Delete
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))
                  ) : (
                    <tr>
                      <td colSpan={4} className="text-center py-8 text-slate-400">
                        No synonym groups found.
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </Card>
        </div>
      )}

      {/* TAB 3: ANALYTICS */}
      {activeTab === 'analytics' && (
        <div className="space-y-6">
          {isAnalyticsLoading ? (
            <div className="flex justify-center py-12">
              <Spinner className="size-8 text-brand-600" />
            </div>
          ) : (
            <>
              {/* Analytics Summary KPI Cards */}
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card className="p-4">
                  <div className="text-xs text-slate-500">Total Searches (Last 30 Days)</div>
                  <div className="mt-2 text-2xl font-bold text-slate-900">
                    {formatNumber(analyticsData?.summary.total_searches_30d ?? 0)}
                  </div>
                </Card>

                <Card className="p-4">
                  <div className="text-xs text-slate-500">Zero-Result Searches</div>
                  <div className="mt-2 text-2xl font-bold text-amber-600">
                    {formatNumber(analyticsData?.summary.total_zero_results_30d ?? 0)}
                  </div>
                </Card>

                <Card className="p-4">
                  <div className="text-xs text-slate-500">Zero-Result Rate</div>
                  <div className="mt-2 text-2xl font-bold text-slate-900">
                    {formatNumber(analyticsData?.summary.zero_results_rate_percent ?? 0)}%
                  </div>
                </Card>

                <Card className="p-4">
                  <div className="text-xs text-slate-500">Unique Search Queries</div>
                  <div className="mt-2 text-2xl font-bold text-brand-600">
                    {formatNumber(analyticsData?.summary.unique_queries_count ?? 0)}
                  </div>
                </Card>
              </div>

              {/* Top Searches vs Zero Results Tables */}
              <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                {/* Top Searches */}
                <Card className="overflow-hidden">
                  <div className="px-6 py-4 border-b border-slate-200 bg-slate-50/50">
                    <h2 className="text-sm font-bold text-slate-900">Top Search Terms (Top 15)</h2>
                  </div>
                  <table className="w-full text-start text-sm">
                    <thead className="bg-slate-50 text-slate-600 border-b border-slate-200">
                      <tr>
                        <th className="py-2.5 px-4 text-start font-medium">Search Query</th>
                        <th className="py-2.5 px-4 text-start font-medium">Count</th>
                        <th className="py-2.5 px-4 text-start font-medium">Last Searched</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {analyticsData?.top_searches && analyticsData.top_searches.length > 0 ? (
                        analyticsData.top_searches.map((item) => (
                          <tr key={item.id} className="hover:bg-slate-50/50">
                            <td className="py-2.5 px-4 font-medium text-slate-800">{item.term}</td>
                            <td className="py-2.5 px-4 text-brand-700 font-semibold font-mono">
                              {formatNumber(item.searches_count)}
                            </td>
                            <td className="py-2.5 px-4 text-xs text-slate-400 font-mono">
                              {item.last_searched_at ? formatDate(item.last_searched_at) : '-'}
                            </td>
                          </tr>
                        ))
                      ) : (
                        <tr>
                          <td colSpan={3} className="text-center py-6 text-slate-400">
                            No data recorded yet.
                          </td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </Card>

                {/* Zero Results Searches */}
                <Card className="overflow-hidden">
                  <div className="px-6 py-4 border-b border-slate-200 bg-amber-50/30">
                    <h2 className="text-sm font-bold text-amber-900">Zero-Result Searches (Catalog Gaps)</h2>
                  </div>
                  <table className="w-full text-start text-sm">
                    <thead className="bg-slate-50 text-slate-600 border-b border-slate-200">
                      <tr>
                        <th className="py-2.5 px-4 text-start font-medium">Search Query</th>
                        <th className="py-2.5 px-4 text-start font-medium">Zero-Result Count</th>
                        <th className="py-2.5 px-4 text-start font-medium">Last Searched</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {analyticsData?.zero_results && analyticsData.zero_results.length > 0 ? (
                        analyticsData.zero_results.map((item) => (
                          <tr key={item.id} className="hover:bg-slate-50/50">
                            <td className="py-2.5 px-4 font-medium text-slate-800">{item.term}</td>
                            <td className="py-2.5 px-4 text-amber-600 font-semibold font-mono">
                              {formatNumber(item.zero_results_count)}
                            </td>
                            <td className="py-2.5 px-4 text-xs text-slate-400 font-mono">
                              {item.last_searched_at ? formatDate(item.last_searched_at) : '-'}
                            </td>
                          </tr>
                        ))
                      ) : (
                        <tr>
                          <td colSpan={3} className="text-center py-6 text-slate-400">
                            No zero-result searches recorded.
                          </td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </Card>
              </div>
            </>
          )}
        </div>
      )}

      {/* Synonym Add/Edit Dialog */}
      <Dialog
        open={isSynonymModalOpen}
        onClose={() => setIsSynonymModalOpen(false)}
        title={editingSynonym ? 'Edit Synonym Group' : 'New Synonym Group'}
      >
        <form onSubmit={handleSaveSynonym} className="space-y-4">
          <FormField
            label="Equivalent Terms (comma-separated)"
            hint="Enter at least 2 equivalent terms. Example: phone, smartphone, mobile"
          >
            <Input
              value={synonymTermsInput}
              onChange={(e) => setSynonymTermsInput(e.target.value)}
              placeholder="e.g. phone, smartphone, mobile"
              required
            />
          </FormField>

          <label className="flex items-center gap-2 cursor-pointer pt-2">
            <input
              type="checkbox"
              checked={synonymIsActive}
              onChange={(e) => setSynonymIsActive(e.target.checked)}
              className="rounded border-slate-300 text-brand-600 focus:ring-brand-500 size-4"
            />
            <span className="text-sm text-slate-700">Enable this synonym group</span>
          </label>

          <div className="flex justify-end gap-2 pt-4 border-t border-slate-100">
            <Button type="button" variant="secondary" onClick={() => setIsSynonymModalOpen(false)}>
              Cancel
            </Button>
            <Button
              type="submit"
              variant="primary"
              disabled={createSynonymMutation.isPending || updateSynonymMutation.isPending}
            >
              {editingSynonym ? 'Save Changes' : 'Add Group'}
            </Button>
          </div>
        </form>
      </Dialog>
    </div>
  );
}

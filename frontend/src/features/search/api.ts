import { http, requestWithCsrf } from '@/lib/http';
import type {
  Suggestions,
  PopularTerm,
  SearchHistoryEntry,
  SearchStatusData,
  SearchRun,
  SearchSynonym,
  SearchAnalyticsData,
} from './types';
import type { ApiResponse } from '@/types/api';

/**
 * The search feature's API surface.
 */
export const searchApi = {
  // Storefront endpoints
  suggestions: (term: string) =>
    http
      .get<ApiResponse<Suggestions>>('/search/suggestions', { params: { q: term } })
      .then((res) => res.data),

  popular: () =>
    http.get<ApiResponse<PopularTerm[]>>('/search/popular').then((res) => res.data),

  history: () =>
    http.get<ApiResponse<SearchHistoryEntry[]>>('/search/history').then((res) => res.data),

  deleteHistoryEntry: (id: number) =>
    http.delete(`/search/history/${id}`).then(() => undefined),

  clearHistory: () => http.delete('/search/history').then(() => undefined),

  // Status & Settings
  getStatus: () =>
    http.get<{ data: SearchStatusData }>('/admin/search/status').then((res) => res.data.data),

  updateSettings: (data: { meilisearch_enabled: boolean }) =>
    requestWithCsrf<{ data: { meilisearch_enabled: boolean; message: string } }>({
      method: 'PUT',
      url: '/admin/search/settings',
      data,
    }).then((res) => res.data.data),

  resetCircuitBreaker: () =>
    requestWithCsrf<{ data: { circuit_breaker_open: boolean; message: string } }>({
      method: 'POST',
      url: '/admin/search/circuit-breaker/reset',
    }).then((res) => res.data.data),

  // Operations
  triggerReindex: () =>
    requestWithCsrf<{ data: { exit_code: number; run: SearchRun | null; message: string } }>({
      method: 'POST',
      url: '/admin/search/reindex',
    }).then((res) => res.data.data),

  triggerVerify: (repair = false) =>
    requestWithCsrf<{ data: { exit_code: number; run: SearchRun | null; message: string } }>({
      method: 'POST',
      url: '/admin/search/verify',
      data: { repair },
    }).then((res) => res.data.data),

  getRuns: (params?: { page?: number; per_page?: number }) =>
    http
      .get<{ data: SearchRun[]; meta: { current_page: number; last_page: number; total: number } }>(
        '/admin/search/runs',
        { params }
      )
      .then((res) => res.data),

  // Synonyms
  getSynonyms: (params?: { q?: string; is_active?: boolean; page?: number; per_page?: number }) =>
    http
      .get<{ data: SearchSynonym[]; meta: { current_page: number; last_page: number; total: number } }>(
        '/admin/search/synonyms',
        { params }
      )
      .then((res) => res.data),

  createSynonym: (data: { terms: string[]; is_active?: boolean }) =>
    requestWithCsrf<{ data: SearchSynonym }>({
      method: 'POST',
      url: '/admin/search/synonyms',
      data,
    }).then((res) => res.data.data),

  updateSynonym: (id: number, data: { terms?: string[]; is_active?: boolean }) =>
    requestWithCsrf<{ data: SearchSynonym }>({
      method: 'PUT',
      url: `/admin/search/synonyms/${id}`,
      data,
    }).then((res) => res.data.data),

  deleteSynonym: (id: number) =>
    requestWithCsrf<{ data: { id: number; deleted: boolean } }>({
      method: 'DELETE',
      url: `/admin/search/synonyms/${id}`,
    }).then((res) => res.data.data),

  previewSynonym: (term: string) =>
    http
      .get<{ data: { term: string; synonyms: string[] } }>('/admin/search/synonyms/preview', {
        params: { term },
      })
      .then((res) => res.data.data),

  // Analytics
  getAnalytics: () =>
    http.get<{ data: SearchAnalyticsData }>('/admin/search/analytics').then((res) => res.data.data),
};

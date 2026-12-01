import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { searchApi } from './api';
import type { Suggestions, PopularTerm, SearchHistoryEntry } from './types';
import type { ApiResponse } from '@/types/api';
import { ApiError } from '@/lib/http';

export const searchKeys = {
  all: ['search'] as const,
  suggestions: (term: string) => [...searchKeys.all, 'suggestions', term] as const,
  popular: () => [...searchKeys.all, 'popular'] as const,
  history: () => [...searchKeys.all, 'history'] as const,
  status: ['admin', 'search', 'status'] as const,
  runs: (params?: Record<string, unknown>) => ['admin', 'search', 'runs', params] as const,
  synonyms: (params?: Record<string, unknown>) => ['admin', 'search', 'synonyms', params] as const,
  preview: (term: string) => ['admin', 'search', 'preview', term] as const,
  analytics: ['admin', 'search', 'analytics'] as const,
};

/**
 * The autocomplete for a term.
 */
export function useSearchSuggestions(term: string, enabled = true) {
  return useQuery<ApiResponse<Suggestions>, ApiError>({
    queryKey: searchKeys.suggestions(term),
    queryFn: () => searchApi.suggestions(term),
    enabled: enabled && term.length >= 2,
    placeholderData: (previousData) => previousData,
  });
}

/**
 * The storewide popular terms.
 */
export function usePopularSearches(enabled = true) {
  return useQuery<ApiResponse<PopularTerm[]>, ApiError>({
    queryKey: searchKeys.popular(),
    queryFn: searchApi.popular,
    enabled,
    staleTime: 10 * 60_000,
  });
}

/**
 * The signed-in user's recent searches.
 */
export function useSearchHistory() {
  return useQuery<ApiResponse<SearchHistoryEntry[]>, ApiError>({
    queryKey: searchKeys.history(),
    queryFn: searchApi.history,
  });
}

// Admin hooks
export function useSearchStatus() {
  return useQuery({
    queryKey: searchKeys.status,
    queryFn: searchApi.getStatus,
    refetchInterval: 15_000,
  });
}

export function useUpdateSearchSettings() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: searchApi.updateSettings,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: searchKeys.status });
    },
  });
}

export function useResetCircuitBreaker() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: searchApi.resetCircuitBreaker,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: searchKeys.status });
    },
  });
}

export function useTriggerReindex() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: searchApi.triggerReindex,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: searchKeys.status });
      queryClient.invalidateQueries({ queryKey: ['admin', 'search', 'runs'] });
    },
  });
}

export function useTriggerVerify() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (repair?: boolean) => searchApi.triggerVerify(repair),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: searchKeys.status });
      queryClient.invalidateQueries({ queryKey: ['admin', 'search', 'runs'] });
    },
  });
}

export function useSearchRuns(params?: { page?: number; per_page?: number }) {
  return useQuery({
    queryKey: searchKeys.runs(params),
    queryFn: () => searchApi.getRuns(params),
  });
}

export function useSearchSynonyms(params?: { q?: string; is_active?: boolean; page?: number; per_page?: number }) {
  return useQuery({
    queryKey: searchKeys.synonyms(params),
    queryFn: () => searchApi.getSynonyms(params),
  });
}

export function useCreateSynonym() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: searchApi.createSynonym,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'search', 'synonyms'] });
    },
  });
}

export function useUpdateSynonym() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, data }: { id: number; data: { terms?: string[]; is_active?: boolean } }) =>
      searchApi.updateSynonym(id, data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'search', 'synonyms'] });
    },
  });
}

export function useDeleteSynonym() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => searchApi.deleteSynonym(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'search', 'synonyms'] });
    },
  });
}

export function usePreviewSynonym(term: string) {
  return useQuery({
    queryKey: searchKeys.preview(term),
    queryFn: () => searchApi.previewSynonym(term),
    enabled: term.trim().length >= 2,
  });
}

export function useSearchAnalytics() {
  return useQuery({
    queryKey: searchKeys.analytics,
    queryFn: searchApi.getAnalytics,
  });
}

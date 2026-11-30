import { MutationCache, QueryClient } from '@tanstack/react-query';
import { ApiError } from './http';
import { toastStore } from '@/stores/toastStore';

/**
 * The TanStack Query client — server state only.
 *
 * What lives here and nowhere else: every GET the API answers — the current
 * user, product lists, search results, filters. Client state (open modals,
 * the mobile drawer) lives in Zustand; API data never touches it.
 *
 * The defaults below are deliberately conservative:
 *
 *   staleTime      60s of "fresh enough" — a catalogue list that just loaded
 *                  is not re-fetched the moment a component mounts.
 *   gcTime         5min of cache retention — a page navigated away from is
 *                  still warm if the user goes back.
 *   retry          network errors and 5xx only, twice at most. A 4xx is a
 *                  mistake the client made; retrying it changes nothing.
 *   refetchOnWindowFocus
 *                  off — a catalogue that just loaded is still valid.
 *
 * The MutationCache's global onError shows an English toast for every failed
 * write except 422 — a validation error is a form concern, not a toast's.
 */
export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 2 * 60_000,
      gcTime: 10 * 60_000,
      refetchOnWindowFocus: false,
      retry: (failureCount, error) => {
        if (failureCount >= 2) return false;
        if (error instanceof ApiError) {
          // 4xx is the client's own mistake — do not retry it.
          return error.status >= 500 || error.status === 0;
        }
        return true;
      },
    },
    mutations: {
      retry: false,
    },
  },
  mutationCache: new MutationCache({
    onError: (error, _variables, _context, mutation) => {
      // Per-mutation opt-out — a form that wants to own its 422 can pass
      // meta: { skipGlobalErrorToast: true } rather than fighting the global.
      if (mutation.options.meta?.skipGlobalErrorToast) return;

      if (error instanceof ApiError && error.status === 422) {
        return; // Field errors belong to the form, not the toast.
      }

      toastStore.getState().error(error instanceof Error ? error.message : 'An unexpected error occurred.');
    },
  }),
});

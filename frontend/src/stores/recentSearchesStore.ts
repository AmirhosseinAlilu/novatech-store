import { create } from 'zustand';
import { persist } from 'zustand/middleware';

/**
 * A guest's recent searches — the store a signed-out user gets instead of
 * the API's per-user history.
 *
 * Persisted in localStorage because a guest's history is theirs alone and
 * survives the session; an authenticated user's history lives on the API
 * instead. Max 10 entries, deduped, newest first — the same shape the API
 * answers so the UI does not care which backend served it.
 */
interface RecentSearchesState {
  terms: string[];
  add: (term: string) => void;
  remove: (term: string) => void;
  clear: () => void;
}

const MAX_ENTRIES = 10;

export const useRecentSearchesStore = create<RecentSearchesState>()(
  persist(
    (set) => ({
      terms: [],

      add: (term) =>
        set((state) => {
          const trimmed = term.trim();
          if (!trimmed) {
            return { terms: state.terms };
          }
          const next = [trimmed, ...state.terms.filter((t) => t !== trimmed)];
          return { terms: next.slice(0, MAX_ENTRIES) };
        }),

      remove: (term) =>
        set((state) => ({ terms: state.terms.filter((t) => t !== term) })),

      clear: () => set({ terms: [] }),
    }),
    { name: 'shop-recent-searches' },
  ),
);

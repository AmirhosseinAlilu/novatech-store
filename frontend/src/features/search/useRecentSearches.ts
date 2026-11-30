import { useMemo } from 'react';
import { useCurrentUser } from '@/features/auth/queries';
import { useRecentSearchesStore } from '@/stores/recentSearchesStore';

/**
 * The recent-searches surface — the terms the box should show when the
 * customer has not typed yet.
 *
 * Two backends, one shape: a signed-in user's history comes from the API's
 * `search/history` endpoint and a guest's from a persisted store. The caller
 * does not care which — the hook answers the same `{term, id?, onRemove?}`
 * either way so the suggestion list renders identically.
 */
export function useRecentSearches() {
  const { data: user } = useCurrentUser();
  const guest = useRecentSearchesStore();

  const items = useMemo(() => {
    if (user) {
      return null;
    }
    return guest.terms.map((term) => ({ term, onRemove: () => guest.remove(term) }));
  }, [user, guest]);

  const add = (term: string) => {
    if (!user) {
      guest.add(term);
    }
  };

  const clear = () => {
    if (!user) {
      guest.clear();
    }
  };

  return { items, add, clear, isGuest: !user };
}

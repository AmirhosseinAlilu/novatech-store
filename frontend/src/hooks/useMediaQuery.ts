import { useEffect, useState } from 'react';

/**
 * A reactive media query.
 *
 * `useMediaQuery('(max-width: 768px)')` returns true/false and re-renders the
 * component when the answer changes, so a header can swap its mobile drawer
 * for a desktop menu without a page reload. The query string is whatever
 * `window.matchMedia` understands.
 */
export function useMediaQuery(query: string): boolean {
  const [matches, setMatches] = useState(() => {
    if (typeof window === 'undefined') return false;
    return window.matchMedia(query).matches;
  });

  useEffect(() => {
    if (typeof window === 'undefined') return;

    const media = window.matchMedia(query);
    const onChange = (event: MediaQueryListEvent) => setMatches(event.matches);

    setMatches(media.matches);
    media.addEventListener('change', onChange);

    return () => media.removeEventListener('change', onChange);
  }, [query]);

  return matches;
}

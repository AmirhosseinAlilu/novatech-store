import { useEffect, useState } from 'react';

/**
 * Wait for the user to stop typing.
 *
 * A search box that fires a request on every keystroke is a request flood;
 * this hook returns the value only after `delay` ms of silence, so the API
 * sees one request per pause rather than one per character.
 *
 * The delay is how long the user has to be quiet before the value is
 * considered "settled" — 300ms is the industry standard for a search box.
 */
export function useDebouncedValue<T>(value: T, delay = 300): T {
  const [debounced, setDebounced] = useState(value);

  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), delay);
    return () => clearTimeout(timer);
  }, [value, delay]);

  return debounced;
}

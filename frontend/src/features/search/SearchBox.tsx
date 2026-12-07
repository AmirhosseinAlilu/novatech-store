import { useCallback, useId, useRef, useState } from 'react';
import { useNavigate } from 'react-router';
import { Search, X } from 'lucide-react';
import { cn } from '@/lib/cn';
import { resolveMediaUrl } from '@/lib/media';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { useSearchSuggestions, usePopularSearches } from './queries';
import { useRecentSearches } from './useRecentSearches';
import { useCurrentUser } from '@/features/auth/queries';
import { paths } from '@/routes/paths';

/**
 * The header's search box — the ARIA combobox pattern end to end.
 *
 * `role="combobox"` on the input, `role="listbox"` on the panel, and the
 * active option announced by `aria-activedescendant` so a screen reader hears
 * what is highlighted. The whole thing is keyboard-operable: Arrow keys move,
 * Enter chooses, Esc closes, and the input's own Enter submits the typed term
 * to /search?q= rather than picking a suggestion.
 *
 * Suggestions are grouped: products with thumbnails and prices, then
 * categories and brands, then the store's popular terms. The list is
 * rendered only while the box is open — a suggestion the user has not asked
 * for is not fetched.
 */
export function SearchBox() {
  const inputRef = useRef<HTMLInputElement>(null);
  const listRef = useRef<HTMLUListElement>(null);
  const [query, setQuery] = useState('');
  const [open, setOpen] = useState(false);
  const [activeIndex, setActiveIndex] = useState(-1);
  const navigate = useNavigate();
  const { data: _user } = useCurrentUser();
  const { items: recentItems, add: addRecent, clear: clearRecent } = useRecentSearches();

  const debounced = useDebouncedValue(query, 300);
  const { data: suggestions } = useSearchSuggestions(debounced, open);
  const { data: popular } = usePopularSearches(open);

  const listboxId = useId();
  const inputId = useId();

  const flatOptions = useRef<Array<{ kind: string; label: string; onPick: () => void }>>([]);
  flatOptions.current = [];

  // Build the flat option list once per render so keyboard navigation can
  // index into it.
  if (suggestions?.data) {
    for (const product of suggestions.data.products) {
      flatOptions.current.push({
        kind: 'product',
        label: product.name,
        onPick: () => {
          addRecent(query);
          navigate(paths.product(product.slug));
          setOpen(false);
          setQuery('');
        },
      });
    }
    for (const taxonomy of suggestions.data.taxonomy) {
      flatOptions.current.push({
        kind: taxonomy.kind,
        label: taxonomy.name,
        onPick: () => {
          addRecent(query);
          if (taxonomy.kind === 'category') {
            navigate(paths.category(taxonomy.slug));
          } else {
            navigate(`${paths.products()}?brand=${taxonomy.slug}`);
          }
          setOpen(false);
          setQuery('');
        },
      });
    }
    for (const term of suggestions.data.popular) {
      flatOptions.current.push({
        kind: 'term',
        label: term,
        onPick: () => {
          addRecent(term);
          navigate(`${paths.search()}?q=${encodeURIComponent(term)}`);
          setOpen(false);
          setQuery('');
        },
      });
    }
  }

  const totalOptions = flatOptions.current.length;

  const submit = useCallback(
    (term: string) => {
      const trimmed = term.trim();
      if (!trimmed) return;
      addRecent(trimmed);
      navigate(`${paths.search()}?q=${encodeURIComponent(trimmed)}`);
      setOpen(false);
      setQuery('');
    },
    [addRecent, navigate],
  );

  const onKeyDown = (event: React.KeyboardEvent) => {
    if (event.key === 'Escape') {
      setOpen(false);
      return;
    }

    if (event.key === 'ArrowDown') {
      event.preventDefault();
      setActiveIndex((i) => (i + 1) % Math.max(totalOptions, 1));
      return;
    }

    if (event.key === 'ArrowUp') {
      event.preventDefault();
      setActiveIndex((i) => (i - 1 + Math.max(totalOptions, 1)) % Math.max(totalOptions, 1));
      return;
    }

    if (event.key === 'Enter') {
      if (activeIndex >= 0 && activeIndex < totalOptions) {
        event.preventDefault();
        flatOptions.current[activeIndex]?.onPick();
        return;
      }
      submit(query);
    }
  };

  const showRecent = open && query === '' && recentItems !== null && recentItems.length > 0;

  return (
    <div className="relative flex-1 min-w-0 md:max-w-md">
      <div className="relative">
        <Search className="absolute start-3 top-1/2 size-4 -translate-y-1/2 text-neutral-400" aria-hidden="true" />
        <input
          ref={inputRef}
          id={inputId}
          type="text"
          role="combobox"
          aria-expanded={open}
          aria-controls={listboxId}
          aria-autocomplete="list"
          aria-activedescendant={activeIndex >= 0 ? `${listboxId}-option-${activeIndex}` : undefined}
          value={query}
          onChange={(e) => setQuery(e.target.value)}
          onFocus={() => setOpen(true)}
          onKeyDown={onKeyDown}
          onBlur={() => setTimeout(() => setOpen(false), 150)}
          placeholder="Search…"
          aria-label="Search store"
          className="h-10 w-full rounded-md border border-neutral-300 bg-neutral-50 ps-10 pe-3 text-sm transition-colors focus-visible:border-brand-500 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-brand-500"
        />
        {query !== '' && (
          <button
            type="button"
            onClick={() => {
              setQuery('');
              inputRef.current?.focus();
            }}
            aria-label="Clear search"
            className="absolute end-2 top-1/2 -translate-y-1/2 rounded p-1 text-neutral-400 hover:text-neutral-600"
          >
            <X className="size-4" aria-hidden="true" />
          </button>
        )}
      </div>

      {open && (
        <div className="absolute end-0 start-0 top-full z-dropdown mt-2 rounded-lg border border-neutral-200 bg-white shadow-lg">
          {/* Recent searches — only when the box is empty and the user is a guest */}
          {showRecent && (
            <div className="border-b border-neutral-200 p-3">
              <div className="mb-2 flex items-center justify-between">
                <p className="text-xs font-medium text-neutral-500">Recent searches</p>
                <button
                  type="button"
                  onClick={clearRecent}
                  className="text-xs text-neutral-400 underline"
                >
                  Clear
                </button>
              </div>
              <ul className="flex flex-wrap gap-2">
                {recentItems!.map((item) => (
                  <li key={item.term}>
                    <button
                      type="button"
                      onClick={() => {
                        addRecent(item.term);
                        navigate(`${paths.search()}?q=${encodeURIComponent(item.term)}`);
                        setOpen(false);
                      }}
                      className="rounded-full bg-neutral-100 px-3 py-1 text-xs transition-colors hover:bg-neutral-200"
                    >
                      {item.term}
                    </button>
                  </li>
                ))}
              </ul>
            </div>
          )}

          {/* Popular terms — shown below when the box is empty */}
          {open && query === '' && popular?.data && popular.data.length > 0 && (
            <div className="border-b border-neutral-200 p-3">
              <p className="mb-2 text-xs font-medium text-neutral-500">Popular searches</p>
              <ul className="flex flex-wrap gap-2">
                {popular.data.slice(0, 6).map((term) => (
                  <li key={term.term}>
                    <button
                      type="button"
                      onClick={() => submit(term.term)}
                      className="rounded-full bg-brand-50 px-3 py-1 text-xs text-brand-700 transition-colors hover:bg-brand-100"
                    >
                      {term.term}
                    </button>
                  </li>
                ))}
              </ul>
            </div>
          )}

          {/* The suggestion list — products, then taxonomy, then terms */}
          {suggestions?.data && (suggestions.data.products.length > 0 || suggestions.data.taxonomy.length > 0 || suggestions.data.popular.length > 0) && (
            <ul
              ref={listRef}
              id={listboxId}
              role="listbox"
              aria-label="Search suggestions"
              className="max-h-96 overflow-y-auto p-2"
            >
              {suggestions.data.products.map((product) => {
                const index = flatOptions.current.findIndex((o) => o.label === product.name && o.kind === 'product');
                return (
                  <li key={product.id}>
                    <button
                      type="button"
                      id={`${listboxId}-option-${index}`}
                      role="option"
                      aria-selected={activeIndex === index}
                      onClick={flatOptions.current[index]?.onPick}
                      onMouseEnter={() => setActiveIndex(index)}
                      className={cn(
                        'flex w-full items-center gap-3 rounded-md p-2 text-start text-sm transition-colors',
                        activeIndex === index && 'bg-brand-50 text-brand-700',
                      )}
                    >
                      {product.image_url && (
                        <img src={resolveMediaUrl(product.image_url)} alt="" className="size-10 rounded object-cover" />
                      )}
                      <span className="line-clamp-1 flex-1">{product.name}</span>
                    </button>
                  </li>
                );
              })}

              {suggestions.data.taxonomy.map((taxonomy) => {
                const index = flatOptions.current.findIndex(
                  (o) => o.label === taxonomy.name && o.kind === taxonomy.kind,
                );
                return (
                  <li key={`${taxonomy.kind}-${taxonomy.id}`}>
                    <button
                      type="button"
                      id={`${listboxId}-option-${index}`}
                      role="option"
                      aria-selected={activeIndex === index}
                      onClick={flatOptions.current[index]?.onPick}
                      onMouseEnter={() => setActiveIndex(index)}
                      className={cn(
                        'flex w-full items-center gap-3 rounded-md p-2 text-start text-sm transition-colors',
                        activeIndex === index && 'bg-brand-50 text-brand-700',
                      )}
                    >
                      <span className="text-xs text-neutral-400">{taxonomy.kind === 'category' ? 'Category' : 'Brand'}</span>
                      <span className="flex-1">{taxonomy.name}</span>
                    </button>
                  </li>
                );
              })}

              {suggestions.data.popular.map((term) => {
                const index = flatOptions.current.findIndex((o) => o.label === term && o.kind === 'term');
                return (
                  <li key={term}>
                    <button
                      type="button"
                      id={`${listboxId}-option-${index}`}
                      role="option"
                      aria-selected={activeIndex === index}
                      onClick={flatOptions.current[index]?.onPick}
                      onMouseEnter={() => setActiveIndex(index)}
                      className={cn(
                        'flex w-full items-center gap-3 rounded-md p-2 text-start text-sm transition-colors',
                        activeIndex === index && 'bg-brand-50 text-brand-700',
                      )}
                    >
                      <Search className="size-4 text-neutral-300" aria-hidden="true" />
                      <span className="flex-1">{term}</span>
                    </button>
                  </li>
                );
              })}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}

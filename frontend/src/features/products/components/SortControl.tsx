import { cn } from '@/lib/cn';

/**
 * Product listing sort selector — segmented buttons on desktop, native select on mobile.
 */
const OPTIONS: Array<{ value: string; label: string }> = [
  { value: 'newest', label: 'Newest' },
  { value: 'price_asc', label: 'Price: Low to High' },
  { value: 'price_desc', label: 'Price: High to Low' },
  { value: 'popular', label: 'Best Selling' },
  { value: 'best_rated', label: 'Top Rated' },
  { value: 'biggest_discount', label: 'Biggest Savings' },
];

const SEARCH_OPTIONS: Array<{ value: string; label: string }> = [
  { value: 'relevance', label: 'Most Relevant' },
  ...OPTIONS,
];

interface Props {
  value: string;
  onChange: (sort: string) => void;
  scope: 'listing' | 'category' | 'search';
}

export function SortControl({ value, onChange, scope }: Props) {
  const options = scope === 'search' ? SEARCH_OPTIONS : OPTIONS;

  return (
    <div className="flex items-center gap-2">
      <span className="hidden text-sm text-neutral-500 sm:inline">Sort by:</span>
      <div className="hidden overflow-hidden rounded-md border border-neutral-300 sm:flex" role="radiogroup" aria-label="Sort by">
        {options.map((option) => (
          <button
            key={option.value}
            type="button"
            role="radio"
            aria-checked={value === option.value}
            onClick={() => onChange(option.value)}
            className={cn(
              'px-3 py-1.5 text-xs font-medium transition-colors',
              value === option.value
                ? 'bg-brand-600 text-white'
                : 'bg-white text-neutral-700 hover:bg-neutral-50',
            )}
          >
            {option.label}
          </button>
        ))}
      </div>

      {/* Native select on mobile — the sheet's own control */}
      <label className="sm:hidden">
        <span className="sr-only">Sort by</span>
        <select
          value={value}
          onChange={(e) => onChange(e.target.value)}
          className="h-9 rounded-md border border-neutral-300 bg-white px-3 text-sm"
        >
          {options.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </select>
      </label>
    </div>
  );
}

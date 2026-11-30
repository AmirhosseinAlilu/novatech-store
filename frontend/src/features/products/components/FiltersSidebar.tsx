import { useState } from 'react';
import { ChevronDown, ChevronUp } from 'lucide-react';
import { cn } from '@/lib/cn';
import type { ProductFilters } from '../useProductFilters';
import type { ProductFacets } from '../types';
import { Input } from '@/components/ui/Input';
import { Skeleton } from '@/components/ui/Skeleton';
import { formatPrice, toLatinDigits } from '@/lib/formatters';

/**
 * The filters sidebar — the desktop's filter panel.
 *
 * Every section is built from the facets API's own shape, not hardcoded:
 * a price range, brands with counts, dynamic attributes rendered by their
 * `filter_type`, and the stock/rating toggles. The panel's data is the same
 * filters the grid runs — a count shown beside a checkbox is the number
 * checking it would add to the result.
 *
 * `filter_type` is how the backend says a facet should be drawn:
 *   checkbox → a row of checkboxes
 *   color    → a grid of colour swatches
 *   range    → a numeric slider (not yet rendered — no range attribute exists)
 *
 * A facet with zero values is hidden rather than shown empty.
 */

interface Props {
  facets: ProductFacets | undefined;
  filters: ProductFilters;
  onFilterChange: (key: string, value: string | number | null) => void;
  onAttrToggle: (axis: string, value: string) => void;
  isLoading?: boolean;
}

const RATING_LABELS: Record<number, string> = {
  1: '1 Star & Up',
  2: '2 Stars & Up',
  3: '3 Stars & Up',
  4: '4 Stars & Up',
  5: '5 Stars Only',
};

function parseDollarInputToCents(raw: string): string | null {
  const digits = toLatinDigits(raw).replace(/[^\d]/g, '');
  if (!digits) return null;
  return String(Number.parseInt(digits, 10) * 100);
}

export function FiltersSidebar({ facets, filters, onFilterChange, onAttrToggle, isLoading = false }: Props) {
  if (isLoading) {
    return (
      <div className="flex flex-col gap-4">
        {Array.from({ length: 4 }, (_, i) => (
          <Skeleton key={i} className="h-24 w-full" />
        ))}
      </div>
    );
  }

  if (!facets) {
    return null;
  }

  return (
    <div className="flex flex-col gap-6">
      {/* Price range */}
      <FilterSection title="Price (USD)">
        <div className="flex flex-col gap-3">
          <div className="grid grid-cols-2 gap-2">
            <Input
              type="text"
              inputMode="numeric"
              placeholder="Min $"
              value={filters.price_min != null ? String(Math.round(filters.price_min / 100)) : ''}
              onChange={(e) => onFilterChange('price_min', parseDollarInputToCents(e.target.value))}
              aria-label="Minimum price (USD)"
            />
            <Input
              type="text"
              inputMode="numeric"
              placeholder="Max $"
              value={filters.price_max != null ? String(Math.round(filters.price_max / 100)) : ''}
              onChange={(e) => onFilterChange('price_max', parseDollarInputToCents(e.target.value))}
              aria-label="Maximum price (USD)"
            />
          </div>
          {facets.price.min_cents !== null && facets.price.max_cents !== null && (
            <p className="text-xs text-neutral-500">
              {formatPrice(facets.price.min_cents)} – {formatPrice(facets.price.max_cents)}
            </p>
          )}
        </div>
      </FilterSection>

      {/* Availability */}
      <FilterSection title="Availability">
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={filters.in_stock === true}
            onChange={(e) => onFilterChange('in_stock', e.target.checked ? '1' : null)}
            className="size-4 rounded border-neutral-300 text-brand-600"
          />
          In stock only
          <span className="text-neutral-400">({facets.in_stock})</span>
        </label>
      </FilterSection>

      {/* Brands */}
      {facets.brands.length > 0 && (
        <FilterSection title="Brand" defaultOpen>
          <BrandList
            brands={facets.brands}
            selected={filters.brand?.split(',') ?? []}
            onChange={(slugs) => onFilterChange('brand', slugs.length > 0 ? slugs.join(',') : null)}
          />
        </FilterSection>
      )}

      {/* Rating */}
      <FilterSection title="Customer Rating">
        <div className="flex flex-col gap-2">
          {facets.rating.map((bucket) => (
            <label key={bucket.stars} className="flex items-center gap-2 text-sm">
              <input
                type="radio"
                name="min_rating"
                checked={filters.min_rating === bucket.stars}
                onChange={() => onFilterChange('min_rating', bucket.stars)}
                className="size-4 border-neutral-300 text-brand-600"
              />
              {RATING_LABELS[bucket.stars]}
              <span className="text-neutral-400">({bucket.count})</span>
            </label>
          ))}
          {filters.min_rating != null && (
            <button
              type="button"
              onClick={() => onFilterChange('min_rating', null)}
              className="mt-1 text-xs text-neutral-500 underline"
            >
              Clear rating filter
            </button>
          )}
        </div>
      </FilterSection>

      {/* Dynamic attributes */}
      {facets.attributes.map((attribute) => (
        <FilterSection key={attribute.slug} title={attribute.name} defaultOpen>
          {attribute.type === 'color' ? (
            <ColorValues
              values={attribute.values}
              selected={filters.attr[attribute.slug] ?? []}
              onToggle={(slug) => onAttrToggle(attribute.slug, slug)}
            />
          ) : (
            <AttributeValues
              values={attribute.values}
              selected={filters.attr[attribute.slug] ?? []}
              onToggle={(slug) => onAttrToggle(attribute.slug, slug)}
            />
          )}
        </FilterSection>
      ))}
    </div>
  );
}

/**
 * A collapsible filter group.
 */
function FilterSection({
  title,
  children,
  defaultOpen = false,
}: {
  title: string;
  children: React.ReactNode;
  defaultOpen?: boolean;
}) {
  const [open, setOpen] = useState(defaultOpen);

  return (
    <div className="rounded-lg border border-neutral-200 bg-white">
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        aria-expanded={open}
        className="flex w-full items-center justify-between px-4 py-3 text-sm font-medium"
      >
        {title}
        {open ? <ChevronUp className="size-4" /> : <ChevronDown className="size-4" />}
      </button>
      {open && <div className="border-t border-neutral-200 p-4">{children}</div>}
    </div>
  );
}

/**
 * The brand checkbox list, with a "show more" after six entries.
 */
function BrandList({
  brands,
  selected,
  onChange,
}: {
  brands: ProductFacets['brands'];
  selected: string[];
  onChange: (slugs: string[]) => void;
}) {
  const [showAll, setShowAll] = useState(false);
  const shown = showAll ? brands : brands.slice(0, 6);

  const toggle = (slug: string) => {
    const next = selected.includes(slug) ? selected.filter((s) => s !== slug) : [...selected, slug];
    onChange(next);
  };

  return (
    <div className="flex flex-col gap-2">
      {shown.map((brand) => (
        <label key={brand.slug} className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={selected.includes(brand.slug)}
            onChange={() => toggle(brand.slug)}
            className="size-4 rounded border-neutral-300 text-brand-600"
          />
          {brand.name}
          <span className="text-neutral-400">({brand.count})</span>
        </label>
      ))}
      {brands.length > 6 && (
        <button
          type="button"
          onClick={() => setShowAll((s) => !s)}
          className="mt-1 text-xs text-brand-600 underline"
        >
          {showAll ? 'Show less' : `Show ${brands.length - 6} more`}
        </button>
      )}
    </div>
  );
}

/**
 * The checkbox attribute list — the default facet shape.
 */
function AttributeValues({
  values,
  selected,
  onToggle,
}: {
  values: ProductFacets['attributes'][number]['values'];
  selected: string[];
  onToggle: (slug: string) => void;
}) {
  const [showAll, setShowAll] = useState(false);
  const shown = showAll ? values : values.slice(0, 6);

  return (
    <div className="flex flex-col gap-2">
      {shown.map((value) => (
        <label key={value.slug} className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={selected.includes(value.slug)}
            onChange={() => onToggle(value.slug)}
            className="size-4 rounded border-neutral-300 text-brand-600"
          />
          {value.value}
          <span className="text-neutral-400">({value.count})</span>
        </label>
      ))}
      {values.length > 6 && (
        <button
          type="button"
          onClick={() => setShowAll((s) => !s)}
          className="mt-1 text-xs text-brand-600 underline"
        >
          {showAll ? 'Show less' : `Show ${values.length - 6} more`}
        </button>
      )}
    </div>
  );
}

/**
 * The colour swatches — the color facet's special shape.
 *
 * A swatch is a button with the hex as its face and the value as its name;
 * the selected one gets a ring so it is marked by shape, not colour alone.
 */
function ColorValues({
  values,
  selected,
  onToggle,
}: {
  values: ProductFacets['attributes'][number]['values'];
  selected: string[];
  onToggle: (slug: string) => void;
}) {
  return (
    <div className="flex flex-wrap gap-2">
      {values.map((value) => (
        <button
          key={value.slug}
          type="button"
          onClick={() => onToggle(value.slug)}
          aria-pressed={selected.includes(value.slug)}
          aria-label={value.value}
          title={value.value}
          className={cn(
            'size-8 rounded-full border-2 transition-transform',
            selected.includes(value.slug)
              ? 'border-brand-600 ring-2 ring-brand-300'
              : 'border-neutral-300 hover:scale-110',
          )}
          style={{ backgroundColor: value.color_hex ?? '#e5e5e5' }}
        />
      ))}
    </div>
  );
}

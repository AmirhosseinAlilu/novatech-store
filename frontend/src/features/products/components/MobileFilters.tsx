import { useState } from 'react';
import { SlidersHorizontal } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { Drawer } from '@/components/ui/Drawer';
import { FiltersSidebar } from './FiltersSidebar';
import type { ProductFilters } from '../useProductFilters';
import type { ProductFacets } from '../types';

/**
 * The mobile filter sheet — the sidebar collapsed into a drawer.
 *
 * Filters inside act as a draft: tapping a checkbox toggles locally until
 * "Apply Filters" writes the selection to the URL at once.
 */

interface Props {
  facets: ProductFacets | undefined;
  filters: ProductFilters;
  onFilterChange: (key: string, value: string | number | null) => void;
  onAttrToggle: (axis: string, value: string) => void;
}

export function MobileFilters({ facets, filters, onFilterChange, onAttrToggle }: Props) {
  const [open, setOpen] = useState(false);
  const [draft, setDraft] = useState(filters);

  const apply = () => {
    for (const [key, value] of Object.entries(draft)) {
      if (key === 'attr') continue;
      onFilterChange(key, value as string | number | null);
    }
    for (const [axis, values] of Object.entries(draft.attr)) {
      const current = filters.attr[axis] ?? [];
      const toAdd = values.filter((v) => !current.includes(v));
      const toRemove = current.filter((v) => !values.includes(v));
      for (const v of toAdd) onAttrToggle(axis, v);
      for (const v of toRemove) onAttrToggle(axis, v);
    }
    setOpen(false);
  };

  const clear = () => {
    setDraft({ attr: {} } as ProductFilters);
  };

  return (
    <>
      <Button
        variant="secondary"
        size="sm"
        onClick={() => {
          setDraft(filters);
          setOpen(true);
        }}
        className="lg:hidden"
      >
        <SlidersHorizontal className="size-4" aria-hidden="true" />
        Filters
      </Button>

      <Drawer open={open} onClose={() => setOpen(false)} title="Filters" side="end">
        <div className="flex flex-col gap-4">
          <FiltersSidebar
            facets={facets}
            filters={draft}
            onFilterChange={(key, value) => setDraft((d) => ({ ...d, [key]: value }))}
            onAttrToggle={(axis, value) =>
              setDraft((d) => {
                const current = d.attr[axis] ?? [];
                const next = current.includes(value)
                  ? current.filter((v) => v !== value)
                  : [...current, value];
                return { ...d, attr: { ...d.attr, [axis]: next } };
              })
            }
          />
        </div>

        <div className="sticky bottom-0 -mx-4 -mb-4 mt-6 flex gap-2 border-t border-neutral-200 bg-white p-4">
          <Button onClick={apply} fullWidth>
            Apply Filters
          </Button>
          <Button variant="secondary" onClick={clear}>
            Clear All
          </Button>
        </div>
      </Drawer>
    </>
  );
}

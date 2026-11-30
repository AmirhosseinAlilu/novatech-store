import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router';
import { ChevronDown, ChevronRight, LayoutGrid } from 'lucide-react';
import { cn } from '@/lib/cn';
import { paths } from '@/routes/paths';
import { SmartImage } from '@/components/common/SmartImage';
import { useCategoryTree } from '../queries';
import type { CategoryTreeNode } from '../api';

/**
 * The category mega-menu — the desktop's primary category navigation.
 *
 * Master-detail tabbed mega-menu for desktop category browsing:
 * - Root categories on the start sidebar (hover or click to switch).
 * - Subcategory grid and direct category links on the main pane.
 * - Accessible, keyboard-operable styling with smooth interactions.
 */
export function CategoryMenu() {
  const { data: categories } = useCategoryTree();
  const [open, setOpen] = useState(false);
  const [activeRootId, setActiveRootId] = useState<number | null>(null);
  const buttonRef = useRef<HTMLButtonElement>(null);
  const panelRef = useRef<HTMLDivElement>(null);

  const roots = categories ?? [];
  const activeRoot = roots.find((r) => r.id === activeRootId) ?? roots[0];

  useEffect(() => {
    if (roots.length > 0 && activeRootId === null && roots[0]) {
      setActiveRootId(roots[0].id);
    }
  }, [roots, activeRootId]);

  useEffect(() => {
    if (!open) return;

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setOpen(false);
        buttonRef.current?.focus();
      }
    };

    const onClick = (event: MouseEvent) => {
      if (
        panelRef.current &&
        !panelRef.current.contains(event.target as Node) &&
        buttonRef.current &&
        !buttonRef.current.contains(event.target as Node)
      ) {
        setOpen(false);
      }
    };

    document.addEventListener('keydown', onKeyDown);
    document.addEventListener('click', onClick);

    return () => {
      document.removeEventListener('keydown', onKeyDown);
      document.removeEventListener('click', onClick);
    };
  }, [open]);

  if (!categories || categories.length === 0) {
    return null;
  }

  const closeMenu = () => setOpen(false);

  return (
    <div className="relative hidden md:block">
      <button
        ref={buttonRef}
        type="button"
        aria-expanded={open}
        aria-haspopup="true"
        onClick={() => setOpen((o) => !o)}
        className={cn(
          'flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-sm font-medium transition-all duration-200 cursor-pointer',
          open
            ? 'bg-brand-50 text-brand-700 shadow-2xs'
            : 'text-neutral-700 hover:bg-neutral-100 hover:text-neutral-900',
        )}
      >
        <LayoutGrid className="size-4 text-brand-600" aria-hidden="true" />
        <span>Categories</span>
        <ChevronDown
          className={cn('size-3.5 text-neutral-400 transition-transform duration-200', open && 'rotate-180')}
          aria-hidden="true"
        />
      </button>

      {open && (
        <div
          ref={panelRef}
          role="menu"
          aria-label="Categories"
          className="absolute start-0 top-full z-dropdown mt-2 w-[44rem] lg:w-[50rem] rounded-2xl border border-neutral-200/90 bg-white shadow-2xl overflow-hidden flex divide-x divide-neutral-100 rtl:divide-x-reverse animate-in fade-in-50 zoom-in-95 duration-150"
        >
          {/* Start sidebar: Root categories */}
          <div className="w-56 shrink-0 bg-neutral-50/70 p-2 overflow-y-auto max-h-[420px] divide-y divide-neutral-100/60">
            {roots.map((root) => {
              const isActive = root.id === activeRoot?.id;
              return (
                <button
                  key={root.id}
                  type="button"
                  onMouseEnter={() => setActiveRootId(root.id)}
                  onClick={() => setActiveRootId(root.id)}
                  className={cn(
                    'w-full flex items-center justify-between gap-2 px-3 py-2.5 rounded-xl text-xs sm:text-sm font-medium transition-all duration-150 text-start cursor-pointer',
                    isActive
                      ? 'bg-white text-brand-600 font-bold shadow-xs border-s-4 border-brand-600'
                      : 'text-neutral-600 hover:text-brand-600 hover:bg-white/60',
                  )}
                  role="menuitem"
                >
                  <div className="flex items-center gap-2 min-w-0">
                    {root.image_url ? (
                      <SmartImage
                        src={root.image_url}
                        alt=""
                        aspectRatio="1/1"
                        className="size-6 shrink-0 rounded-md ring-1 ring-neutral-200/50"
                      />
                    ) : null}
                    <span className="truncate">{root.name}</span>
                  </div>
                  <ChevronRight
                    className={cn('size-3.5 shrink-0 transition-opacity rtl:-scale-x-100', isActive ? 'opacity-100 text-brand-600' : 'opacity-30')}
                    aria-hidden="true"
                  />
                </button>
              );
            })}
          </div>

          {/* Main panel: Active category sub-branches */}
          {activeRoot && (
            <div className="flex-1 p-5 overflow-y-auto max-h-[420px] bg-white flex flex-col">
              <div className="flex items-center justify-between pb-3.5 mb-4 border-b border-neutral-100">
                <Link
                  to={paths.category(activeRoot.slug)}
                  onClick={closeMenu}
                  className="group flex items-center gap-1.5 text-sm font-bold text-neutral-900 hover:text-brand-600 transition-colors"
                >
                  <span>All {activeRoot.name}</span>
                  <ChevronRight className="size-4 text-brand-500 group-hover:translate-x-0.5 transition-transform rtl:-scale-x-100" />
                </Link>
                <span className="text-xs text-neutral-400">
                  {(activeRoot.children ?? []).length} subcategories
                </span>
              </div>

              {(activeRoot.children ?? []).length > 0 ? (
                <div className="grid grid-cols-2 lg:grid-cols-3 gap-4">
                  {(activeRoot.children ?? []).map((child) => (
                    <CategoryBranch
                      key={child.id}
                      node={child}
                      onNavigate={closeMenu}
                    />
                  ))}
                </div>
              ) : (
                <div className="flex-1 flex flex-col items-center justify-center text-center p-8 text-neutral-400">
                  <p className="text-sm mb-3">No subcategories in this category.</p>
                  <Link
                    to={paths.category(activeRoot.slug)}
                    onClick={closeMenu}
                    className="inline-flex items-center gap-1 text-xs font-semibold text-brand-600 hover:text-brand-700 bg-brand-50 px-3 py-1.5 rounded-lg"
                  >
                    <span>Browse {activeRoot.name}</span>
                    <ChevronRight className="size-3.5 rtl:-scale-x-100" />
                  </Link>
                </div>
              )}
            </div>
          )}
        </div>
      )}
    </div>
  );
}

/**
 * Renders a subcategory branch with optional nested leaf nodes.
 */
function CategoryBranch({ node, onNavigate }: { node: CategoryTreeNode; onNavigate: () => void }) {
  const children = node.children ?? [];

  return (
    <div className="flex flex-col gap-1.5 p-2 rounded-xl hover:bg-neutral-50/80 transition-colors">
      <Link
        to={paths.category(node.slug)}
        onClick={onNavigate}
        className="text-xs sm:text-sm font-semibold text-neutral-800 hover:text-brand-600 transition-colors flex items-center gap-2 border-s-2 border-brand-500 ps-2"
        role="menuitem"
      >
        {node.image_url ? (
          <SmartImage
            src={node.image_url}
            alt=""
            aspectRatio="1/1"
            className="size-7 shrink-0 rounded-lg ring-1 ring-neutral-200/50"
          />
        ) : null}
        <span className="truncate">{node.name}</span>
      </Link>

      {children.length > 0 && (
        <ul className="flex flex-col gap-1 ps-3 pt-1">
          {children.slice(0, 6).map((leaf) => (
            <li key={leaf.id}>
              <Link
                to={paths.category(leaf.slug)}
                onClick={onNavigate}
                className="block py-0.5 text-xs text-neutral-500 hover:text-brand-600 transition-colors"
                role="menuitem"
              >
                {leaf.name}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

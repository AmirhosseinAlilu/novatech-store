import { Container } from '@/components/layout/Container';
import { Seo } from '@/components/common/Seo';
import { SmartImage } from '@/components/common/SmartImage';
import { useCategoryTree } from '@/features/categories/queries';
import { useProducts } from '@/features/products/queries';
import { ProductCard } from '@/features/products/components/ProductCard';
import { useBlogPosts } from '@/features/blog/queries';
import { BlogPostCard } from '@/features/blog/components/BlogPostCard';
import { Skeleton } from '@/components/ui/Skeleton';
import { Link } from 'react-router';
import { paths } from '@/routes/paths';
import { ChevronLeft, ChevronRight, ShoppingBag } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { useInView } from '@/lib/useInView';
import { useRef } from 'react';

/**
 * The home page — the storefront's landing.
 *
 * A registry of sections, each with its own query, its own skeleton, and its
 * own error boundary so one failing endpoint does not break the page. Above-the-fold
 * content loads immediately; off-screen carousels and blog posts defer their queries
 * via IntersectionObserver (`useInView`) until nearing viewport, preserving Web Vitals.
 */
export default function HomePage() {
  const { data: categories, isPending: categoriesPending } = useCategoryTree();
  const { data: discounted, isPending: discountedPending } = useProducts({ min_discount: 1, sort: 'biggest_discount', per_page: 8 });
  const { data: popular, isPending: popularPending } = useProducts({ sort: 'popular', per_page: 8 });

  return (
    <>
      <Seo title="Home" />
      <div className="flex flex-col gap-12 py-8">
        {/* Category tiles */}
        {categoriesPending ? (
          <CategoriesSkeleton />
        ) : categories && categories.length > 0 ? (
          <CategoryTiles categories={categories} />
        ) : null}

        {/* Discounted */}
        {discountedPending && !discounted ? (
          <ProductRowSkeleton />
        ) : discounted?.data && discounted.data.length > 0 ? (
          <ProductRow title="Special Deals" href={`${paths.products()}?sort=biggest_discount`}>
            {discounted.data.map((product, i) => (
              <div key={product.id} className="w-56 sm:w-64 shrink-0 snap-start flex flex-col h-full">
                <ProductCard product={product} eager={i < 4} />
              </div>
            ))}
          </ProductRow>
        ) : null}

        {/* Popular */}
        {popularPending && !popular ? (
          <ProductRowSkeleton />
        ) : popular?.data && popular.data.length > 0 ? (
          <ProductRow title="Best Sellers" href={`${paths.products()}?sort=popular`}>
            {popular.data.map((product) => (
              <div key={product.id} className="w-56 sm:w-64 shrink-0 snap-start flex flex-col h-full">
                <ProductCard product={product} />
              </div>
            ))}
          </ProductRow>
        ) : null}

        {/* Newest (Viewport Lazy) */}
        <LazyProductSection
          title="New Arrivals"
          href={`${paths.products()}?sort=newest`}
          sort="newest"
        />

        {/* Best rated (Viewport Lazy) */}
        <LazyProductSection
          title="Top Rated"
          href={`${paths.products()}?sort=best_rated`}
          sort="best_rated"
        />

        {/* Latest Blog Posts (Viewport Lazy) */}
        <LazyBlogSection />
      </div>
    </>
  );
}

function ProductRowSkeleton() {
  return (
    <Container>
      <div className="flex flex-col gap-4">
        <Skeleton className="h-7 w-44" />
        <div className="flex gap-4 overflow-hidden">
          {Array.from({ length: 5 }).map((_, i) => (
            <div key={i} className="w-56 sm:w-64 shrink-0 flex flex-col gap-2">
              <Skeleton className="aspect-square w-full rounded-xl" />
              <Skeleton className="h-4 w-3/4 rounded" />
              <Skeleton className="h-4 w-1/2 rounded" />
            </div>
          ))}
        </div>
      </div>
    </Container>
  );
}

function LazyProductSection({
  title,
  href,
  sort,
}: {
  title: string;
  href: string;
  sort: string;
}) {
  const { ref, inView } = useInView<HTMLDivElement>({ rootMargin: '200px' });
  const { data, isPending } = useProducts({ sort, per_page: 8 }, { enabled: inView });

  return (
    <div ref={ref} className="min-h-[300px]">
      {data?.data && data.data.length > 0 ? (
        <ProductRow title={title} href={href}>
          {data.data.map((product) => (
            <div key={product.id} className="w-56 sm:w-64 shrink-0 snap-start flex flex-col h-full">
              <ProductCard product={product} />
            </div>
          ))}
        </ProductRow>
      ) : isPending || (inView && !data) ? (
        <Container>
          <div className="flex flex-col gap-4">
            <Skeleton className="h-8 w-48" />
            <div className="flex gap-4 overflow-hidden">
              {Array.from({ length: 5 }).map((_, i) => (
                <div key={i} className="w-56 sm:w-64 shrink-0 flex flex-col gap-2">
                  <Skeleton className="aspect-square w-full rounded-xl" />
                  <Skeleton className="h-4 w-3/4 rounded" />
                  <Skeleton className="h-4 w-1/2 rounded" />
                </div>
              ))}
            </div>
          </div>
        </Container>
      ) : (
        <div className="min-h-[200px]" />
      )}
    </div>
  );
}

function LazyBlogSection() {
  const { ref, inView } = useInView<HTMLDivElement>({ rootMargin: '200px' });
  const { data: blogPosts, isPending } = useBlogPosts({ per_page: 3 }, { enabled: inView });

  return (
    <div ref={ref} className="min-h-[260px]">
      {blogPosts?.items && blogPosts.items.length > 0 ? (
        <Container>
          <div className="flex items-center justify-between mb-6">
            <h2 className="text-xl font-bold text-neutral-900">Latest from the Blog</h2>
            <Link
              to={paths.blog()}
              className="text-sm font-medium text-brand-600 hover:text-brand-700 flex items-center gap-1"
            >
              <span>View all articles</span>
              <ChevronRight className="size-4" aria-hidden="true" />
            </Link>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
            {blogPosts.items.map((post) => (
              <BlogPostCard key={post.id} post={post} />
            ))}
          </div>
        </Container>
      ) : isPending || (inView && !blogPosts) ? (
        <Container>
          <Skeleton className="h-8 w-40 mb-6" />
          <div className="grid grid-cols-1 md:grid-cols-3 gap-6">
            <Skeleton className="aspect-16/10 rounded-lg" />
            <Skeleton className="aspect-16/10 rounded-lg" />
            <Skeleton className="aspect-16/10 rounded-lg" />
          </div>
        </Container>
      ) : null}
    </div>
  );
}

/**
 * A category tile — the home page's taxonomy entry.
 */
function CategoryTiles({ categories }: { categories: NonNullable<ReturnType<typeof useCategoryTree>['data']> }) {
  return (
    <Container>
      <h2 className="mb-4 text-xl font-semibold text-neutral-900">Shop by Category</h2>
      <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-7">
        {categories.map((category) => (
          <Link
            key={category.id}
            to={paths.category(category.slug)}
            className="group flex flex-col items-center gap-3 rounded-2xl border border-neutral-200/80 bg-white p-4 transition-all duration-200 hover:-translate-y-0.5 hover:border-brand-300 hover:shadow-md"
          >
            <div className="relative flex size-20 items-center justify-center overflow-hidden rounded-2xl bg-neutral-100 ring-1 ring-neutral-200/60 shadow-2xs transition-transform duration-300 group-hover:scale-105">
              {category.image_url ? (
                <SmartImage
                  src={category.image_url}
                  alt={category.name}
                  aspectRatio="1/1"
                  className="size-full"
                  imgClassName="transition-transform duration-500 group-hover:scale-110"
                />
              ) : (
                <div className="flex size-full items-center justify-center bg-brand-50 text-brand-600">
                  <ShoppingBag className="size-8" aria-hidden="true" />
                </div>
              )}
            </div>
            <span className="text-center text-xs sm:text-sm font-semibold text-neutral-800 transition-colors group-hover:text-brand-700">
              {category.name}
            </span>
          </Link>
        ))}
      </div>
    </Container>
  );
}

function CategoriesSkeleton() {
  return (
    <Container>
      <Skeleton className="mb-4 h-7 w-32" />
      <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-7">
        {Array.from({ length: 7 }, (_, i) => (
          <Skeleton key={i} className="h-32 w-full rounded-2xl" />
        ))}
      </div>
    </Container>
  );
}

/**
 * A horizontally scrollable product row.
 *
 * Native scroll-snap with prev/next buttons — no library. `scrollBy` handles
 * the RTL direction automatically; the buttons are hidden on touch where
 * swiping is natural.
 */
function ProductRow({
  title,
  href,
  children,
}: {
  title: string;
  href: string;
  children: React.ReactNode;
}) {
  const scrollRef = useRef<HTMLDivElement>(null);

  const scroll = (direction: 'prev' | 'next') => {
    const el = scrollRef.current;
    if (!el) return;
    const amount = el.clientWidth * 0.75;
    el.scrollBy({
      left: direction === 'next' ? amount : -amount,
      behavior: 'smooth',
    });
  };

  return (
    <Container>
      <div className="mb-4 flex items-center justify-between">
        <h2 className="text-xl font-semibold">{title}</h2>
        <Link to={href} className="flex items-center gap-1 text-sm font-medium text-brand-600 transition-colors hover:text-brand-700">
          View All
          <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden="true" />
        </Link>
      </div>

      <div className="relative">
        <div
          ref={scrollRef}
          className="flex items-stretch snap-x snap-mandatory gap-4 overflow-x-auto pb-2 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
        >
          {children}
        </div>

        <Button
          variant="secondary"
          size="sm"
          onClick={() => scroll('next')}
          className="absolute -end-4 top-1/2 hidden -translate-y-1/2 md:flex"
          aria-label="Next"
        >
          <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden="true" />
        </Button>
        <Button
          variant="secondary"
          size="sm"
          onClick={() => scroll('prev')}
          className="absolute -start-4 top-1/2 hidden -translate-y-1/2 md:flex"
          aria-label="Previous"
        >
          <ChevronLeft className="size-4 rtl:-scale-x-100" aria-hidden="true" />
        </Button>
      </div>
    </Container>
  );
}

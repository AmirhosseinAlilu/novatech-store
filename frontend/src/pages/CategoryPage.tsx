import { useParams } from 'react-router';
import { ProductListingView } from '@/features/products/components/ProductListingView';
import { useCategory } from '@/features/categories/queries';
import { Seo } from '@/components/common/Seo';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Container } from '@/components/layout/Container';
import { SmartImage } from '@/components/common/SmartImage';
import { NotFoundPage } from '@/pages/errors/NotFoundPage';
import { buildListingSeo } from '@/lib/seo';

/**
 * The category landing — the listing scoped to one category.
 */
export default function CategoryPage() {
  const { slug } = useParams<{ slug: string }>();
  const { data: category, isError } = useCategory(slug ?? '');
  const listingSeo = buildListingSeo(window.location.href);

  if (!slug) {
    return <NotFoundPage />;
  }

  if (isError) {
    return <NotFoundPage />;
  }

  return (
    <>
      <Seo
        title={category?.name ?? 'Category'}
        description={category?.description ?? undefined}
        canonical={listingSeo.canonical}
        robots={listingSeo.robots}
      />
      <Container className="pt-6">
        <Breadcrumb
          items={[
            { label: 'Home', href: '/' },
            { label: category?.name ?? '...' },
          ]}
          className="mb-4"
        />
        <div className="flex flex-col sm:flex-row items-start sm:items-center gap-4 mb-6 rounded-2xl bg-neutral-50/80 p-4 sm:p-5 border border-neutral-200/80">
          {category?.image_url ? (
            <SmartImage
              src={category.image_url}
              alt={category.name}
              aspectRatio="1/1"
              className="size-20 sm:size-24 rounded-2xl shrink-0 shadow-xs border border-neutral-200/60"
            />
          ) : (
            <div className="size-20 sm:size-24 rounded-2xl bg-neutral-200 animate-pulse shrink-0" />
          )}
          <div className="flex-1 min-w-0">
            <h1 className="text-2xl font-bold text-neutral-900">
              {category?.name ?? <span className="inline-block h-7 w-48 bg-neutral-200 rounded animate-pulse" />}
            </h1>
            {category?.description && (
              <p className="mt-1 text-sm text-neutral-600 line-clamp-2">{category.description}</p>
            )}
          </div>
        </div>
      </Container>
      <ProductListingView scope="category" category={slug} />
    </>
  );
}

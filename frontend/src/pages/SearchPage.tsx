import { useSearchParams } from 'react-router';
import { ProductListingView } from '@/features/products/components/ProductListingView';
import { Seo } from '@/components/common/Seo';

/**
 * The search results page — the listing scoped to a query.
 */
export default function SearchPage() {
  const [searchParams] = useSearchParams();
  const query = searchParams.get('q') ?? '';

  return (
    <>
      <Seo
        title={query ? `Search: ${query}` : 'Search'}
        noindex
      />
      <ProductListingView scope="search" />
    </>
  );
}

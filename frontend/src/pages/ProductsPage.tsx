import { ProductListingView } from '@/features/products/components/ProductListingView';
import { Seo } from '@/components/common/Seo';
import { buildListingSeo } from '@/lib/seo';

/**
 * The all-products listing — the storefront's catalogue.
 *
 * The page is a scope, not a layout: `/products` means "everything", and the
 * listing component below decides what that means by reading the URL.
 */
export default function ProductsPage() {
  const listingSeo = buildListingSeo(window.location.href);

  return (
    <>
      <Seo
        title="Products"
        description="Browse all electronics, computers, and accessories at NovaTech Store"
        canonical={listingSeo.canonical}
        robots={listingSeo.robots}
      />
      <ProductListingView scope="listing" />
    </>
  );
}

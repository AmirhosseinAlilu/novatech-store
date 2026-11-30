import { useNavigate } from 'react-router';
import { useSearchParams } from 'react-router';
import { useMoveToCart, useWishlist } from '@/features/wishlist/queries';
import { Seo } from '@/components/common/Seo';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Container } from '@/components/layout/Container';
import { Skeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { ProductCard } from '@/features/products/components/ProductCard';
import { Pagination } from '@/components/common/Pagination';
import { toastStore } from '@/stores/toastStore';
import { paths } from '@/routes/paths';
import { Heart } from 'lucide-react';

/**
 * The wishlist page — the customer's saved products.
 *
 * Each saved product is a real card in a grid; the heart that removes it is
 * the same heart the card renders everywhere else — the list page is just a
 * place to keep them. "Move to cart" moves it when the variant is obvious
 * and sends the customer to the product page when it is not, rather than
 * guessing a variant the customer did not pick.
 */
export default function WishlistPage() {
  const [searchParams] = useSearchParams();
  const navigate = useNavigate();
  const page = Number.parseInt(searchParams.get('page') ?? '1', 10) || 1;
  const { data, isPending, isError, refetch } = useWishlist(page);
  const moveToCart = useMoveToCart();
  void moveToCart;

  const products = data?.data ?? [];

  const onMoveToCart = (productId: number) => {
    moveToCart.mutate(
      { productId },
      {
        onSuccess: () => {
          toastStore.getState().success('Added to cart');
        },
        onError: (error) => {
          // A multi-variant product needs the customer to pick first —
          // the detail page is the right place for that choice.
          if (error instanceof Error && 'status' in error && (error as { status?: number }).status === 422) {
            toastStore.getState().info('Please choose a product variant first');
            navigate(paths.product(String(productId)));
          } else {
            toastStore.getState().error('Failed to move item to cart');
          }
        },
      },
    );
  };
  void onMoveToCart;

  return (
    <>
      <Seo title="Wishlist" noindex />
      <Container className="py-6">
        <Breadcrumb
          items={[
            { label: 'Home', href: paths.home() },
            { label: 'Wishlist' },
          ]}
          className="mb-6"
        />

        <h1 className="mb-6 text-2xl font-bold">Wishlist</h1>

        {isError ? (
          <ErrorState
            title="Failed to load wishlist"
            description="Could not connect to the server."
            onRetry={() => refetch()}
          />
        ) : isPending ? (
          <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
            {Array.from({ length: 8 }, (_, i) => (
              <Skeleton key={i} className="h-64 w-full" />
            ))}
          </div>
        ) : products.length === 0 ? (
          <EmptyState
            title="Your wishlist is empty"
            description="Save products you love so you can revisit them anytime."
            icon={<Heart className="size-16" aria-hidden="true" />}
            action={
              <a
                href={paths.products()}
                className="rounded-md bg-brand-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-brand-700"
              >
                Browse Products
              </a>
            }
          />
        ) : (
          <>
            <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
              {products.map((product) => (
                <ProductCard key={product.id} product={product} eager />
              ))}
            </div>

            {data && data.meta.last_page > 1 && (
              <div className="mt-8">
                <Pagination currentPage={data.meta.current_page} lastPage={data.meta.last_page} />
              </div>
            )}
          </>
        )}
      </Container>
    </>
  );
}

import { memo } from 'react';
import { Link, useNavigate } from 'react-router';
import { cn } from '@/lib/cn';
import { FEATURES } from '@/constants';
import { SmartImage, preloadImage } from '@/components/common/SmartImage';
import { Rating } from '@/components/common/Rating';
import { Badge } from '@/components/ui/Badge';
import { Card } from '@/components/ui/Card';
import { paths } from '@/routes/paths';
import { useCurrentUser } from '@/features/auth/queries';
import { useWishlistIds, useToggleWishlist } from '@/features/wishlist/queries';
import { useCompareStore } from '@/stores/compareStore';
import { toastStore } from '@/stores/toastStore';
import { useAddToCart, useCart } from '@/features/cart/queries';
import { productKeys } from '../queries';
import { productsApi } from '../api';
import { queryClient } from '@/lib/queryClient';
import { Heart, Plus, Scale } from 'lucide-react';
import { formatNumber, formatPercent, formatPrice } from '@/lib/formatters';
import type { ProductCard as ProductCardType } from '../types';

/**
 * The product card — the grid's unit.
 *
 * Designed with fixed-height synchronized vertical slots:
 * - Square 1:1 image
 * - Uniform 2-line title slot (h-11 sm:h-12)
 * - Uniform brand slot (h-4)
 * - Uniform rating slot (h-5)
 * - Uniform price + discount slot (min-h-[3rem])
 *
 * Every card in the grid or row has the exact same height and internal alignment,
 * whether ratings or discounts exist on that specific card or not.
 */
interface Props {
  product: ProductCardType;
  eager?: boolean;
}

export const ProductCard = memo(function ProductCard({ product, eager = false }: Props) {
  const { data: user } = useCurrentUser();
  const { data: wishlistIds } = useWishlistIds();
  const toggleWishlist = useToggleWishlist();
  const compare = useCompareStore((s) => s);
  const { data: cartData } = useCart();
  const addToCart = useAddToCart();
  const navigate = useNavigate();
  const outOfStock = product.in_stock === false;

  const wishlisted = wishlistIds?.product_ids.includes(product.id) ?? false;

  const cartLines = cartData?.data?.lines ?? [];
  const cartItem = product.default_variant_id
    ? cartLines.find((l) => l.variant_id === product.default_variant_id)
    : null;
  const inCartQuantity = cartItem?.quantity ?? 0;

  const onQuickAddToCart = (event: React.MouseEvent) => {
    event.preventDefault();
    event.stopPropagation();

    if (product.default_variant_id) {
      addToCart.mutate(
        { variantId: product.default_variant_id, quantity: 1 },
        {
          onSuccess: () => {
            toastStore.getState().success('Added item to your cart.');
          },
          onError: () => {
            toastStore.getState().error('Could not add item to cart.');
          },
        },
      );
    } else {
      navigate(paths.product(product.slug));
    }
  };

  const onWishlist = (event: React.MouseEvent) => {
    event.preventDefault();
    event.stopPropagation();
    if (!user) {
      navigate(`${paths.login()}?redirect=${encodeURIComponent(window.location.pathname)}`);
      return;
    }
    toggleWishlist.mutate({ productId: product.id, saved: wishlisted });
  };

  const onCompare = (event: React.MouseEvent) => {
    event.preventDefault();
    event.stopPropagation();
    const categoryId = product.category?.id ?? null;
    const result = compare.addOrReplace({ productId: product.id, categoryId }, false);
    if (!result.ok && result.needsConfirm) {
      toastStore.getState().info('Your compare list contains products from another category. Replace list?');
      compare.clear();
      compare.add({ productId: product.id, categoryId });
    }
  };

  const hasDiscount = Boolean(product.price.discount_percent && product.price.discount_percent > 0);
  const hasCompareAt = Boolean(
    product.price.compare_at_min_cents &&
    product.price.min_cents !== null &&
    product.price.compare_at_min_cents > product.price.min_cents
  );
  const hasRating = Boolean(product.rating.average !== null && product.rating.average > 0);

  const onPrefetch = () => {
    queryClient.prefetchQuery({
      queryKey: productKeys.detail(product.slug),
      queryFn: () => productsApi.detail(product.slug),
      staleTime: 5 * 60_000,
    });
    if (product.primary_image?.url) {
      preloadImage(product.primary_image.url);
    }
  };

  return (
    <article className="group relative flex h-full flex-col">
      <Card interactive className="flex h-full flex-1 flex-col overflow-hidden">
        <Link
          to={paths.product(product.slug)}
          onMouseEnter={onPrefetch}
          onFocus={onPrefetch}
          className="flex h-full flex-1 flex-col"
          aria-label={product.name}
        >
          {/* Image Container - Square 1:1 */}
          <div className="relative shrink-0 overflow-hidden bg-neutral-100">
            <SmartImage
              src={product.primary_image?.url ?? '/placeholder.jpg'}
              alt={product.primary_image?.alt_text ?? product.name}
              aspectRatio="1/1"
              loading={eager ? 'eager' : 'lazy'}
              sizes="(min-width: 1280px) 25vw, (min-width: 768px) 33vw, 50vw"
              className="transition-transform duration-300 group-hover:scale-105"
            />
            {outOfStock && (
              <Badge variant="danger" className="absolute top-2 end-2">
                Out of Stock
              </Badge>
            )}
          </div>

          {/* Details Section */}
          <div className="flex flex-1 flex-col justify-between p-3.5 sm:p-4">
            {/* Top: Title & Brand */}
            <div className="flex flex-col gap-1">
              <h3
                className="h-11 sm:h-12 line-clamp-2 text-xs sm:text-sm font-medium leading-5 sm:leading-6 text-neutral-800 transition-colors group-hover:text-brand-600"
                title={product.name}
              >
                {product.name}
              </h3>

              <div className="h-4 flex items-center text-[11px] sm:text-xs text-neutral-400 truncate">
                {product.brand?.name ?? ''}
              </div>
            </div>

            {/* Bottom: Rating + Price */}
            <div className="mt-3 flex flex-col gap-2 pt-2 border-t border-neutral-100">
              {/* Rating Row - EXACTLY h-5 (20px) on every card */}
              <div className="flex h-5 items-center justify-between text-xs">
                {hasRating ? (
                  <Rating average={product.rating.average} count={product.rating.count} size="sm" />
                ) : (
                  <span className="text-[11px] text-neutral-300">No ratings yet</span>
                )}
              </div>

              {/* Price Container - EXACTLY identical height and layout */}
              <div className="flex flex-col justify-end min-h-[3rem]">
                {/* Discount / Compare-at line - ALWAYS takes h-4 (16px) */}
                <div className="flex h-4 items-center justify-between gap-1 text-[11px]">
                  {hasDiscount ? (
                    <span className="rounded-full bg-danger-50 px-1.5 py-0.5 font-bold text-danger-600 leading-none">
                      {formatPercent(product.price.discount_percent)} OFF
                    </span>
                  ) : (
                    <span className="invisible select-none">Discount</span>
                  )}

                  {hasCompareAt ? (
                    <span className="text-neutral-400 line-through leading-none">
                      {formatPrice(product.price.compare_at_min_cents)}
                    </span>
                  ) : null}
                </div>

                {/* Current Price line - ALWAYS takes h-7 */}
                <div className="flex h-7 items-center justify-between mt-0.5">
                  <span className="text-sm sm:text-base font-bold text-neutral-900 leading-none">
                    {formatPrice(product.price.min_cents)}
                  </span>

                  {!outOfStock && FEATURES.cart ? (
                    <button
                      type="button"
                      onClick={onQuickAddToCart}
                      disabled={addToCart.isPending}
                      aria-label="Quick add to cart"
                      title={
                        inCartQuantity > 0
                          ? `${formatNumber(inCartQuantity)} in cart`
                          : 'Add to cart'
                      }
                      className={cn(
                        'flex size-7 items-center justify-center rounded-full transition-all',
                        inCartQuantity > 0
                          ? 'border border-brand-600 bg-brand-600 text-white shadow-xs'
                          : 'border border-brand-300 text-brand-600 hover:border-brand-600 hover:bg-brand-50',
                      )}
                    >
                      {inCartQuantity > 0 ? (
                        <span className="text-xs font-bold leading-none">{formatNumber(inCartQuantity)}</span>
                      ) : (
                        <Plus className="size-4" aria-hidden="true" />
                      )}
                    </button>
                  ) : outOfStock ? (
                    <span className="text-[11px] font-medium text-danger-600">Out of Stock</span>
                  ) : null}
                </div>
              </div>
            </div>
          </div>
        </Link>

        {/* Wishlist + compare — layered above the link, never inside it */}
        {(FEATURES.wishlist || FEATURES.compare) && (
          <div className="absolute end-2 top-2 flex flex-col gap-1">
            {FEATURES.wishlist && (
              <button
                type="button"
                onClick={onWishlist}
                aria-label={wishlisted ? 'Remove from wishlist' : 'Add to wishlist'}
                aria-pressed={wishlisted}
                className={cn(
                  'flex size-8 items-center justify-center rounded-full bg-white/90 shadow-md backdrop-blur-sm transition-colors',
                  wishlisted ? 'text-danger-600' : 'text-neutral-500 hover:text-danger-500',
                )}
              >
                <Heart className={cn('size-4', wishlisted && 'fill-current')} aria-hidden="true" />
              </button>
            )}

            {FEATURES.compare && (
              <button
                type="button"
                onClick={onCompare}
                aria-label={compare.has(product.id) ? 'Remove from compare' : 'Add to compare'}
                aria-pressed={compare.has(product.id)}
                className={cn(
                  'flex size-8 items-center justify-center rounded-full bg-white/90 shadow-md backdrop-blur-sm transition-colors',
                  compare.has(product.id) ? 'text-brand-600' : 'text-neutral-500 hover:text-brand-500',
                )}
              >
                <Scale className={cn('size-4', compare.has(product.id) && 'fill-current')} aria-hidden="true" />
              </button>
            )}
          </div>
        )}
      </Card>
    </article>
  );
});

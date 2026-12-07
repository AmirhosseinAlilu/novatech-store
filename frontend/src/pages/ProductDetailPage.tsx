import { useEffect, useMemo, useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router';
import { ArrowRight, Heart, ImageOff, Minus, Plus, Scale, ShoppingCart, Trash2 } from 'lucide-react';
import { useProduct, useRelatedProducts } from '@/features/products/queries';
import { useCurrentUser } from '@/features/auth/queries';
import { useIsWishlisted, useToggleWishlist } from '@/features/wishlist/queries';
import { useCompareStore } from '@/stores/compareStore';
import { FEATURES } from '@/constants';
import {
  findMatchingVariant,
  hasVariantSelection,
  initialSelection,
  isValueAvailable,
  resolveSelection,
  type Selection,
} from '@/features/products/variantSelection';
import { Seo } from '@/components/common/Seo';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Skeleton } from '@/components/ui/Skeleton';
import { Button, LinkButton } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Price } from '@/components/common/Price';
import { Rating } from '@/components/common/Rating';
import { SmartImage } from '@/components/common/SmartImage';
import { Ltr } from '@/components/common/Ltr';
import { NotFoundPage } from '@/pages/errors/NotFoundPage';
import { ErrorState } from '@/components/common/ErrorState';
import { ProductCard } from '@/features/products/components/ProductCard';
import { toggleProductCompare } from '@/features/compare/queries';
import { formatNumber, formatPrice } from '@/lib/formatters';
import { cn } from '@/lib/cn';
import { resolveMediaUrl } from '@/lib/media';
import { paths } from '@/routes/paths';
import { toastStore } from '@/stores/toastStore';
import {
  useAddToCart,
  useCart,
  useRemoveCartItem,
  useUpdateCartItem,
} from '@/features/cart/queries';
import type { ProductDetail, ProductVariant } from '@/features/products/types';
import type { SeoPayload } from '@/features/blog/types';
import { ReviewsSection } from '@/features/reviews/components/ReviewsSection';
import { QuestionsSection } from '@/features/questions/components/QuestionsSection';
import { StockAlertModal } from '@/features/products/components/StockAlertModal';

/**
 * The product detail page — everything about one product.
 *
 * The page is three concerns stacked: the gallery on one side, the purchase
 * panel on the other, and the content below them — breadcrumbs, description,
 * specs, related products. The variant selection is the interactive core:
 * it decides which price is shown, which SKU is buyable, and which image
 * leads the gallery, so it lives in its own pure module and the component
 * just renders what the module says.
 */
export default function ProductDetailPage() {
  const { slug } = useParams<{ slug: string }>();
  const navigate = useNavigate();
  const { data: user } = useCurrentUser();
  const { data, isPending, isError, error, refetch } = useProduct(slug ?? '');
  const { data: related } = useRelatedProducts(slug ?? '');
  const [searchParams, setSearchParams] = useSearchParams();

  const product = data?.data;
  const wishlisted = useIsWishlisted(product?.id ?? 0);
  const toggleWishlist = useToggleWishlist();
  const isCompared = useCompareStore((s) =>
    product ? s.items.some((i) => i.productId === product.id) : false,
  );

  // The selection the URL carries, or the product's default.
  const selection = useMemo<Selection>(() => {
    if (!product) {
      return {};
    }
    const requested = searchParams.get('variant');
    const requestedId = requested ? Number.parseInt(requested, 10) : null;
    return initialSelection(product.variants, product.options, product.default_variant_id, requestedId);
  }, [product, searchParams]);

  // The variant the current selection resolves to.
  const selectedVariant = useMemo(
    () => (product ? findMatchingVariant(product.variants, product.options, selection) : null),
    [product, selection],
  );

  // Sync the selected variant's id back into the URL so a shareable link
  // reproduces the same state.
  useEffect(() => {
    if (!product || !selectedVariant) {
      return;
    }
    const current = searchParams.get('variant');
    if (current !== String(selectedVariant.id)) {
      setSearchParams((prev) => {
        const next = new URLSearchParams(prev);
        next.set('variant', String(selectedVariant.id));
        return next;
      }, { replace: true });
    }
  }, [product, selectedVariant, searchParams, setSearchParams]);

  if (!slug) {
    return <NotFoundPage />;
  }

  if (isPending && !data) {
    return (
      <Container className="py-8 pb-24 md:pb-8">
        <div className="grid gap-8 lg:grid-cols-2">
          <Skeleton className="aspect-square w-full rounded-xl" />
          <div className="flex flex-col gap-4">
            <Skeleton className="h-8 w-2/3 rounded" />
            <Skeleton className="h-5 w-1/3 rounded" />
            <Skeleton className="h-12 w-1/2 rounded" />
            <Skeleton className="h-32 w-full rounded-xl" />
          </div>
        </div>
      </Container>
    );
  }

  if (isError) {
    if (error instanceof Error && 'status' in error && (error as { status?: number }).status === 404) {
      return <NotFoundPage />;
    }
    return (
      <Container className="py-16">
        <ErrorState
          title="Failed to load product"
          description="Unable to connect to the server."
          onRetry={() => refetch()}
        />
      </Container>
    );
  }

  if (!product) {
    return <NotFoundPage />;
  }

  const isBuyable = selectedVariant !== null && selectedVariant.in_stock;
  const outOfStock = product.in_stock === false;

  return (
    <>
      <Seo
        seo={product.seo as unknown as SeoPayload}
        title={product.seo.meta_title}
        description={product.seo.meta_description ?? undefined}
        canonical={product.seo.canonical_url}
        ogImage={product.seo.og_image ?? undefined}
      />

      <Container className="py-6 pb-24 md:pb-6">
        {/* Breadcrumbs — the trail back to the category */}
        {product.breadcrumbs.length > 0 && (
          <Breadcrumb
            items={product.breadcrumbs.map((b) => ({ label: b.name, href: `/category/${b.slug}` }))}
            className="mb-6"
          />
        )}

        <div className="grid gap-8 lg:grid-cols-2">
          {/* Gallery — the images */}
          <ProductGallery product={product} selectedVariant={selectedVariant} />

          {/* Purchase panel — what the customer buys */}
          <div className="flex flex-col gap-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h1 className="text-2xl font-bold">{product.name}</h1>
                {product.brand && (
                  <p className="mt-1 text-sm text-neutral-500">{product.brand.name}</p>
                )}
              </div>

              {(FEATURES.wishlist || FEATURES.compare) && (
                <div className="flex items-center gap-2 shrink-0">
                  {FEATURES.wishlist && (
                    <button
                      type="button"
                      onClick={() => {
                        if (!user) {
                          toastStore.getState().info('Please sign in to save items to your wishlist.');
                          navigate(`${paths.login()}?redirect=${encodeURIComponent(window.location.pathname)}`);
                          return;
                        }
                        toggleWishlist.mutate({ productId: product.id, saved: wishlisted });
                      }}
                      aria-label={wishlisted ? 'Remove from wishlist' : 'Add to wishlist'}
                      aria-pressed={wishlisted}
                      className={cn(
                        'inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors cursor-pointer',
                        wishlisted
                          ? 'border-danger-200 bg-danger-50 text-danger-600'
                          : 'border-neutral-200 bg-white text-neutral-700 hover:border-danger-200 hover:text-danger-600',
                      )}
                    >
                      <Heart className={cn('size-4', wishlisted && 'fill-current')} aria-hidden="true" />
                      <span>{wishlisted ? 'Saved' : 'Save'}</span>
                    </button>
                  )}

                  {FEATURES.compare && (
                    <button
                      type="button"
                      onClick={() => toggleProductCompare(product)}
                      aria-label={isCompared ? 'Remove from compare' : 'Add to compare'}
                      aria-pressed={isCompared}
                      className={cn(
                        'inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors cursor-pointer',
                        isCompared
                          ? 'border-brand-600 bg-brand-600 text-white'
                          : 'border-neutral-200 bg-white text-neutral-700 hover:border-brand-300 hover:text-brand-600',
                      )}
                    >
                      <Scale className="size-4" aria-hidden="true" />
                      <span>{isCompared ? 'Compared' : 'Compare'}</span>
                    </button>
                  )}
                </div>
              )}
            </div>

            {product.rating_summary.average !== null && (
              <Rating
                average={product.rating_summary.average}
                count={product.rating_summary.count}
              />
            )}

            <Card className="p-4">
              {hasVariantSelection(product.options) && (
                <VariantSelector
                  options={product.options}
                  variants={product.variants}
                  selection={selection}
                  onSelect={(axis, value) => {
                    const next = resolveSelection(product.variants, product.options, selection, axis, value);
                    const newParams = new URLSearchParams(searchParams);
                    for (const [axisSlug, valueSlug] of Object.entries(next)) {
                      newParams.set(`attr[${axisSlug}]`, valueSlug);
                    }
                    setSearchParams(newParams, { replace: true });
                  }}
                />
              )}

              <div className="mt-4 border-t border-neutral-200 pt-4">
                <Price
                  price={selectedVariant?.price_cents ?? product.price.min_cents}
                  compareAt={selectedVariant?.compare_price_cents ?? product.price.compare_at_min_cents}
                  discountPercent={selectedVariant?.discount_percent ?? product.price.discount_percent}
                  size="xl"
                />

                {selectedVariant && (
                  <div className="mt-3 flex flex-col gap-2">
                    {selectedVariant.sku && (
                      <p className="text-xs text-neutral-500">
                        SKU: <Ltr>{selectedVariant.sku}</Ltr>
                      </p>
                    )}

                    {selectedVariant.low_stock && (
                      <Badge variant="warning" className="w-fit">
                        Only {formatNumber(selectedVariant.available_quantity ?? 0)} left in stock
                      </Badge>
                    )}

                    {!selectedVariant.in_stock && (
                      <Badge variant="danger" className="w-fit">
                        Out of stock
                      </Badge>
                    )}
                  </div>
                )}

                {outOfStock && !selectedVariant && (
                  <Badge variant="danger" className="mt-3 w-fit">
                    Out of stock
                  </Badge>
                )}

                <PurchasePanel
                  productId={product.id}
                  productName={product.name}
                  variant={selectedVariant}
                  isBuyable={isBuyable}
                />
              </div>
            </Card>
          </div>
        </div>

        {/* Content sections — description, specs, related */}
        <div className="mt-12 flex flex-col gap-10">
          {/* Description */}
          {product.description && (
            <section aria-labelledby="description-heading">
              <h2 id="description-heading" className="mb-4 text-xl font-semibold">
                Description
              </h2>
              <div className="prose prose-neutral max-w-none whitespace-pre-line text-neutral-700">
                {product.description}
              </div>
            </section>
          )}

          {/* Specifications */}
          {product.specifications.length > 0 && (
            <section aria-labelledby="specs-heading">
              <h2 id="specs-heading" className="mb-4 text-xl font-semibold">
                Specifications
              </h2>
              <div className="overflow-hidden rounded-lg border border-neutral-200">
                <table className="w-full text-sm">
                  <tbody className="divide-y divide-neutral-200">
                    {product.specifications.map((spec) => (
                      <tr key={spec.id} className="hover:bg-neutral-50">
                        <th scope="row" className="w-1/3 px-4 py-3 text-start font-medium text-neutral-700">
                          {spec.attribute?.name ?? spec.slug}
                        </th>
                        <td className="px-4 py-3 text-neutral-900">{spec.value}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </section>
          )}

          {/* Reviews + Q&A — the sections the rating summary hinted at
              since Phase 5. */}
          <ReviewsSection slug={product.slug} />
          <QuestionsSection slug={product.slug} />

          {/* Related products */}
          {related?.data && related.data.length > 0 && (
            <section aria-labelledby="related-heading">
              <h2 id="related-heading" className="mb-4 text-xl font-semibold">
                Related Products
              </h2>
              <div className="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6">
                {related.data.map((product) => (
                  <ProductCard key={product.id} product={product} />
                ))}
              </div>
            </section>
          )}
        </div>
      </Container>

      {/* Mobile sticky purchase bar */}
      {isBuyable && selectedVariant && (
        <div className="fixed inset-x-0 bottom-0 z-40 border-t border-neutral-200 bg-white/95 p-3 backdrop-blur-md shadow-2xl md:hidden">
          <div className="flex items-center justify-between gap-3">
            <div className="flex flex-col">
              {selectedVariant.compare_price_cents &&
                selectedVariant.compare_price_cents > selectedVariant.price_cents && (
                  <div className="flex items-center gap-1 text-[11px] text-neutral-400">
                    <span className="line-through">{formatPrice(selectedVariant.compare_price_cents)}</span>
                    {selectedVariant.discount_percent && (
                      <span className="rounded bg-danger-50 px-1 font-bold text-danger-600 text-[10px]">
                        -{selectedVariant.discount_percent}%
                      </span>
                    )}
                  </div>
                )}
              <span className="text-base font-bold text-neutral-900">
                {formatPrice(selectedVariant.price_cents)}
              </span>
            </div>

            <div className="shrink-0">
              <PurchasePanel
                productId={product.id}
                productName={product.name}
                variant={selectedVariant}
                isBuyable={isBuyable}
                compact
              />
            </div>
          </div>
        </div>
      )}
    </>
  );
}

/**
 * The variant picker — the axes and their values.
 */
function VariantSelector({
  options,
  variants,
  selection,
  onSelect,
}: {
  options: ProductDetail['options'];
  variants: ProductDetail['variants'];
  selection: Selection;
  onSelect: (axis: string, value: string) => void;
}) {
  return (
    <div className="flex flex-col gap-4">
      {options.map((option) => (
        <div key={option.slug}>
          <p className="mb-2 text-sm font-medium">{option.name}</p>
          <div className="flex flex-wrap gap-2" role="radiogroup" aria-label={option.name}>
            {option.values.map((value) => {
              const selected = selection[option.slug] === value.slug;
              const available = isValueAvailable(variants, options, selection, option.slug, value.slug);
              const isColor = option.slug === 'color' && value.color_hex;

              return (
                <button
                  key={value.slug}
                  type="button"
                  role="radio"
                  aria-checked={selected}
                  disabled={!available}
                  onClick={() => onSelect(option.slug, value.slug)}
                  aria-label={value.value}
                  title={value.value}
                  className={cn(
                    'inline-flex h-10 items-center justify-center rounded-md border px-4 text-sm transition-colors',
                    'disabled:cursor-not-allowed disabled:opacity-40',
                    selected
                      ? 'border-brand-600 bg-brand-50 text-brand-700'
                      : 'border-neutral-300 bg-white text-neutral-700 hover:border-neutral-400',
                    isColor && 'size-10 p-0',
                  )}
                  style={isColor ? { backgroundColor: value.color_hex ?? undefined } : undefined}
                >
                  {isColor ? null : value.value}
                </button>
              );
            })}
          </div>
        </div>
      ))}
    </div>
  );
}

/**
 * The purchase panel — price, quantity, and the action that buys it.
 * Digikala-style experience with instant cart feedback, quantity steppers, and direct checkout link.
 */
interface PurchasePanelProps {
  productId: number;
  productName: string;
  variant: ProductVariant | null;
  isBuyable: boolean;
  compact?: boolean;
}

function PurchasePanel({
  productId,
  productName,
  variant,
  isBuyable,
  compact = false,
}: PurchasePanelProps) {
  const [quantity, setQuantity] = useState(1);
  const { data: cartData } = useCart();
  const addToCart = useAddToCart();
  const updateCart = useUpdateCartItem();
  const removeCart = useRemoveCartItem();

  const lines = cartData?.data?.lines ?? [];
  const currentLine = variant ? lines.find((l) => l.variant_id === variant.id) : null;
  const inCartQuantity = currentLine?.quantity ?? 0;
  const max = Math.min(variant?.available_quantity ?? 10, 10);

  if (!isBuyable || !variant) {
    if (compact) {
      return <span className="text-xs font-medium text-danger-600">Out of stock</span>;
    }
    return (
      <div className="mt-4">
        <StockAlertModal
          productId={productId}
          productName={productName}
          variantId={variant?.id}
        />
      </div>
    );
  }

  const handleAddToCart = () => {
    addToCart.mutate(
      { variantId: variant.id, quantity },
      {
        onSuccess: () => {
          toastStore.getState().success('Added to your cart.');
        },
        onError: () => {
          toastStore.getState().error('Failed to add item to cart.');
        },
      },
    );
  };

  const handleIncrement = () => {
    if (inCartQuantity >= max) {
      toastStore.getState().info(`Maximum orderable quantity is ${formatNumber(max)}.`);
      return;
    }
    updateCart.mutate({ variantId: variant.id, quantity: inCartQuantity + 1 });
  };

  const handleDecrement = () => {
    if (inCartQuantity > 1) {
      updateCart.mutate({ variantId: variant.id, quantity: inCartQuantity - 1 });
    } else {
      removeCart.mutate(variant.id);
    }
  };

  const handleRemove = () => {
    removeCart.mutate(variant.id);
  };

  // Compact layout for mobile sticky bottom bar
  if (compact) {
    if (inCartQuantity === 0) {
      return (
        <Button
          size="md"
          onClick={handleAddToCart}
          loading={addToCart.isPending}
          className="flex items-center gap-1.5 px-4 font-bold"
        >
          <ShoppingCart className="size-4" aria-hidden="true" />
          Add to Cart
        </Button>
      );
    }

    return (
      <div className="flex items-center gap-2">
        <div className="flex items-center rounded-md border border-neutral-300 bg-white shadow-xs">
          {inCartQuantity > 1 ? (
            <button
              type="button"
              onClick={handleDecrement}
              disabled={updateCart.isPending}
              aria-label="Decrease quantity"
              className="flex size-8 items-center justify-center text-brand-600 hover:bg-brand-50 disabled:opacity-40 transition-colors"
            >
              <Minus className="size-3.5" />
            </button>
          ) : (
            <button
              type="button"
              onClick={handleRemove}
              disabled={removeCart.isPending}
              aria-label="Remove from cart"
              title="Remove from cart"
              className="flex size-8 items-center justify-center text-danger-600 hover:bg-danger-50 disabled:opacity-40 transition-colors"
            >
              <Trash2 className="size-3.5" />
            </button>
          )}
          <span className="w-8 text-center text-xs font-bold text-neutral-900">
            {updateCart.isPending ? '...' : formatNumber(inCartQuantity)}
          </span>
          <button
            type="button"
            onClick={handleIncrement}
            disabled={inCartQuantity >= max || updateCart.isPending}
            aria-label="Increase quantity"
            className="flex size-8 items-center justify-center text-brand-600 hover:bg-brand-50 disabled:opacity-40 transition-colors"
          >
            <Plus className="size-3.5" />
          </button>
        </div>
        <LinkButton
          to={paths.cart()}
          size="sm"
          variant="secondary"
          className="flex items-center gap-1 px-2.5 font-medium"
        >
          <span>Cart</span>
          <ArrowRight className="size-3.5" />
        </LinkButton>
      </div>
    );
  }

  return (
    <div className="mt-4 flex flex-col gap-3">
      {inCartQuantity === 0 ? (
        <>
          {/* Quantity stepper */}
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-3">
              <span className="text-sm text-neutral-600">Quantity:</span>
              <div className="flex items-center rounded-md border border-neutral-300 bg-white shadow-xs">
                <button
                  type="button"
                  onClick={() => setQuantity((q) => Math.max(1, q - 1))}
                  disabled={quantity <= 1 || addToCart.isPending}
                  aria-label="Decrease quantity"
                  className="flex size-9 items-center justify-center rounded-s-md text-neutral-600 transition-colors hover:bg-neutral-50 disabled:opacity-40"
                >
                  <Minus className="size-4" aria-hidden="true" />
                </button>
                <span className="w-12 text-center text-sm font-medium" aria-live="polite">
                  {formatNumber(quantity)}
                </span>
                <button
                  type="button"
                  onClick={() => setQuantity((q) => Math.min(max, q + 1))}
                  disabled={quantity >= max || addToCart.isPending}
                  aria-label="Increase quantity"
                  className="flex size-9 items-center justify-center rounded-e-md text-neutral-600 transition-colors hover:bg-neutral-50 disabled:opacity-40"
                >
                  <Plus className="size-4" aria-hidden="true" />
                </button>
              </div>
            </div>
            {max <= 3 && (
              <span className="text-xs font-medium text-warning-700">
                (Only {formatNumber(max)} left in stock)
              </span>
            )}
          </div>

          <Button
            fullWidth
            size="lg"
            onClick={handleAddToCart}
            loading={addToCart.isPending}
            className="flex items-center justify-center gap-2 font-bold shadow-sm"
          >
            <ShoppingCart className="size-5" aria-hidden="true" />
            Add to Cart
          </Button>
        </>
      ) : (
        <div className="flex flex-col gap-3">
          {/* In cart notice + stepper */}
          <div className="flex items-center justify-between rounded-lg border border-brand-200 bg-brand-50/70 p-3">
            <div className="flex items-center gap-2">
              <span className="flex size-2 rounded-full bg-brand-600" />
              <span className="text-sm font-medium text-brand-900">In your cart</span>
            </div>

            <div className="flex items-center rounded-md border border-neutral-300 bg-white shadow-xs">
              {inCartQuantity > 1 ? (
                <button
                  type="button"
                  onClick={handleDecrement}
                  disabled={updateCart.isPending}
                  aria-label="Decrease quantity in cart"
                  className="flex size-9 items-center justify-center text-brand-600 hover:bg-brand-50 disabled:opacity-40 transition-colors"
                >
                  <Minus className="size-4" />
                </button>
              ) : (
                <button
                  type="button"
                  onClick={handleRemove}
                  disabled={removeCart.isPending}
                  aria-label="Remove from cart"
                  title="Remove from cart"
                  className="flex size-9 items-center justify-center text-danger-600 hover:bg-danger-50 disabled:opacity-40 transition-colors"
                >
                  <Trash2 className="size-4" />
                </button>
              )}
              <span className="w-10 text-center text-sm font-bold text-neutral-900">
                {updateCart.isPending ? '...' : formatNumber(inCartQuantity)}
              </span>
              <button
                type="button"
                onClick={handleIncrement}
                disabled={inCartQuantity >= max || updateCart.isPending}
                aria-label="Increase quantity in cart"
                className="flex size-9 items-center justify-center text-brand-600 hover:bg-brand-50 disabled:opacity-40 transition-colors"
              >
                <Plus className="size-4" />
              </button>
            </div>
          </div>

          <LinkButton
            to={paths.cart()}
            fullWidth
            size="lg"
            className="flex items-center justify-center gap-2 font-bold shadow-sm"
          >
            View Cart & Checkout
            <ArrowRight className="size-5" />
          </LinkButton>
        </div>
      )}
    </div>
  );
}

/**
 * The image gallery — main image + thumbnails + lightbox.
 */
function ProductGallery({
  product,
  selectedVariant,
}: {
  product: ProductDetail;
  selectedVariant: ProductVariant | null;
}) {
  const images = useMemo(() => {
    const productImages = product.images.filter((img) => img.variant_id === null);
    const variantImage = selectedVariant?.image;
    if (variantImage) {
      return [variantImage, ...productImages];
    }
    return productImages;
  }, [product.images, selectedVariant]);

  const [activeIndex, setActiveIndex] = useState(0);
  const [lightboxOpen, setLightboxOpen] = useState(false);
  const active = images[activeIndex] ?? images[0];

  useEffect(() => {
    // Switching variant switches the gallery to its image when it has one.
    if (selectedVariant?.image && images.findIndex((img) => img.id === selectedVariant.image?.id) !== -1) {
      setActiveIndex(images.findIndex((img) => img.id === selectedVariant.image?.id));
    }
  }, [selectedVariant, images]);

  if (images.length === 0 || !active) {
    return (
      <div className="flex aspect-square items-center justify-center rounded-lg bg-neutral-100">
        <ImageOff className="size-10 text-neutral-300" aria-hidden="true" />
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-3">
      <button
        type="button"
        onClick={() => setLightboxOpen(true)}
        className="relative overflow-hidden rounded-lg bg-neutral-100"
        aria-label="Zoom image"
      >
        <SmartImage
          src={active.url}
          alt={active.alt_text ?? product.name}
          aspectRatio="1/1"
          className="w-full"
          imgClassName="object-contain"
        />
      </button>

      {images.length > 1 && (
        <div className="flex gap-2 overflow-x-auto pb-2">
          {images.map((image, index) => (
            <button
              key={image.id}
              type="button"
              onClick={() => setActiveIndex(index)}
              aria-label={`Image ${index + 1}`}
              className={cn(
                'size-16 shrink-0 overflow-hidden rounded-md border-2 transition-colors',
                index === activeIndex ? 'border-brand-600' : 'border-transparent',
              )}
            >
              <SmartImage src={image.url} alt="" aspectRatio="1/1" className="size-full" />
            </button>
          ))}
        </div>
      )}

      {lightboxOpen && (
        <Lightbox
          images={images}
          initialIndex={activeIndex}
          onClose={() => setLightboxOpen(false)}
          productName={product.name}
        />
      )}
    </div>
  );
}

/**
 * The fullscreen image viewer.
 */
function Lightbox({
  images,
  initialIndex,
  onClose,
  productName,
}: {
  images: ProductDetail['images'];
  initialIndex: number;
  onClose: () => void;
  productName: string;
}) {
  const [index, setIndex] = useState(initialIndex);

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        onClose();
      }
      if (event.key === 'ArrowLeft') {
        setIndex((i) => (i - 1 + images.length) % images.length);
      }
      if (event.key === 'ArrowRight') {
        setIndex((i) => (i + 1) % images.length);
      }
    };

    document.addEventListener('keydown', onKeyDown);
    return () => document.removeEventListener('keydown', onKeyDown);
  }, [images.length, onClose]);

  const image = images[index];
  if (!image) {
    return null;
  }

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Image preview"
      className="fixed inset-0 z-modal flex items-center justify-center bg-black/90"
      onClick={onClose}
    >
      <div className="relative max-h-full max-w-full p-4" onClick={(e) => e.stopPropagation()}>
        <img
          src={resolveMediaUrl(image.url)}
          alt={image.alt_text ?? productName}
          className="max-h-[85vh] max-w-full object-contain"
        />

        {images.length > 1 && (
          <>
            <button
              type="button"
              onClick={() => setIndex((i) => (i - 1 + images.length) % images.length)}
              aria-label="Previous image"
              className="absolute start-4 top-1/2 -translate-y-1/2 rounded-full bg-white/20 p-3 text-white backdrop-blur-sm transition-colors hover:bg-white/30"
            >
              ←
            </button>
            <button
              type="button"
              onClick={() => setIndex((i) => (i + 1) % images.length)}
              aria-label="Next image"
              className="absolute end-4 top-1/2 -translate-y-1/2 rounded-full bg-white/20 p-3 text-white backdrop-blur-sm transition-colors hover:bg-white/30"
            >
              →
            </button>
          </>
        )}

        <button
          type="button"
          onClick={onClose}
          aria-label="Close"
          className="absolute end-4 top-4 rounded-full bg-white/20 p-3 text-white backdrop-blur-sm transition-colors hover:bg-white/30"
        >
          ×
        </button>

        {images.length > 1 && (
          <p className="mt-4 text-center text-sm text-white/80">
            {formatNumber(index + 1)} of {formatNumber(images.length)}
          </p>
        )}
      </div>
    </div>
  );
}

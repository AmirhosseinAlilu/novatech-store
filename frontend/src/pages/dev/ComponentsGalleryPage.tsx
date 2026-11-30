import { useState } from 'react';
import { useProducts } from '@/features/products/queries';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { Badge } from '@/components/ui/Badge';
import { Skeleton } from '@/components/ui/Skeleton';
import { Spinner } from '@/components/ui/Spinner';
import { Price } from '@/components/common/Price';
import { Rating } from '@/components/common/Rating';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Pagination } from '@/components/common/Pagination';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { SmartImage } from '@/components/common/SmartImage';
import { Ltr } from '@/components/common/Ltr';
import { Dialog } from '@/components/ui/Dialog';
import { Drawer } from '@/components/ui/Drawer';
import { toastStore } from '@/stores/toastStore';
import { formatPrice, formatNumber, formatDate, formatPercent, toLatinDigits } from '@/lib/formatters';

/**
 * The component gallery — every shared piece, every state it can be in.
 *
 * DEV only, gated at the router level so it is absent from the production
 * build. The API check panel at the bottom calls the real listing endpoint
 * through the real stack so the envelope, the pagination meta, and the card
 * shape are verified against live data, not a mock.
 */
export default function ComponentsGalleryPage() {
  const [dialogOpen, setDialogOpen] = useState(false);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [apiPage, setApiPage] = useState(1);
  const { data, isPending, isError, refetch } = useProducts({ per_page: 4, page: apiPage });

  return (
    <Container className="py-8">
      <h1 className="mb-8 text-3xl font-bold">Component gallery</h1>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Buttons</h2>
        <Card className="p-6">
          <div className="flex flex-wrap items-center gap-3">
            <Button>Primary</Button>
            <Button variant="secondary">Secondary</Button>
            <Button variant="ghost">Ghost</Button>
            <Button variant="danger">Danger</Button>
            <Button loading>Loading</Button>
            <Button disabled>Disabled</Button>
            <Button size="sm">Small</Button>
            <Button size="lg">Large</Button>
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Inputs</h2>
        <Card className="max-w-md p-6">
          <div className="flex flex-col gap-4">
            <div>
              <label className="mb-1 block text-sm font-medium">Normal</label>
              <Input placeholder="Enter your email address" />
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium">Invalid</label>
              <Input placeholder="Invalid input" invalid />
              <p className="mt-1 text-xs text-danger-600">This field is required</p>
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium">LTR</label>
              <Input placeholder="email@example.com" ltr />
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium">Disabled</label>
              <Input placeholder="Disabled" disabled />
            </div>
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Badges</h2>
        <Card className="p-6">
          <div className="flex flex-wrap gap-3">
            <Badge>Neutral</Badge>
            <Badge variant="brand">Brand</Badge>
            <Badge variant="success">Success</Badge>
            <Badge variant="warning">Warning</Badge>
            <Badge variant="danger">Danger</Badge>
            <Badge variant="outline">Outline</Badge>
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Feedback</h2>
        <Card className="p-6">
          <div className="flex flex-wrap gap-8">
            <div>
              <p className="mb-2 text-sm font-medium">Spinner</p>
              <Spinner className="size-8 text-brand-600" />
            </div>
            <div>
              <p className="mb-2 text-sm font-medium">Skeleton</p>
              <Skeleton className="h-8 w-48" />
            </div>
            <div>
              <p className="mb-2 text-sm font-medium">Toasts</p>
              <div className="flex gap-2">
                <Button size="sm" onClick={() => toastStore.getState().success('Operation succeeded')}>Success</Button>
                <Button size="sm" variant="danger" onClick={() => toastStore.getState().error('An error occurred')}>Error</Button>
                <Button size="sm" variant="secondary" onClick={() => toastStore.getState().info('Info notice')}>Info</Button>
              </div>
            </div>
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Price & Rating</h2>
        <Card className="p-6">
          <div className="flex flex-col gap-4">
            <Price price={49900} compareAt={59900} discountPercent={17} size="lg" />
            <Price price={1999} size="sm" />
            <Price price={8900} compareAt={8900} discountPercent={0} size="md" />
            <Rating average={4.5} count={12} />
            <Rating average={3} count={5} size="sm" />
            <Rating average={5} />
            <Rating average={null} />
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Navigation</h2>
        <Card className="p-6">
          <div className="flex flex-col gap-6">
            <Breadcrumb items={[
              { label: 'Home', href: '/' },
              { label: 'Electronics', href: '/category/mobile' },
              { label: 'Samsung Galaxy' },
            ]} />
            <Pagination currentPage={2} lastPage={10} />
            <Pagination currentPage={1} lastPage={3} />
            <Pagination currentPage={3} lastPage={3} />
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Media</h2>
        <Card className="p-6">
          <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
            <SmartImage
              src="https://picsum.photos/400/300"
              alt="Sample image"
              aspectRatio="4/3"
            />
            <SmartImage
              src="/broken-url.jpg"
              alt="Broken image"
              aspectRatio="4/3"
            />
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Empty & Error</h2>
        <Card className="p-6">
          <div className="grid gap-8 md:grid-cols-2">
            <EmptyState
              title="No items found"
              description="Try adjusting your filters or search query."
            />
            <ErrorState
              title="Loading error"
              description="Connection failed."
              onRetry={() => toastStore.getState().info('Retrying...')}
            />
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Overlays</h2>
        <Card className="p-6">
          <div className="flex gap-3">
            <Button onClick={() => setDialogOpen(true)}>Dialog</Button>
            <Button variant="secondary" onClick={() => setDrawerOpen(true)}>Drawer</Button>
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">Typography & Formatters</h2>
        <Card className="p-6">
          <div className="flex flex-col gap-3">
            <p>Price: {formatPrice(49900)}</p>
            <p>Number: {formatNumber(1234567)}</p>
            <p>Date: {formatDate(new Date())}</p>
            <p>Percent: {formatPercent(18)}</p>
            <p>Digits: {toLatinDigits('۱۲۳۴۵۶۷۸۹۰')}</p>
            <p>LTR: <Ltr>SKU-12345-ABC</Ltr> and <Ltr>email@example.com</Ltr></p>
          </div>
        </Card>
      </section>

      {/* -------------------------------------------------------------- */}
      <section className="mb-12">
        <h2 className="mb-4 text-xl font-semibold">API check</h2>
        <Card className="p-6">
          <p className="mb-4 text-sm text-neutral-600">
            Calls GET /products?per_page=4 through the real stack — envelope,
            pagination meta, card shape.
          </p>

          {isPending && (
            <div className="flex flex-col gap-3">
              <Skeleton className="h-24 w-full" />
              <Skeleton className="h-24 w-full" />
            </div>
          )}

          {isError && (
            <ErrorState
              title="Failed to load products"
              description="Could not reach the API."
              onRetry={() => refetch()}
            />
          )}

          {data && data.data && (
            <div className="flex flex-col gap-4">
              <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                {data.data.map((product) => (
                  <Card key={product.id} className="p-4">
                    <SmartImage
                      src={product.primary_image?.url ?? '/placeholder.jpg'}
                      alt={product.primary_image?.alt_text ?? product.name}
                      aspectRatio="4/3"
                    />
                    <h3 className="mt-3 text-sm font-medium">{product.name}</h3>
                    <Price
                      price={product.price.min_cents}
                      compareAt={product.price.compare_at_min_cents}
                      discountPercent={product.price.discount_percent}
                      size="sm"
                      className="mt-2"
                    />
                  </Card>
                ))}
              </div>

              <div className="flex items-center justify-between border-t border-neutral-200 pt-4">
                <p className="text-sm text-neutral-500">
                  Page {formatNumber(data.meta.current_page)} of {formatNumber(data.meta.last_page)} — {formatNumber(data.meta.total)} products
                </p>
                <div className="flex gap-2">
                  <Button
                    size="sm"
                    variant="secondary"
                    disabled={data.meta.current_page <= 1}
                    onClick={() => setApiPage((p) => p - 1)}
                  >
                    Previous
                  </Button>
                  <Button
                    size="sm"
                    variant="secondary"
                    disabled={data.meta.current_page >= data.meta.last_page}
                    onClick={() => setApiPage((p) => p + 1)}
                  >
                    Next
                  </Button>
                </div>
              </div>
            </div>
          )}
        </Card>
      </section>

      {/* Overlays */}
      <Dialog open={dialogOpen} onClose={() => setDialogOpen(false)} title="Dialog title">
        <p>Dialog content goes here.</p>
      </Dialog>

      <Drawer open={drawerOpen} onClose={() => setDrawerOpen(false)} title="Drawer title">
        <p>Drawer content goes here.</p>
      </Drawer>
    </Container>
  );
}

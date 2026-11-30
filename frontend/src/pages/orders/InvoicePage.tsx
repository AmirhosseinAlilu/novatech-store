import { useNavigate, useParams } from 'react-router';
import { useOrderInvoice } from '@/features/orders/queries';
import { Seo } from '@/components/common/Seo';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Skeleton } from '@/components/ui/Skeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { Ltr } from '@/components/common/Ltr';
import { formatDate, formatNumber, formatPrice } from '@/lib/formatters';
import { ApiError } from '@/lib/http';
import { ArrowLeft, Printer } from 'lucide-react';

/**
 * The invoice — a printable document, not a page.
 *
 * Everything it shows comes from the order's own snapshots and the seller
 * config, so an invoice from a year ago still prints the way it did then —
 * product edits and address changes since do not rewrite history.
 */
export default function InvoicePage() {
  const { orderNumber } = useParams<{ orderNumber: string }>();
  const navigate = useNavigate();
  const { data: invoice, isPending, isError, error, refetch } = useOrderInvoice(orderNumber);

  if (isPending) {
    return (
      <div className="mx-auto max-w-3xl p-8">
        <Skeleton className="h-64 w-full" />
      </div>
    );
  }

  if (isError) {
    const apiError = error as unknown as ApiError;
    const notAvailable = apiError?.status === 409;
    return (
      <div className="mx-auto max-w-3xl p-8">
        <ErrorState
          title={notAvailable ? 'Invoice unavailable for this order' : 'Failed to load invoice'}
          description={notAvailable ? 'Invoices are only issued for paid orders.' : undefined}
          onRetry={notAvailable ? undefined : () => refetch()}
        />
        <div className="mt-4 text-center">
          <Button variant="ghost" onClick={() => navigate(`/orders/${orderNumber}`)}>
            Back to Order
          </Button>
        </div>
      </div>
    );
  }

  if (!invoice) return null;

  const print = () => window.print();

  return (
    <>
      <Seo title={`Invoice ${invoice.invoice_number}`} noindex />

      {/* Print rules — the document is A4 when it hits paper. */}
      <style>{`
        @page { size: A4; margin: 16mm; }
        @media print {
          .invoice-controls { display: none !important; }
          body { background: #fff !important; }
          .invoice-doc { box-shadow: none !important; border: none !important; }
          .invoice-doc table { page-break-inside: auto; }
          .invoice-doc tr { page-break-inside: avoid; page-break-after: auto; }
          .invoice-doc thead { display: table-header-group; }
          .invoice-doc .totals-block { page-break-inside: avoid; }
        }
      `}</style>

      <div className="mx-auto max-w-3xl px-4 py-6 print:px-0 print:py-0">
        {/* Controls — hidden when printing */}
        <div className="invoice-controls mb-4 flex items-center justify-between">
          <Button variant="ghost" onClick={() => navigate(`/orders/${orderNumber}`)}>
            <ArrowLeft className="size-4" aria-hidden="true" />
            Back to Order
          </Button>
          <Button onClick={print}>
            <Printer className="size-4" aria-hidden="true" />
            Print / Save PDF
          </Button>
        </div>

        {/* The document */}
        <Card className="invoice-doc border-neutral-300 p-8">
          {invoice.refunded && (
            <p className="mb-4 rounded bg-warning-50 p-3 text-center text-sm font-medium text-warning-800">
              This order has been refunded.
            </p>
          )}

          {/* Header */}
          <div className="mb-8 flex items-start justify-between border-b-2 border-neutral-200 pb-6">
            <div>
              <h1 className="text-2xl font-bold">Sales Invoice</h1>
              <p className="mt-1 text-sm text-neutral-600">
                <Ltr className="font-mono">{invoice.invoice_number}</Ltr>
              </p>
            </div>
            <div className="text-end text-sm">
              <p className="font-medium">{invoice.seller.name}</p>
              <p className="text-neutral-600">{invoice.seller.legal_name}</p>
              {invoice.seller.address && <p className="text-neutral-600">{invoice.seller.address}</p>}
              {invoice.seller.phone && <p className="text-neutral-600"><Ltr>{invoice.seller.phone}</Ltr></p>}
            </div>
          </div>

          {/* Parties */}
          <div className="mb-6 grid gap-4 sm:grid-cols-2">
            <div>
              <h2 className="mb-2 text-sm font-bold text-neutral-700">Seller</h2>
              <dl className="text-sm">
                <dt className="inline font-medium">Name: </dt>
                <dd className="inline">{invoice.seller.name}</dd>
                {invoice.seller.economic_code && (
                  <>
                    <dt className="mt-1 block text-xs text-neutral-500">Tax ID</dt>
                    <dd className="text-sm"><Ltr>{invoice.seller.economic_code}</Ltr></dd>
                  </>
                )}
                {invoice.seller.national_id && (
                  <>
                    <dt className="mt-1 block text-xs text-neutral-500">Registration ID</dt>
                    <dd className="text-sm"><Ltr>{invoice.seller.national_id}</Ltr></dd>
                  </>
                )}
              </dl>
            </div>
            <div>
              <h2 className="mb-2 text-sm font-bold text-neutral-700">Bill To</h2>
              <dl className="text-sm">
                <dt className="inline font-medium">Name: </dt>
                <dd className="inline">{invoice.buyer.name}</dd>
                <dt className="mt-1 block text-xs text-neutral-500">Phone</dt>
                <dd className="text-sm"><Ltr>{invoice.buyer.phone}</Ltr></dd>
                <dt className="mt-1 block text-xs text-neutral-500">Address</dt>
                <dd className="text-sm">
                  {invoice.buyer.address_line}, {invoice.buyer.city}, {invoice.buyer.province}
                  {invoice.buyer.postal_code && `, ZIP ${invoice.buyer.postal_code}`}
                </dd>
              </dl>
            </div>
          </div>

          {/* Meta */}
          <div className="mb-6 flex gap-6 text-sm">
            <p><strong>Issue Date:</strong> <time dateTime={invoice.issued_at ?? undefined}>{formatDate(invoice.issued_at)}</time></p>
          </div>

          {/* Items */}
          <table className="mb-6 w-full border-collapse text-sm">
            <thead>
              <tr className="border-b-2 border-neutral-300 bg-neutral-50">
                <th className="px-2 py-2 text-start font-medium">#</th>
                <th className="px-2 py-2 text-start font-medium">Item Description</th>
                <th className="px-2 py-2 text-center font-medium">Qty</th>
                <th className="px-2 py-2 text-end font-medium">Unit Price</th>
                <th className="px-2 py-2 text-end font-medium">Discount</th>
                <th className="px-2 py-2 text-end font-medium">Total</th>
              </tr>
            </thead>
            <tbody>
              {invoice.items.map((item, i) => (
                <tr key={i} className="border-b border-neutral-200">
                  <td className="px-2 py-2">{formatNumber(i + 1)}</td>
                  <td className="px-2 py-2">
                    {item.name}
                    {item.variant_label ? ` — ${item.variant_label}` : ''}
                    <div className="text-xs text-neutral-500"><Ltr>{item.sku}</Ltr></div>
                  </td>
                  <td className="px-2 py-2 text-center">{formatNumber(item.quantity)}</td>
                  <td className="px-2 py-2 text-end">{formatPrice(item.unit_price)}</td>
                  <td className="px-2 py-2 text-end">
                    {item.line_discount + item.coupon_discount > 0
                      ? `−${formatPrice(item.line_discount + item.coupon_discount)}`
                      : '—'}
                  </td>
                  <td className="px-2 py-2 text-end font-medium">{formatPrice(item.line_total)}</td>
                </tr>
              ))}
            </tbody>
          </table>

          {/* Totals — keep together on one page */}
          <div className="totals-block ms-auto w-64 border-t-2 border-neutral-300 pt-4 text-sm">
            <dl>
              <div className="flex justify-between py-1">
                <dt>Subtotal</dt>
                <dd>{formatPrice(invoice.totals.subtotal)}</dd>
              </div>
              {invoice.totals.product_discount_total > 0 && (
                <div className="flex justify-between py-1">
                  <dt>Item Discounts</dt>
                  <dd>−{formatPrice(invoice.totals.product_discount_total)}</dd>
                </div>
              )}
              {invoice.totals.coupon_discount_total > 0 && (
                <div className="flex justify-between py-1">
                  <dt>Promo Code{invoice.totals.coupon_code ? ` (${invoice.totals.coupon_code})` : ''}</dt>
                  <dd>−{formatPrice(invoice.totals.coupon_discount_total)}</dd>
                </div>
              )}
              <div className="flex justify-between py-1">
                <dt>Shipping</dt>
                <dd>{invoice.totals.shipping_total === 0 ? 'Free' : formatPrice(invoice.totals.shipping_total)}</dd>
              </div>
              {invoice.totals.tax_total > 0 && (
                <div className="flex justify-between py-1">
                  <dt>Tax</dt>
                  <dd>{formatPrice(invoice.totals.tax_total)}</dd>
                </div>
              )}
              <div className="flex justify-between border-t-2 border-neutral-300 py-2 font-bold">
                <dt>Grand Total</dt>
                <dd>{formatPrice(invoice.totals.grand_total)}</dd>
              </div>
            </dl>
          </div>

          {/* Payment */}
          {invoice.payment && (
            <div className="mt-6 border-t border-neutral-200 pt-4 text-sm">
              <h2 className="mb-1 font-bold">Payment Details</h2>
              <p>
                Method: {invoice.payment.method}
                {invoice.payment.paid_at && ` · Date: ${formatDate(invoice.payment.paid_at)}`}
                {invoice.payment.masked_reference && ` · Reference: ${invoice.payment.masked_reference}`}
              </p>
            </div>
          )}

          {/* Footer */}
          {invoice.footer_note && (
            <div className="mt-8 border-t border-neutral-200 pt-4 text-xs text-neutral-500">
              {invoice.footer_note}
            </div>
          )}
        </Card>
      </div>
    </>
  );
}

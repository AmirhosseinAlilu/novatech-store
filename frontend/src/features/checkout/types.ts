/**
 * The checkout API shapes — Phase 9.
 *
 * The server is the only source of truth for every number here. A component
 * never multiplies a price by a quantity — it renders what /checkout/summary
 * and the order endpoints already computed.
 */

export interface Province {
  id: number;
  name: string;
  slug: string;
}

export interface City {
  id: number;
  name: string;
}

export interface Address {
  id: number;
  recipient_name: string;
  recipient_phone: string;
  province: { id: number; name: string };
  city: { id: number; name: string };
  address_line: string;
  postal_code: string;
  plaque: string | null;
  unit: string | null;
  is_default: boolean;
}

export interface AddressPayload {
  recipient_name: string;
  recipient_phone: string;
  province_id: number;
  city_id: number;
  address_line: string;
  postal_code: string;
  plaque?: string | null;
  unit?: string | null;
  is_default?: boolean;
}

export interface ShippingOption {
  code: string;
  name: string;
  description: string | null;
  cost: number | null;
  free_over: number | null;
  estimated_days_min: number | null;
  estimated_days_max: number | null;
  available: boolean;
}

export interface SummaryLine {
  variant_id: number;
  product: {
    id: number;
    name: string;
    slug: string;
    image: { url: string; alt: string | null } | null;
    brand: string | null;
  } | null;
  variant: {
    sku: string | null;
    attributes: Array<{ name: string | null; value: string }>;
  };
  quantity: number;
  unit_price: number | null;
  original_unit_price: number | null;
  discount_percent: number | null;
  line_subtotal?: number;
  line_discount?: number;
  line_total: number | null;
  coupon_discount?: number;
  tax_amount?: number;
  in_stock: boolean;
  available_quantity: number | null;
  max_quantity: number | null;
  blocking_issues: Array<{ code: string; available?: number }>;
  warnings: Array<{ code: string; from?: number; to?: number }>;
}

export interface CheckoutSummary {
  lines: SummaryLine[];
  subtotal: number;
  product_discount_total: number;
  coupon_code: string | null;
  coupon_discount_total: number;
  coupon_error: string | null;
  shipping_total: number;
  tax_total: number;
  grand_total: number;
  shipping_options: ShippingOption[];
  has_blocking_issues: boolean;
  open_orders_count: number;
}

export interface OrderItem {
  id: number;
  product_id: number;
  variant_id: number;
  product_name: string;
  variant_label: string | null;
  sku: string;
  quantity: number;
  unit_price: number;
  original_unit_price: number;
  line_subtotal: number;
  line_discount: number;
  coupon_discount: number;
  tax_amount: number;
  line_total: number;
}

export interface OrderPayment {
  id: number;
  gateway: string;
  amount: number;
  status: string;
  reference: string;
  paid_at: string | null;
}

export interface Order {
  id: number;
  number: string;
  status: string;
  currency: string;
  subtotal: number;
  product_discount_total: number;
  coupon_discount_total: number;
  coupon_code: string | null;
  shipping_total: number;
  tax_total: number;
  grand_total: number;
  shipping: {
    method_code: string | null;
    method_name: string | null;
    cost: number;
  };
  address: {
    recipient_name: string;
    recipient_phone: string;
    province: string;
    city: string;
    address_line: string;
    postal_code: string;
    plaque: string | null;
    unit: string | null;
  };
  customer: { name: string; email: string | null; phone: string | null };
  customer_note: string | null;
  expires_at: string | null;
  placed_at: string | null;
  paid_at: string | null;
  items?: OrderItem[];
  payments?: OrderPayment[];
}

export interface PaymentRedirect {
  url: string;
  method: 'GET' | 'POST' | string;
  fields?: Record<string, string>;
}

export interface InitiatePaymentResult {
  payment: { id: number; reference: string; amount: number };
  redirect: PaymentRedirect;
}

export interface MockPaymentInfo {
  amount: number;
  order_number: string;
  reference: string;
}

/**
 * The structured codes a checkout error can carry — the message field of a
 * 422 error is the code, and the SPA maps it to the right user-facing message.
 */
export type CheckoutErrorCode =
  | 'cart_empty'
  | 'cart_has_issues'
  | 'coupon_not_found'
  | 'coupon_inactive'
  | 'coupon_not_started'
  | 'coupon_expired'
  | 'coupon_min_order_not_met'
  | 'coupon_usage_limit_reached'
  | 'coupon_user_limit_reached'
  | 'coupon_not_applicable'
  | 'address_required'
  | 'shipping_method_unavailable'
  | 'insufficient_stock'
  | 'totals_changed'
  | 'too_many_open_orders'
  | 'idempotency_key_required'
  | 'idempotency_key_reused'
  | 'cannot_pay'
  | 'cannot_cancel';

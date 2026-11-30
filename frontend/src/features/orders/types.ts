/**
 * The orders API shapes — Phase 10.
 *
 * All numbers come from the server's snapshots — the frontend renders, it
 * never recomputes.
 */

export type OrderStatusGroup =
  | 'all'
  | 'open'
  | 'processing'
  | 'shipped'
  | 'delivered'
  | 'cancelled'
  | 'refunded';

export interface OrderListItem {
  number: string;
  status: string;
  status_label: string;
  grand_total: number;
  items_count: number;
  items_preview: Array<{ name: string; image_url: string | null }>;
  placed_at: string | null;
  expires_at: string | null;
  can_pay: boolean;
  can_cancel: boolean;
}

export interface OrderListMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
  counts: Record<string, number>;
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
  product_slug: string | null;
  image_url: string | null;
  attributes: Array<{ name: string | null; value: string }> | null;
}

export interface OrderPayment {
  status: string;
  gateway: string;
  amount: number;
  paid_at: string | null;
  attempts_count: number;
}

export interface TimelineStep {
  code: string;
  reached_at: string | null;
  reason?: string;
}

export interface Shipment {
  carrier: string | null;
  tracking_code: string | null;
  shipped_at: string | null;
  delivered_at: string | null;
}

export interface OrderDetail {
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
  items: OrderItem[];
  payment: OrderPayment | null;
  timeline: TimelineStep[];
  shipment: Shipment | null;
  can_pay: boolean;
  can_cancel: boolean;
  invoice_available: boolean;
  can_request_return?: boolean;
  refunded_total?: number;
  net_total?: number;
  refund_state?: 'none' | 'partial' | 'full';
  delivered_at?: string | null;
  returns?: Array<{
    id: number;
    number: string;
    status: string;
    status_label: string;
    created_at: string;
  }>;
}

export interface Invoice {
  invoice_number: string;
  issued_at: string | null;
  refunded: boolean;
  seller: {
    name: string;
    legal_name: string;
    economic_code: string;
    national_id: string;
    address: string;
    phone: string;
    email: string;
    website: string;
  };
  buyer: {
    name: string;
    phone: string;
    province: string;
    city: string;
    address_line: string;
    postal_code: string;
  };
  items: Array<{
    name: string;
    variant_label: string | null;
    sku: string;
    quantity: number;
    unit_price: number;
    line_discount: number;
    coupon_discount: number;
    line_total: number;
  }>;
  totals: {
    subtotal: number;
    product_discount_total: number;
    coupon_discount_total: number;
    coupon_code: string | null;
    shipping_total: number;
    tax_total: number;
    grand_total: number;
  };
  payment: {
    method: string;
    paid_at: string | null;
    masked_reference: string;
  } | null;
  footer_note: string;
}

/**
 * The cart/wishlist/compare API response shapes — Phase 8.
 */

export interface CartProduct {
  id: number;
  name: string;
  slug: string;
  image: { url: string; alt: string | null } | null;
  brand: string | null;
}

export interface CartVariant {
  sku: string;
  attributes: Array<{ name: string; value: string }>;
}

export interface CartLine {
  variant_id: number;
  product: CartProduct | null;
  variant: CartVariant;
  quantity: number;
  unit_price: number | null;
  original_unit_price: number | null;
  discount_percent: number | null;
  line_total: number | null;
  in_stock: boolean;
  available_quantity: number | null;
  max_quantity: number | null;
  blocking_issues: Array<{ code: string; available?: number }>;
  warnings: Array<{ code: string; from?: number; to?: number }>;
}

export interface CartSummary {
  lines_count: number;
  total_quantity: number;
  subtotal: number;
  discount_total: number;
  total: number;
  has_blocking_issues: boolean;
}

export interface CartPayload {
  lines: CartLine[];
  summary: CartSummary;
}

export interface MergeReport {
  merged: number;
  adjusted: Array<{
    variant_id: number;
    requested: number;
    applied: number;
    reason: string;
  }>;
  rejected: Array<{ variant_id: number; reason: string }>;
}

export interface SanitizeReport {
  removed: number;
  clamped: number;
}

export interface WishlistIdsResponse {
  product_ids: number[];
}

export interface CompareProduct {
  id: number;
  name: string;
  slug: string;
  image: { url: string; alt: string | null } | null;
  brand: string | null;
  min_price_cents: number | null;
  rating_avg: number | null;
  rating_count: number | null;
}

export interface CompareRow {
  key: string;
  label: string;
  group: string;
  values: Record<string, string | number | null>;
  is_different: boolean;
}

export interface CompareResponse {
  products: CompareProduct[];
  rows: CompareRow[];
}

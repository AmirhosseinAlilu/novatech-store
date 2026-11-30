/**
 * The wishlist API response shapes — Phase 8.
 */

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

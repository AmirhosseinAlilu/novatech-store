import type { User } from '@/features/auth/types';

/**
 * The admin shell's bootstrap payload — what `/admin/me` returns.
 *
 * `permissions` is the flat list of names the backend reports for the
 * actor; `roles` are the named staff bundles whose permission set exactly
 * matches the actor's held set (`admin` for a real admin, `order_manager`
 * for a support user whose pivot matches the bundle, …).
 */
export interface AdminMe {
  user: User;
  permissions: string[];
  roles: string[];
}

/** One staff bundle as `/admin/roles` lists it. */
export interface AdminRole {
  slug: string;
  label: string;
  permissions: string[];
  assignable: boolean;
  is_role: boolean;
}

export interface DashboardSummary {
  revenue: number;
  refunded_total: number;
  orders_count: Record<string, number>;
  avg_order_value: number | null;
  new_customers: number;
  customers_total: number;
  products: {
    published: number;
    draft: number;
    trashed: number;
  };
  low_stock_count: number;
}

export interface DashboardSalesBucket {
  date: string;
  revenue: number;
  orders_count: number;
}

export interface DashboardRecentOrder {
  id: number;
  number: string;
  customer: string;
  status: string;
  grand_total: number;
  paid: string | null;
  placed: string;
}

export interface DashboardLowStockItem {
  variant_id: number;
  product_id: number;
  sku: string;
  product_name: string;
  stock: number;
  reserved: number;
  available: number;
  threshold: number;
}

export interface DashboardBestSellerItem {
  product_id: number;
  product_name: string;
  units_sold: number;
  revenue: number;
}

export interface AdminProductItem {
  id: number;
  name: string;
  slug: string;
  status: 'active' | 'draft' | 'archived';
  is_featured: boolean;
  min_price_cents: number;
  max_price_cents: number;
  variants_count?: number;
  total_stock?: number;
  brand?: { id: number; name: string } | null;
  categories?: Array<{ id: number; name: string }>;
  primary_image?: { url: string; alt?: string } | null;
  published_at?: string | null;
  created_at: string;
  updated_at: string;
}

export interface AdminOrderItem {
  id: number;
  number: string;
  status: string;
  status_label: string;
  customer_name: string;
  customer_email: string;
  customer_phone: string;
  grand_total: number;
  currency: string;
  placed_at?: string | null;
  paid_at?: string | null;
  cancelled_at?: string | null;
  created_at: string;
}

export interface AdminUserItem {
  id: number;
  name: string;
  email: string;
  role: string;
  verified_phone_masked?: string | null;
  has_verified_phone: boolean;
  email_verified_at?: string | null;
  created_at?: string | null;
  updated_at?: string | null;
}

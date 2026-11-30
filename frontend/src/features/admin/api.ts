import { http } from '@/lib/http';
import type { ApiResponse } from '@/types/api';
import type {
  AdminMe,
  AdminRole,
  DashboardSummary,
  DashboardRecentOrder,
  DashboardLowStockItem,
  DashboardBestSellerItem,
  AdminProductItem,
  AdminOrderItem,
  AdminUserItem,
} from './types';

/**
 * The admin shell's API surface.
 */
export const adminApi = {
  /**
   * The actor's admin identity card. The shell asks this once and caches it
   * hard — nav items, route guards and the "back to store" menu all read
   * from the answer.
   */
  me: () =>
    http.get<ApiResponse<AdminMe>>('/admin/me').then((res) =>
      res.data.success ? res.data.data : null,
    ),

  /**
   * The staff role bundles with per-actor assignability. The user editor's
   * role selector reads `assignable` to disable what the actor may not grant.
   */
  roles: () =>
    http.get<ApiResponse<AdminRole[]>>('/admin/roles').then((res) =>
      res.data.success ? res.data.data : [],
    ),

  // Dashboard
  getDashboardSummary: (range = '30d') =>
    http
      .get<ApiResponse<DashboardSummary>>('/admin/dashboard/summary', { params: { range } })
      .then((res) => (res.data.success ? res.data.data : null)),

  getRecentOrders: () =>
    http
      .get<ApiResponse<DashboardRecentOrder[]>>('/admin/dashboard/recent-orders')
      .then((res) => (res.data.success ? res.data.data : [])),

  getLowStock: () =>
    http
      .get<ApiResponse<DashboardLowStockItem[]>>('/admin/dashboard/low-stock')
      .then((res) => (res.data.success ? res.data.data : [])),

  getBestSellers: (range = '30d') =>
    http
      .get<ApiResponse<DashboardBestSellerItem[]>>('/admin/dashboard/best-sellers', { params: { range } })
      .then((res) => (res.data.success ? res.data.data : [])),

  // Products
  getProducts: (params?: { page?: number; per_page?: number; search?: string; status?: string }) =>
    http
      .get<{ data: AdminProductItem[]; meta?: { current_page: number; last_page: number; total: number } }>(
        '/admin/products',
        { params },
      )
      .then((res) => res.data),

  toggleProductPublish: (id: number, mode: 'publish' | 'unpublish') =>
    http.post(`/admin/products/${id}/${mode}`),

  deleteProduct: (id: number) => http.delete(`/admin/products/${id}`),

  // Orders
  getOrders: (params?: { page?: number; per_page?: number; status?: string; number?: string; customer?: string }) =>
    http
      .get<{ data: AdminOrderItem[]; meta?: { current_page: number; last_page: number; total: number } }>(
        '/admin/orders',
        { params },
      )
      .then((res) => res.data),

  transitionOrderStatus: (id: number | string, status: string, note?: string) =>
    http.post(`/admin/orders/${id}/transition`, { status, note }),

  // Users
  getUsers: (params?: { page?: number; per_page?: number; search?: string; role?: string }) =>
    http
      .get<{ data: AdminUserItem[]; meta?: { current_page: number; last_page: number; total: number } }>(
        '/admin/users',
        { params },
      )
      .then((res) => res.data),
};

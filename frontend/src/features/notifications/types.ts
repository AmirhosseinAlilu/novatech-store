/**
 * The bell's data — the notification list's shape.
 */

export interface ShopNotification {
  id: string;
  type: string;
  title: string;
  body: string;
  url: string | null;
  data: { order_number?: string };
  read_at: string | null;
  created_at: string;
}

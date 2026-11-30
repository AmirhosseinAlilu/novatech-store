/**
 * The auth feature's shapes — the current user and its role.
 *
 * The backend's User model is what /api/v1/auth/me returns. `role` is the
 * enum the admin guard checks; a customer is the default and the only role
 * the public registration can produce.
 */
export interface User {
  id: number;
  name: string;
  email: string | null;
  verified_phone?: string | null;
  phone_verified_at?: string | null;
  role: 'customer' | 'admin' | 'support';
  email_verified_at: string | null;
  created_at: string;
  updated_at: string;
}

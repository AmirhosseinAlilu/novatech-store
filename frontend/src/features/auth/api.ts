import { csrf, http, requestWithCsrf } from '@/lib/http';
import type { User } from './types';

/**
 * The auth feature's API surface.
 *
 * Everything that speaks to /api/v1/auth lives here — the components ask the
 * queries, the queries ask these functions, and nothing else touches axios.
 */

export const authApi = {
  /**
   * The CSRF cookie Sanctum needs before a state-changing request.
   */
  csrf: () => csrf(),

  /**
   * Sign in with email and password.
   */
  login: (email: string, password: string) =>
    requestWithCsrf<{ data: User }>(
      {
        method: 'POST',
        url: '/auth/login',
        data: { email, password },
      },
      true,
    ).then((res) => res.data.data),

  /**
   * Register a new account.
   */
  register: (name: string, email: string, password: string, passwordConfirmation: string) =>
    requestWithCsrf<{ data: User }>(
      {
        method: 'POST',
        url: '/auth/register',
        data: { name, email, password, password_confirmation: passwordConfirmation },
      },
      true,
    ).then((res) => res.data.data),

  /**
   * Sign the current session out.
   */
  logout: () =>
    requestWithCsrf<{ data: null }>({ method: 'POST', url: '/auth/logout' }).then(() => undefined),

  /**
   * The signed-in user, or 401 for a guest.
   */
  me: () => http.get<{ data: User }>('/auth/me').then((res) => res.data.data),

  /**
   * Request an OTP code for phone-first authentication.
   */
  requestOtp: (phone: string, purpose: 'login' | 'register' = 'login') =>
    requestWithCsrf<{
      data: {
        challenge_id?: string;
        session_id?: string;
        expires_in: number;
        resend_after?: number;
        resend_available_in?: number;
        message?: string;
        debug_code?: string;
      };
    }>({
      method: 'POST',
      url: '/auth/otp/request',
      data: { phone, purpose },
    }).then((res) => {
      const d = res.data.data;
      return {
        session_id: d.challenge_id || d.session_id || '',
        challenge_id: d.challenge_id || d.session_id || '',
        expires_in: d.expires_in,
        resend_available_in: d.resend_after || d.resend_available_in || 120,
        message: d.message || 'Verification code sent.',
        debug_code: d.debug_code,
      };
    }),

  /**
   * Verify an OTP challenge code and issue stateful session.
   */
  verifyOtp: (sessionId: string, code: string, marketingConsent?: boolean) =>
    requestWithCsrf<{
      data: {
        user: User;
        is_new_user: boolean;
      };
    }>({
      method: 'POST',
      url: '/auth/otp/verify',
      data: {
        challenge_id: sessionId,
        session_id: sessionId,
        code,
        ...(marketingConsent !== undefined ? { marketing_consent: marketingConsent } : {}),
      },
    }).then((res) => res.data.data),

  /**
   * Ask for a password reset link.
   */
  forgotPassword: (email: string) =>
    requestWithCsrf<{ data: { data: { message: string } } }>({
      method: 'POST',
      url: '/auth/forgot-password',
      data: { email },
    }).then((res) => res.data.data),

  /**
   * Apply a password reset token.
   */
  resetPassword: (token: string, email: string, password: string, passwordConfirmation: string) =>
    requestWithCsrf<{ data: { data: { message: string } } }>({
      method: 'POST',
      url: '/auth/reset-password',
      data: { token, email, password, password_confirmation: passwordConfirmation },
    }).then((res) => res.data.data),
};

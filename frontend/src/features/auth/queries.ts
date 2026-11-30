import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { authApi } from './api';
import type { User } from './types';
import { ApiError } from '@/lib/http';

/**
 * The auth feature's queries.
 *
 * Server state only — the current user lives in the cache, never in a store.
 * `['auth','me']` is the key every guard watches; clearing it is how the app
 * signs out.
 */

export const authKeys = {
  me: ['auth', 'me'] as const,
};

/**
 * The signed-in user, or null for a guest.
 *
 * A 401 is not an error here — it is the answer. `retry:false` so a guest
 * does not burn a round-trip proving they are a guest.
 */
export function useCurrentUser() {
  return useQuery<User | null, ApiError>({
    queryKey: authKeys.me,
    queryFn: async () => {
      try {
        return await authApi.me();
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
          return null;
        }
        throw error;
      }
    },
    retry: false,
    staleTime: 5 * 60_000,
  });
}

/**
 * Sign the user in.
 *
 * The mutation's onSuccess is where the caller navigates — the login page
 * knows where it came from and where it should go next.
 */
export function useLogin() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({ email, password }: { email: string; password: string }) =>
      authApi.login(email, password),
    onSuccess: (user) => {
      queryClient.setQueryData(authKeys.me, user);
    },
  });
}

/**
 * Register a new user and sign them in.
 */
export function useRegister() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      name,
      email,
      password,
      passwordConfirmation,
    }: {
      name: string;
      email: string;
      password: string;
      passwordConfirmation: string;
    }) => authApi.register(name, email, password, passwordConfirmation),
    onSuccess: (user) => {
      queryClient.setQueryData(authKeys.me, user);
    },
  });
}

/**
 * Request an SMS OTP code.
 */
export function useRequestOtp() {
  return useMutation({
    mutationFn: ({ phone, purpose }: { phone: string; purpose?: 'login' | 'register' }) =>
      authApi.requestOtp(phone, purpose),
  });
}

/**
 * Verify OTP code and establish user session.
 */
export function useVerifyOtp() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: ({
      sessionId,
      code,
      marketingConsent,
    }: {
      sessionId: string;
      code: string;
      marketingConsent?: boolean;
    }) => authApi.verifyOtp(sessionId, code, marketingConsent),
    onSuccess: (data) => {
      queryClient.setQueryData(authKeys.me, data.user);
    },
  });
}

/**
 * Sign the user out.
 */
export function useLogout() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: authApi.logout,
    onSuccess: () => {
      queryClient.setQueryData(authKeys.me, null);
      queryClient.clear();
    },
  });
}

/**
 * Ask for a password reset link.
 */
export function useForgotPassword() {
  return useMutation({
    mutationFn: ({ email }: { email: string }) => authApi.forgotPassword(email),
  });
}

/**
 * Apply a password reset.
 */
export function useResetPassword() {
  return useMutation({
    mutationFn: ({
      token,
      email,
      password,
      passwordConfirmation,
    }: {
      token: string;
      email: string;
      password: string;
      passwordConfirmation: string;
    }) => authApi.resetPassword(token, email, password, passwordConfirmation),
  });
}

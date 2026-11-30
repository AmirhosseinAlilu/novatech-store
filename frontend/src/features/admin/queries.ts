import { useQuery } from '@tanstack/react-query';
import { adminApi } from './api';
import type { AdminMe, AdminRole } from './types';
import { ApiError } from '@/lib/http';

/**
 * The admin shell's server state.
 *
 * `useAdminMe` is the single source for "what may this actor do" — every
 * guard and nav filter reads it. A 401/403 is not an error: it means the
 * session expired or the account was deactivated, and the answer is null.
 */

export const adminKeys = {
  me: ['admin', 'me'] as const,
  roles: ['admin', 'roles'] as const,
};

export function useAdminMe() {
  return useQuery<AdminMe | null, ApiError>({
    queryKey: adminKeys.me,
    queryFn: async () => {
      try {
        return await adminApi.me();
      } catch (error) {
        if (error instanceof ApiError && (error.status === 401 || error.status === 403)) {
          return null;
        }
        throw error;
      }
    },
    retry: false,
    staleTime: 60_000,
  });
}

export function useAdminRoles() {
  return useQuery<AdminRole[], ApiError>({
    queryKey: adminKeys.roles,
    queryFn: adminApi.roles,
    staleTime: 5 * 60_000,
  });
}

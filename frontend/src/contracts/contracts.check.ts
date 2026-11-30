import type { ApiResponse, ApiSuccess, ApiFailure, PaginationMeta } from '../types/api';

/**
 * Type-level static assertion tests for API Contracts.
 * Ensures that frontend contracts strictly mirror the backend fixture schema.
 */

// 1. Success envelope typing test
export type AssertSuccess = ApiSuccess<{ id: number; name: string }>;
export const sampleSuccess: AssertSuccess = {
  success: true,
  data: { id: 1, name: 'Sample Item' },
  meta: {},
  errors: [],
};

// 2. Failure envelope typing test
export type AssertFailure = ApiFailure;
export const sampleFailure: AssertFailure = {
  success: false,
  data: null,
  meta: {},
  errors: [
    { code: 'VALIDATION_ERROR', message: 'Validation failed', field: 'email' },
  ],
};

// 3. Pagination meta typing test
export const sampleMeta: PaginationMeta = {
  current_page: 1,
  per_page: 20,
  total: 100,
  last_page: 5,
};

export function validateContractEnvelope(res: ApiResponse<unknown>): boolean {
  if (res.success === true) {
    return 'data' in res && Array.isArray(res.errors) && res.errors.length === 0;
  }
  if (res.success === false) {
    return res.data === null && Array.isArray(res.errors) && res.errors.length > 0;
  }
  return false;
}

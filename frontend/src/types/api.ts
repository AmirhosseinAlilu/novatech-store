/**
 * The API's response envelope — every endpoint answers the same shape.
 *
 * { success: true,  data, meta, errors }
 * { success: false, data: null, meta, errors: [{ code, message, field }] }
 *
 * `meta` is pagination metadata on a list, empty object on a single record.
 */

export interface ApiSuccess<T> {
  success: true;
  data: T;
  meta: PaginationMeta | Record<string, never>;
  errors: [];
}

export interface ApiFailure {
  success: false;
  data: null;
  meta: Record<string, never>;
  errors: ApiErrorItem[];
}

export type ApiResponse<T> = ApiSuccess<T> | ApiFailure;

export interface PaginationMeta {
  current_page: number;
  per_page: number;
  total: number;
  last_page: number;
  sort?: string;
}

export interface ApiErrorItem {
  code: string;
  message: string;
  field?: string | null;
}

/**
 * Unwrap the envelope — most callers want `data`, some want `meta` too.
 */
export function unwrapData<T>(response: { data: { data: T } }): T {
  return response.data.data;
}

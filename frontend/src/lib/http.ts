import axios, {
  AxiosError,
  type AxiosInstance,
  type AxiosResponse,
  type InternalAxiosRequestConfig,
} from 'axios';
import { env } from './env';

/**
 * The single Axios client the storefront uses.
 *
 * There is exactly one instance — no feature creates its own — because the
 * interceptors below are the whole reason the app works:
 *
 *   baseURL        reads from validated env, never hardcoded
 *   withCredentials Sanctum's HttpOnly cookies ride every request
 *   X-XSRF-TOKEN   set automatically by the response interceptor so a POST
 *                  that arrives before the CSRF cookie does still works
 *   Accept-Language: fa so the backend knows which messages to send back
 *   15s timeout    a request that hangs forever is worse than one that fails
 *
 * The response interceptor turns everything into ApiError — the app never
 * sees a raw AxiosError — and handles the 401/403/422/429/500 cases the UI
 * needs to tell apart.
 */

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly apiMessage: string,
    public readonly errors: Record<string, string[]> = {},
    public readonly code: string | null = null,
    public readonly isNetworkError = false,
    public readonly requestId: string | null = null,
    public readonly retryAfter: number | null = null,
  ) {
    super(apiMessage);
    this.name = 'ApiError';
  }

  get fieldErrors(): Record<string, string[]> {
    return this.errors;
  }

  get firstFieldError(): string | null {
    const first = Object.values(this.errors)[0]?.[0];
    return first ?? null;
  }
}

// Fallback English messages shown when the API response omits a specific message.
const messages: Record<number, string> = {
  400: 'Invalid request.',
  401: 'Please sign in to continue.',
  403: 'You do not have permission to perform this action.',
  404: 'The requested resource was not found.',
  409: 'This action conflicts with the current state.',
  422: 'The submitted information is invalid.',
  429: 'Too many requests. Please wait a moment and try again.',
  500: 'Server error. Please try again later.',
};

function userMessage(status: number): string {
  return messages[status] ?? 'An unexpected error occurred. Please try again.';
}

let csrfPromise: Promise<void> | null = null;
let onUnauthorizedHandler: (() => void) | null = null;

/**
 * The client.
 */
export const http: AxiosInstance = axios.create({
  baseURL: env.VITE_API_BASE_URL,
  timeout: 15_000,
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
    Accept: 'application/json',
    'Accept-Language': 'en',
    'X-Requested-With': 'XMLHttpRequest',
  },
});

/**
 * Register the callback the interceptor calls on 401.
 *
 * The handler is where the app decides what "logged out" means — usually
 * clearing the current-user query — without the interceptor knowing about
 * TanStack Query.
 */
export function setOnUnauthorized(handler: () => void): void {
  onUnauthorizedHandler = handler;
}

/**
 * The CSRF cookie, fetched once and cached.
 *
 * Sanctum SPA mode needs the cookie before any state-changing request. The
 * promise is shared so a burst of requests on first load issues exactly one
 * GET /sanctum/csrf-cookie, not one per request.
 */
export function csrf(forceRefresh = false): Promise<void> {
  const hasXsrf = typeof document !== 'undefined' && /XSRF-TOKEN=([^;]+)/.test(document.cookie);
  if (!csrfPromise || !hasXsrf || forceRefresh) {
    csrfPromise = http
      .get('/sanctum/csrf-cookie', { baseURL: '' })
      .then(() => undefined)
      .catch((error) => {
        csrfPromise = null;
        throw error;
      });
  }
  return csrfPromise;
}

/**
 * Send a request through the CSRF dance: cookie first, then the request.
 */
export async function requestWithCsrf<T>(
  config: Parameters<typeof http.request>[0],
  forceFreshCsrf = false,
): Promise<import('axios').AxiosResponse<T>> {
  await csrf(forceFreshCsrf);
  return http.request<T>(config);
}

/**
 * Unwrap a successful response — the envelope's data and meta, nothing else.
 */
export function unwrap<T>(response: AxiosResponse<T>): T {
  return response.data;
}

export function unwrapData<T>(response: AxiosResponse<{ data: T }>): T {
  return response.data.data;
}

/**
 * Normalise any thrown value into a usable message.
 */
export function getErrorMessage(error: unknown): string {
  if (error instanceof ApiError) {
    return error.message;
  }
  if (error instanceof Error) {
    return error.message;
  }
  return 'An unexpected error occurred';
}

interface AxiosLikeErrorResponse {
  response?: {
    data?: {
      errors?: Array<{ message?: string }>;
      message?: string;
    };
  };
}

/**
 * Extract the best user-facing error message from an ApiError, Axios-style error, or Error.
 */
export function extractApiErrorMessage(error: unknown, fallback: string): string {
  if (error instanceof ApiError) {
    return error.firstFieldError || error.apiMessage || fallback;
  }
  if (typeof error === 'object' && error !== null && 'response' in error) {
    const data = (error as AxiosLikeErrorResponse).response?.data;
    const firstMsg = data?.errors?.[0]?.message;
    if (typeof firstMsg === 'string' && firstMsg.length > 0) {
      return firstMsg;
    }
    if (typeof data?.message === 'string' && data.message.length > 0) {
      return data.message;
    }
  }
  if (error instanceof Error && error.message) {
    return error.message;
  }
  return fallback;
}

/**
 * The 422 field errors, in the shape react-hook-form expects.
 */
export function getFieldErrors(error: unknown): Record<string, string> {
  if (!(error instanceof ApiError)) {
    return {};
  }
  return Object.fromEntries(
    Object.entries(error.errors).map(([key, msgs]) => [key, msgs[0] ?? '']),
  );
}

/* ------------------------------------------------------------------ */
/* Request interceptor — CSRF header on every mutating call            */
/* ------------------------------------------------------------------ */

http.interceptors.request.use(
  (config: InternalAxiosRequestConfig) => {
    // GETs are safe; only mutating verbs need the cookie round-trip.
    const method = (config.method ?? '').toLowerCase();
    if (['post', 'put', 'patch', 'delete'].includes(method)) {
      const match = /XSRF-TOKEN=([^;]+)/.exec(document.cookie);
      if (match) {
        config.headers['X-XSRF-TOKEN'] = decodeURIComponent(match[1] ?? '');
      }
    }
    return config;
  },
  (error: AxiosError) => Promise.reject(error),
);

/* ------------------------------------------------------------------ */
/* Response interceptor — every error becomes ApiError                 */
/* ------------------------------------------------------------------ */

interface EnvelopeErrorItem {
  code?: string;
  message?: string;
  field?: string | null;
}

http.interceptors.response.use(
  (response: AxiosResponse) => response,
  async (
    error: AxiosError<{
      success?: false;
      message?: string;
      code?: string;
      errors?: Record<string, string[]> | EnvelopeErrorItem[];
    }>,
  ) => {
    if (!error.response) {
      // Network-level failure — no response at all.
      return Promise.reject(
        new ApiError(
          0,
          'Unable to connect to the server. Please check your internet connection.',
          {},
          'NETWORK_ERROR',
          true,
        ),
      );
    }

    const { status, data, headers } = error.response;
    const rawErrors = data?.errors;
    let apiErrors: Record<string, string[]> = {};
    let firstArrayErrorMessage: string | null = null;
    let firstArrayErrorCode: string | null = null;

    if (Array.isArray(rawErrors)) {
      for (const item of rawErrors) {
        if (!item || typeof item !== 'object') continue;
        if (!firstArrayErrorCode && typeof item.code === 'string' && item.code.length > 0) {
          firstArrayErrorCode = item.code;
        }
        if (typeof item.message === 'string' && item.message.length > 0) {
          if (!firstArrayErrorMessage) {
            firstArrayErrorMessage = item.message;
          }
          const fieldKey =
            typeof item.field === 'string' && item.field.length > 0 ? item.field : '_general';
          apiErrors[fieldKey] ??= [];
          apiErrors[fieldKey].push(item.message);
        }
      }
    } else if (rawErrors && typeof rawErrors === 'object') {
      apiErrors = rawErrors;
    }

    const code =
      typeof data === 'object' && data !== null && 'code' in data && typeof data.code === 'string'
        ? data.code
        : firstArrayErrorCode;

    const rawRequestId = headers?.['x-request-id'] ?? (data && typeof data === 'object' && 'meta' in data ? (data as { meta?: { request_id?: string } }).meta?.request_id : null);
    const requestId = typeof rawRequestId === 'string' ? rawRequestId : null;

    const rawRetryAfter = headers?.['retry-after'];
    const retryAfter = rawRetryAfter ? parseInt(String(rawRetryAfter), 10) : null;

    let message =
      (typeof data?.message === 'string' && data.message.length > 0 ? data.message : null) ??
      firstArrayErrorMessage ??
      userMessage(status);
    if (status === 429 && retryAfter && (!data || !('message' in data) || !data.message)) {
      message = `Too many requests. Please try again in ${retryAfter} seconds.`;
    }

    if (status === 419) {
      // CSRF token expired — refetch the cookie and retry once.
      csrfPromise = null;
      await csrf();
      return http.request(error.config!);
    }

    if (status === 401 && onUnauthorizedHandler) {
      onUnauthorizedHandler();
    }

    return Promise.reject(new ApiError(status, message, apiErrors, code, false, requestId, retryAfter));
  },
);

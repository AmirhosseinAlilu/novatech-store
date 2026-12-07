import { describe, expect, it } from 'vitest';
import { ApiError, getFieldErrors, getErrorMessage } from './http';

describe('ApiError', () => {
  it('carries the status, message, and field errors', () => {
    const error = new ApiError(422, 'The submitted data is invalid.', {
      email: ['Please enter a valid email address.'],
    });
    expect(error.status).toBe(422);
    expect(error.message).toBe('The submitted data is invalid.');
    expect(error.errors.email).toEqual(['Please enter a valid email address.']);
  });

  it('flags a network error', () => {
    const error = new ApiError(0, 'Connection error', {}, 'NETWORK_ERROR', true);
    expect(error.isNetworkError).toBe(true);
    expect(error.status).toBe(0);
  });
});

describe('getFieldErrors', () => {
  it('extracts the first message per field', () => {
    const error = new ApiError(422, 'invalid', {
      email: ['Please enter a valid email.', 'Email is already registered.'],
      password: ['Password is too short.'],
    });

    const errors = getFieldErrors(error);
    expect(errors.email).toBe('Please enter a valid email.');
    expect(errors.password).toBe('Password is too short.');
  });

  it('returns empty object for non-api errors', () => {
    expect(getFieldErrors(new Error('oops'))).toEqual({});
  });
});

describe('normalize backend array error envelopes via ApiError', () => {
  it('supports mapped field error keys and falls back safely', () => {
    const error = new ApiError(422, 'These credentials do not match our records.', {
      email: ['These credentials do not match our records.'],
    });
    expect(getFieldErrors(error)).toEqual({
      email: 'These credentials do not match our records.',
    });
  });
});

describe('getErrorMessage', () => {
  it('returns the api message', () => {
    expect(getErrorMessage(new ApiError(404, 'Not found'))).toBe('Not found');
  });

  it('returns the error message', () => {
    expect(getErrorMessage(new Error('oops'))).toBe('oops');
  });

  it('returns the fallback for anything else', () => {
    expect(getErrorMessage('string')).toBe('An unexpected error occurred');
    expect(getErrorMessage(null)).toBe('An unexpected error occurred');
  });
});

import { describe, it, expect } from 'vitest';
import { validateContractEnvelope } from './contracts.check';
import type { ApiResponse } from '../types/api';

describe('Frontend API Contract Validation', function () {
  it('validates a successful contract response envelope', () => {
    const successPayload: ApiResponse<{ status: string }> = {
      success: true,
      data: { status: 'ok' },
      meta: {},
      errors: [],
    };

    expect(validateContractEnvelope(successPayload)).toBe(true);
  });

  it('validates a failure contract response envelope', () => {
    const errorPayload: ApiResponse<null> = {
      success: false,
      data: null,
      meta: {},
      errors: [
        { code: 'NOT_FOUND', message: 'Not found', field: null },
      ],
    };

    expect(validateContractEnvelope(errorPayload)).toBe(true);
  });

  it('rejects an invalid envelope that has success=true but errors present', () => {
    const corruptPayload = {
      success: true,
      data: { status: 'ok' },
      meta: {},
      errors: [{ code: 'OOPS', message: 'error' }],
    } as unknown as ApiResponse<unknown>;

    expect(validateContractEnvelope(corruptPayload)).toBe(false);
  });

  it('rejects an invalid failure envelope that has non-null data', () => {
    const corruptPayload = {
      success: false,
      data: { id: 1 },
      meta: {},
      errors: [{ code: 'OOPS', message: 'error' }],
    } as unknown as ApiResponse<unknown>;

    expect(validateContractEnvelope(corruptPayload)).toBe(false);
  });
});

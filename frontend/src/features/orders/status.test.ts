import { describe, expect, it } from 'vitest';
import { PROGRESS_STEPS, STATUS_PRESENTATION, statusPresentation } from './status';

describe('statusPresentation', () => {
  it('maps every known status to a readable label and icon', () => {
    for (const pres of Object.values(STATUS_PRESENTATION)) {
      expect(pres.label).toBeTruthy();
      expect(pres.icon).toBeTruthy();
      expect(pres.badge).toContain('bg-');
    }
  });

  it('is not colour-only — every status has a label and an icon', () => {
    for (const pres of Object.values(STATUS_PRESENTATION)) {
      expect(pres.label.length).toBeGreaterThan(0);
      expect(pres.icon).toBeTruthy();
    }
  });

  it('falls back gracefully on an unknown status', () => {
    const pres = statusPresentation('future-status');
    expect(pres.label).toBe('future-status');
    expect(pres.badge).toContain('bg-neutral');
  });

  it('progress steps cover the happy path', () => {
    const codes = PROGRESS_STEPS.map((s) => s.code);
    expect(codes).toEqual(['placed', 'paid', 'processing', 'packed', 'shipped', 'delivered']);
  });
});

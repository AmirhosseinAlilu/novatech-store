import { expect, Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

export interface A11yOptions {
  include?: string[];
  exclude?: string[];
  disableRules?: string[];
}

/**
 * Automated accessibility check using axe-core.
 * Enforces WCAG 2.0 A/AA and WCAG 2.1 AA.
 * Fails on critical or serious violations.
 */
export async function a11y(page: Page, options: A11yOptions = {}): Promise<void> {
  let builder = new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21aa']);

  if (options.include && options.include.length > 0) {
    for (const inc of options.include) {
      builder = builder.include(inc);
    }
  }

  if (options.exclude && options.exclude.length > 0) {
    for (const exc of options.exclude) {
      builder = builder.exclude(exc);
    }
  }

  if (options.disableRules && options.disableRules.length > 0) {
    builder = builder.disableRules(options.disableRules);
  }

  const results = await builder.analyze();

  const seriousOrCritical = results.violations.filter(
    (v) => v.impact === 'serious' || v.impact === 'critical'
  );

  if (seriousOrCritical.length > 0) {
    const summary = seriousOrCritical.map((v) => ({
      id: v.id,
      impact: v.impact,
      description: v.description,
      helpUrl: v.helpUrl,
      nodes: v.nodes.map((n) => n.html),
    }));
    expect(seriousOrCritical, `Accessibility violations detected:\n${JSON.stringify(summary, null, 2)}`).toHaveLength(0);
  }
}

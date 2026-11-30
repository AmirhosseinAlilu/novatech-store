import { describe, expect, it } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { buildListingSeo } from './seo';

interface TestVector {
  description: string;
  input: string;
  canonical_path: string;
  expected_canonical: string;
  expected_robots: string;
}

describe('Shared Canonical Test Vectors Parity', () => {
  const vectorsPath = path.resolve(__dirname, '../../../docs/seo/canonical-test-vectors.json');
  const vectors: TestVector[] = JSON.parse(fs.readFileSync(vectorsPath, 'utf-8'));

  it('contains exactly 20 shared vectors', () => {
    expect(vectors.length).toBe(20);
  });

  vectors.forEach((v) => {
    it(`matches vector: ${v.description} (${v.input})`, () => {
      const result = buildListingSeo(v.input);

      expect(result.canonical_path).toBe(v.canonical_path);
      expect(result.canonical).toBe(v.expected_canonical);
      expect(result.robots).toBe(v.expected_robots);
    });
  });
});

import { describe, it, expect } from 'vitest';
import fs from 'fs';
import path from 'path';

function getFiles(dir: string, extensions: string[]): string[] {
  if (!fs.existsSync(dir)) return [];
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  let files: string[] = [];
  for (const entry of entries) {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      files = files.concat(getFiles(full, extensions));
    } else if (extensions.some(ext => entry.name.endsWith(ext))) {
      files.push(full);
    }
  }
  return files;
}

const srcDir = path.resolve(__dirname, '../src');
const uiDir = path.join(srcDir, 'components', 'ui');
const allCodeFiles = getFiles(srcDir, ['.ts', '.tsx']);

describe('Frontend Architectural Guardrails', () => {
  it('ensures UI primitive components in src/components/ui do not depend on stores or feature logic', () => {
    const uiFiles = getFiles(uiDir, ['.tsx', '.ts']);
    expect(uiFiles.length).toBeGreaterThan(0);

    for (const file of uiFiles) {
      const rel = path.relative(srcDir, file).replace(/\\/g, '/');
      // Toast / Toaster is an application-level viewport notification container that binds to toastStore
      if (rel.endsWith('Toast.tsx')) {
        continue;
      }

      const content = fs.readFileSync(file, 'utf8');
      expect(content).not.toMatch(/from\s+['"].*\/stores\//);
      expect(content).not.toMatch(/from\s+['"].*\/features\//);
    }
  });

  it('ensures all network calls use the shared http client and do not call raw axios or unconfigured fetch', () => {
    for (const file of allCodeFiles) {
      const rel = path.relative(srcDir, file).replace(/\\/g, '/');
      if (rel === 'lib/http.ts' || rel.endsWith('.test.ts') || rel.endsWith('.test.tsx')) {
        continue;
      }

      const content = fs.readFileSync(file, 'utf8');
      // No raw fetch() calls in components/features without wrapper
      expect(content).not.toMatch(/\bwindow\.fetch\s*\(/);
      // No raw axios.get / axios.post imports bypassing lib/http
      if (content.includes("from 'axios'")) {
        expect(rel).toBe('lib/http.ts');
      }
    }
  });

  it('ensures no components leave raw console.log statements in production code', () => {
    for (const file of allCodeFiles) {
      const rel = path.relative(srcDir, file).replace(/\\/g, '/');
      if (rel.endsWith('.test.ts') || rel.endsWith('.test.tsx') || rel.includes('test/')) {
        continue;
      }

      const content = fs.readFileSync(file, 'utf8');
      expect(content).not.toMatch(/\bconsole\.log\s*\(/);
    }
  });
});

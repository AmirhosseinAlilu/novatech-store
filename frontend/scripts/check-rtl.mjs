#!/usr/bin/env node

/**
 * The RTL checker — a physical-direction class in src/ is a bug.
 *
 * Tailwind's logical utilities (`ms-*`, `pe-*`, `start-*`, `end-*`) are the
 * contract: `ms-4` means "4 units into the reading direction", so it is
 * right-side space in RTL and left-side in LTR without a media query. The
 * physical utilities (`ml-`, `pr-`, `left-`, `text-right`) are the bug —
 * they do not flip with the document's direction, so a margin that looks
 * fine in dev collapses the layout when the direction flips.
 *
 * The check is a regex over the source, not a lint rule, because it needs to
 * catch class names inside template literals and cn() calls, not just JSX.
 */

import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const SRC = fileURLToPath(new URL('../src', import.meta.url));
const VIOLATIONS = [
  /\bml-[0-9px-]/,
  /\bmr-[0-9px-]/,
  /\bpl-[0-9px-]/,
  /\bpr-[0-9px-]/,
  /\btext-left\b/,
  /\btext-right\b/,
  /\bborder-l\b/,
  /\bborder-r\b/,
  /\brounded-l-/,
  /\brounded-r-/,
  /\bleft-[0-9px-]/,
  /\bright-[0-9px-]/,
];

const offenders = [];

function walk(dir) {
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const path = join(dir, entry.name);

    if (entry.isDirectory()) {
      walk(path);
    } else if (entry.name.endsWith('.tsx') || entry.name.endsWith('.ts')) {
      const content = readFileSync(path, 'utf8');
      const lines = content.split('\n');

      lines.forEach((line, index) => {
        for (const pattern of VIOLATIONS) {
          if (pattern.test(line)) {
            offenders.push({ file: path, line: index + 1, content: line.trim(), pattern: pattern.source });
          }
        }
      });
    }
  }
}

walk(SRC);

if (offenders.length > 0) {
  console.error(`\nRTL violation(s) found — use logical utilities (ms-*/pe-*/start-*/end-*):\n`);
  for (const o of offenders) {
    console.error(`  ${o.file}:${o.line}`);
    console.error(`    ${o.content}`);
    console.error(`    matched: ${o.pattern}\n`);
  }
  process.exit(1);
}

console.log('RTL check passed — no physical-direction classes found.');

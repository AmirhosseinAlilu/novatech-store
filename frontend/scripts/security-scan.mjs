#!/usr/bin/env node

/**
 * Frontend Security Scanner (Phase 14)
 *
 * Scans frontend source files and built assets for security vulnerabilities:
 * - dangerouslySetInnerHTML
 * - Sensitive token/password storage in localStorage/sessionStorage
 * - Dangerous execution (eval, new Function, document.write)
 * - Insecure external links (target="_blank" without rel="noopener")
 * - Insecure plain HTTP URLs (non-localhost)
 * - Bundled secrets and environment variable leaks in dist/
 */

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendRoot = path.resolve(__dirname, '..');
const srcDir = path.join(frontendRoot, 'src');
const distDir = path.join(frontendRoot, 'dist');

const findings = [];

function walkDir(dir, fileCallback) {
  if (!fs.existsSync(dir)) return;
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  for (const entry of entries) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      if (entry.name !== 'node_modules' && entry.name !== '.git') {
        walkDir(fullPath, fileCallback);
      }
    } else if (entry.isFile()) {
      fileCallback(fullPath);
    }
  }
}

// 1. Scan src/ directory
walkDir(srcDir, (filePath) => {
  const ext = path.extname(filePath);
  if (!['.ts', '.tsx', '.js', '.jsx', '.html'].includes(ext)) return;
  // Ignore test files for mock secret scanning
  if (filePath.includes('.test.') || filePath.includes('.spec.')) return;

  const content = fs.readFileSync(filePath, 'utf-8');
  const relPath = path.relative(frontendRoot, filePath);
  const lines = content.split('\n');

  lines.forEach((line, index) => {
    const lineNum = index + 1;

    // 1. dangerouslySetInnerHTML
    if (line.includes('dangerouslySetInnerHTML')) {
      findings.push({
        severity: 'CRITICAL',
        target: `${relPath}:${lineNum}`,
        issue: 'Forbidden use of dangerouslySetInnerHTML (XSS risk)',
      });
    }

    // 2. Sensitive storage writes
    if (/(localStorage|sessionStorage)\.setItem\s*\(\s*['"][^'"]*(token|password|secret|auth|bearer)/i.test(line)) {
      findings.push({
        severity: 'HIGH',
        target: `${relPath}:${lineNum}`,
        issue: 'Sensitive auth credential written to localStorage/sessionStorage',
      });
    }

    // 3. Dynamic evaluation & document.write
    if (/\beval\s*\(|new\s+Function\s*\(|document\.write\s*\(/i.test(line)) {
      findings.push({
        severity: 'CRITICAL',
        target: `${relPath}:${lineNum}`,
        issue: 'Use of dangerous DOM execution (eval, new Function, document.write)',
      });
    }

    // 4. target="_blank" without noopener
    if (/target\s*=\s*["']_blank["']/i.test(line) && !/rel\s*=\s*["'][^"']*noopener[^"']*["']/i.test(line)) {
      // Check surrounding lines if split across multiple lines
      const context = lines.slice(Math.max(0, index - 2), index + 3).join(' ');
      if (!/rel\s*=\s*["'][^"']*noopener[^"']*["']/i.test(context)) {
        findings.push({
          severity: 'MEDIUM',
          target: `${relPath}:${lineNum}`,
          issue: 'target="_blank" without rel="noopener" (reverse tabnabbing risk)',
        });
      }
    }

    // 5. Insecure HTTP URLs (non-localhost)
    if (/http:\/\/(?!localhost|127\.0\.0\.1)[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/i.test(line)) {
      // Ignore standard XML/RDF namespace URIs that are identifiers, not network requests
      if (!line.includes('http://schema.org') && !line.includes('http://www.w3.org/2000/svg')) {
        findings.push({
          severity: 'MEDIUM',
          target: `${relPath}:${lineNum}`,
          issue: 'Insecure http:// URL literal detected (must use https://)',
        });
      }
    }
  });
});

// 2. Scan dist/ directory if present
if (fs.existsSync(distDir)) {
  walkDir(distDir, (filePath) => {
    const ext = path.extname(filePath);
    if (!['.js', '.html', '.css'].includes(ext)) return;

    const content = fs.readFileSync(filePath, 'utf-8');
    const relPath = path.relative(frontendRoot, filePath);

    // Look for secret patterns
    if (/(\bsk_[live|test]_[a-zA-Z0-9]{20,}|-----BEGIN (RSA |EC )?PRIVATE KEY-----)/.test(content)) {
      findings.push({
        severity: 'CRITICAL',
        target: relPath,
        issue: 'Bundled private key or secret key literal found in production dist/',
      });
    }

    // Look for non-VITE environment variable leakage
    const envLeaks = content.match(/\b(DB_PASSWORD|APP_KEY|SANCTUM_SECRET|MAIL_PASSWORD)\b/g);
    if (envLeaks) {
      findings.push({
        severity: 'CRITICAL',
        target: relPath,
        issue: `Production bundle references server-side environment secrets: ${envLeaks.join(', ')}`,
      });
    }
  });
}

console.log('--- Frontend Security Scan Results ---');
if (findings.length === 0) {
  console.log('✓ All frontend security checks passed: 0 vulnerabilities found.');
  process.exit(0);
} else {
  console.table(findings);
  console.error(`✖ Security scan failed with ${findings.length} finding(s).`);
  process.exit(1);
}

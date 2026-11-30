#!/usr/bin/env node

/**
 * Frontend Bundle Report & Budget Enforcer (Phase 14)
 *
 * Measures production dist/ asset sizes, gzipped with zlib:
 * - Entry JS <= 170 KB
 * - Largest storefront route chunk <= 80 KB
 * - CSS <= 45 KB
 * - Admin chunks reported separately
 */

import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendRoot = path.resolve(__dirname, '..');
const distAssetsDir = path.join(frontendRoot, 'dist', 'assets');

if (!fs.existsSync(distAssetsDir)) {
  console.error('dist/assets directory does not exist. Run "npm run build" first.');
  process.exit(1);
}

const BUDGETS = {
  entryJsGzipKb: 170,
  routeChunkGzipKb: 80,
  cssGzipKb: 45,
};

const files = fs.readdirSync(distAssetsDir);
const report = [];
let hasBudgetViolation = false;

let entryJsSizeGzip = 0;
let maxStorefrontRouteGzip = 0;
let maxStorefrontRouteName = '';
let totalCssGzip = 0;

for (const file of files) {
  const fullPath = path.join(distAssetsDir, file);
  const rawSize = fs.statSync(fullPath).size;
  const content = fs.readFileSync(fullPath);
  const gzipSize = zlib.gzipSync(content).length;

  const rawKb = (rawSize / 1024).toFixed(2);
  const gzipKb = (gzipSize / 1024).toFixed(2);
  const gzipNum = parseFloat(gzipKb);

  const isCss = file.endsWith('.css');
  const isJs = file.endsWith('.js');
  const isAdmin = file.toLowerCase().includes('admin');
  const isEntry = file.startsWith('index-') && isJs;
  const isRoute = isJs && !isEntry && !isAdmin && !file.includes('vendor') && !file.includes('ui-');

  let type = 'Other';
  let budgetLimit = null;
  let status = 'OK';

  if (isCss) {
    type = 'CSS';
    totalCssGzip += gzipNum;
    if (gzipNum > BUDGETS.cssGzipKb) {
      status = 'OVER BUDGET';
      hasBudgetViolation = true;
    }
  } else if (isEntry) {
    type = 'Entry JS';
    entryJsSizeGzip = gzipNum;
    if (gzipNum > BUDGETS.entryJsGzipKb) {
      status = 'OVER BUDGET';
      hasBudgetViolation = true;
    }
  } else if (isAdmin) {
    type = 'Admin Chunk';
  } else if (isRoute) {
    type = 'Storefront Route';
    if (gzipNum > maxStorefrontRouteGzip) {
      maxStorefrontRouteGzip = gzipNum;
      maxStorefrontRouteName = file;
    }
    if (gzipNum > BUDGETS.routeChunkGzipKb) {
      status = 'OVER BUDGET';
      hasBudgetViolation = true;
    }
  }

  report.push({
    File: file,
    Type: type,
    'Raw (KB)': rawKb,
    'Gzip (KB)': gzipKb,
    Status: status,
  });
}

console.log('\n=== Frontend Bundle Asset Report (Gzipped) ===\n');
console.table(report);

console.log('\n--- Budget Verification Summary ---');
console.log(`• Entry JS:        ${entryJsSizeGzip} KB (Budget <= ${BUDGETS.entryJsGzipKb} KB) -> ${entryJsSizeGzip <= BUDGETS.entryJsGzipKb ? 'PASS' : 'FAIL'}`);
console.log(`• Max Route Chunk: ${maxStorefrontRouteGzip} KB [${maxStorefrontRouteName}] (Budget <= ${BUDGETS.routeChunkGzipKb} KB) -> ${maxStorefrontRouteGzip <= BUDGETS.routeChunkGzipKb ? 'PASS' : 'FAIL'}`);
console.log(`• Main CSS:        ${totalCssGzip.toFixed(2)} KB (Budget <= ${BUDGETS.cssGzipKb} KB) -> ${totalCssGzip <= BUDGETS.cssGzipKb ? 'PASS' : 'FAIL'}`);

if (hasBudgetViolation) {
  console.error('\n✖ Bundle budget check failed!');
  process.exit(1);
} else {
  console.log('\n✓ All frontend bundle size budgets satisfied.\n');
  process.exit(0);
}

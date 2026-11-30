#!/usr/bin/env node

/**
 * Production Dist Bundle Verification Script
 * Validates production build artifacts in frontend/dist/ for:
 * 1. Absence of sourcemaps (*.map)
 * 2. Presence of SEO shell markers in index.html
 * 3. Absence of mock payment and dev gallery routes/strings
 * 4. Absence of hardcoded localhost/127.0.0.1 API urls
 * 5. Absence of secret leaks
 * 6. Entry chunk gzip size within budgets
 */

import fs from 'fs';
import path from 'path';
import zlib from 'zlib';

const rootDir = process.cwd();
const distDir = path.join(rootDir, 'frontend', 'dist');
const assetsDir = path.join(distDir, 'assets');
const indexPath = path.join(distDir, 'index.html');
const allowDemo =
  process.argv.includes('--demo') ||
  process.env.VITE_DEMO_MODE === 'true' ||
  process.env.VITE_ENABLE_MOCK_PAYMENT === 'true';

let errors = [];

console.log(`🔍 Validating frontend production dist bundle${allowDemo ? ' (demo mode enabled)' : ''}...`);

if (!fs.existsSync(distDir) || !fs.existsSync(indexPath)) {
  console.error('❌ frontend/dist/ or index.html not found. Run `npm run build` first.');
  process.exit(1);
}

// 1. Check index.html for SEO shell markers
const indexHtml = fs.readFileSync(indexPath, 'utf8');
const hasHeadMarker = indexHtml.includes('<!--seo-head-->') || indexHtml.includes('<!--ssr-head-->');
const hasBodyMarker = indexHtml.includes('<!--seo-body-->') || indexHtml.includes('<!--ssr-root-->');

if (!hasHeadMarker) {
  errors.push('index.html is missing head SEO marker (<!--seo-head--> or <!--ssr-head-->)');
}
if (!hasBodyMarker) {
  errors.push('index.html is missing body/root SEO marker (<!--seo-body--> or <!--ssr-root-->)');
}

// 2. Scan for .map files
function scanForMapFiles(dir) {
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  for (const entry of entries) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      scanForMapFiles(fullPath);
    } else if (entry.name.endsWith('.map')) {
      errors.push(`Found forbidden sourcemap file: ${path.relative(distDir, fullPath)}`);
    }
  }
}
scanForMapFiles(distDir);

// 3. Scan JavaScript assets
if (fs.existsSync(assetsDir)) {
  const jsFiles = fs.readdirSync(assetsDir).filter((f) => f.endsWith('.js'));

  for (const file of jsFiles) {
    const filePath = path.join(assetsDir, file);
    const content = fs.readFileSync(filePath, 'utf8');

    // Forbidden dev/mock routes (MockPaymentPage is permitted only under --demo)
    if (!allowDemo && (content.includes('/payment/mock/') || content.includes('MockPaymentPage'))) {
      errors.push(`File ${file} contains mock payment strings or routes`);
    }
    if (content.includes('/dev/gallery') || content.includes('ComponentsGalleryPage')) {
      errors.push(`File ${file} contains dev component gallery code`);
    }

    // Hardcoded local origins in client application code (allow standard http/https schemes, but not http://localhost or http://127.0.0.1 in app chunks)
    if (!file.startsWith('vendor-') && /http:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?(?!\.local)/.test(content)) {
      errors.push(`File ${file} contains hardcoded local address (localhost / 127.0.0.1)`);
    }

    // Secret leaks
    if (/AKIA[0-9A-Z]{16}/.test(content)) {
      errors.push(`File ${file} contains potential AWS Access Key`);
    }
    if (/-----BEGIN [A-Z ]*PRIVATE KEY-----/.test(content)) {
      errors.push(`File ${file} contains private key data`);
    }
  }

  // 4. Check entry gzip budget (< 150 KB gzipped)
  const entryFile = jsFiles.find((f) => f.startsWith('index-') || f === 'main.js');
  if (entryFile) {
    const content = fs.readFileSync(path.join(assetsDir, entryFile));
    const gzipped = zlib.gzipSync(content);
    const sizeKb = gzipped.length / 1024;
    const maxBudgetKb = 150;

    if (sizeKb > maxBudgetKb) {
      errors.push(`Entry chunk ${entryFile} gzipped size (${sizeKb.toFixed(2)} KB) exceeds budget (${maxBudgetKb} KB)`);
    } else {
      console.log(`  ✓ Entry chunk ${entryFile} is ${sizeKb.toFixed(2)} KB gzipped (Budget: ${maxBudgetKb} KB)`);
    }
  }
} else {
  errors.push('frontend/dist/assets directory does not exist');
}

if (errors.length > 0) {
  console.error(`\n❌ Dist verification failed with ${errors.length} issue(s):`);
  errors.forEach((err) => console.error(`  - ${err}`));
  process.exit(1);
} else {
  console.log('✅ Production dist bundle passed all quality, security, and budget checks.');
  process.exit(0);
}

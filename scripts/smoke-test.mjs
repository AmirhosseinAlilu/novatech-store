#!/usr/bin/env node
/**
 * Cross-platform Smoke Testing Script
 * Usage: node scripts/smoke-test.mjs [baseUrl]
 * Example: node scripts/smoke-test.mjs http://127.0.0.1:8000
 */

const baseUrl = (process.argv[2] || process.env.SMOKE_BASE_URL || 'http://127.0.0.1:8000').replace(/\/+$/, '');

console.log(`\n======================================================`);
console.log(`  Shop — Production Smoke Test Suite`);
console.log(`  Target: ${baseUrl}`);
console.log(`======================================================\n`);

let passedCount = 0;
let failedCount = 0;

/**
 * Run a smoke test case
 * @param {string} name
 * @param {string} path
 * @param {(res: Response, text: string) => Promise<boolean|string>|boolean|string} validator
 */
async function test(name, path, validator) {
  const url = `${baseUrl}${path}`;
  const start = performance.now();
  try {
    const res = await fetch(url, {
      headers: {
        'Accept': 'text/html,application/xhtml+xml,application/json,*/*',
        'User-Agent': 'ShopSmokeTest/1.0',
      },
      redirect: 'manual',
    });
    const duration = Math.round(performance.now() - start);
    const body = await res.text();

    const result = await validator(res, body);
    if (result === true) {
      console.log(`  [PASS] ${name} (${duration}ms)`);
      passedCount++;
    } else {
      console.error(`  [FAIL] ${name} (${duration}ms) - Reason: ${result || 'Validation failed'}`);
      failedCount++;
    }
  } catch (err) {
    const duration = Math.round(performance.now() - start);
    console.error(`  [FAIL] ${name} (${duration}ms) - Network Error: ${err.message}`);
    failedCount++;
  }
}

async function run() {
  // 1. SPA Shell
  await test('Frontend SPA Shell (GET /)', '/', (res, text) => {
    if (res.status !== 200) return `Expected HTTP 200, got ${res.status}`;
    const contentType = res.headers.get('content-type') || '';
    if (!contentType.includes('text/html')) return `Expected text/html, got ${contentType}`;
    if (!text.includes('id="root"')) return 'Missing #root container in HTML shell';
    return true;
  });

  // 2. Health Endpoint
  await test('Admin/Ops Health Check (GET /api/v1/health)', '/api/v1/health', (res, text) => {
    if (res.status !== 200) return `Expected HTTP 200, got ${res.status}`;
    try {
      const data = JSON.parse(text);
      if (data.status !== 'ok' && data.status !== 'healthy') {
        return `Unexpected health status: ${data.status}`;
      }
      return true;
    } catch {
      return 'Response is not valid JSON';
    }
  });

  // 3. Categories Catalogue
  await test('Public Categories Catalogue (GET /api/v1/categories)', '/api/v1/categories', (res, text) => {
    if (res.status !== 200) return `Expected HTTP 200, got ${res.status}`;
    try {
      const data = JSON.parse(text);
      if (!Array.isArray(data.data)) return 'Expected data to be an array';
      return true;
    } catch {
      return 'Response is not valid JSON';
    }
  });

  // 4. Products Catalogue
  await test('Public Products Catalogue (GET /api/v1/products)', '/api/v1/products', (res, text) => {
    if (res.status !== 200) return `Expected HTTP 200, got ${res.status}`;
    try {
      const data = JSON.parse(text);
      if (!Array.isArray(data.data)) return 'Expected data to be an array';
      return true;
    } catch {
      return 'Response is not valid JSON';
    }
  });

  // 5. Robots.txt
  await test('Robots File (GET /robots.txt)', '/robots.txt', (res, text) => {
    if (res.status !== 200) return `Expected HTTP 200, got ${res.status}`;
    if (!text.toLowerCase().includes('user-agent')) return 'robots.txt missing User-agent directive';
    return true;
  });

  // 6. Sitemap.xml
  await test('Sitemap (GET /sitemap.xml)', '/sitemap.xml', (res, text) => {
    if (res.status !== 200) return `Expected HTTP 200, got ${res.status}`;
    if (!text.includes('<urlset') && !text.includes('<sitemapindex')) {
      return 'sitemap.xml missing urlset or sitemapindex tag';
    }
    return true;
  });

  // 7. Missing Static Asset Isolation (Must NOT fall back to SPA HTML)
  await test('Static Asset 404 Isolation (GET /assets/probe-non-existent.js)', '/assets/probe-non-existent.js', (res, text) => {
    if (res.status !== 404) {
      return `Expected HTTP 404 for missing static asset, got ${res.status} (SPA fallback leak!)`;
    }
    return true;
  });

  // 8. Security Headers
  await test('Security Headers (GET /)', '/', (res) => {
    const nosniff = res.headers.get('x-content-type-options');
    if (nosniff !== 'nosniff') return `Missing or invalid X-Content-Type-Options: ${nosniff}`;
    return true;
  });

  console.log(`\n------------------------------------------------------`);
  console.log(`  Summary: ${passedCount} passed, ${failedCount} failed`);
  console.log(`======================================================\n`);

  if (failedCount > 0) {
    process.exit(1);
  }
}

run().catch((err) => {
  console.error('Fatal smoke test runner error:', err);
  process.exit(1);
});

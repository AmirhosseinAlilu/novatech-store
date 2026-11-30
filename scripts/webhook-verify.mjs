#!/usr/bin/env node

/**
 * Reference Node.js implementation for verifying Stripe-style HMAC-SHA256
 * webhook signatures from the Shop platform.
 *
 * Usage as CLI:
 *   node scripts/webhook-verify.mjs --test
 */

import crypto from 'crypto';
import fs from 'fs';
import path from 'path';

export function verifyWebhookSignature(rawBody, header, secret, currentTime = Math.floor(Date.now() / 1000), tolerance = 300) {
  if (!header || !secret) {
    return { valid: false, reason: 'Header or secret missing' };
  }

  const items = header.split(',').map(s => s.trim());
  let timestamp = null;
  const signatures = [];

  for (const item of items) {
    const [key, value] = item.split('=', 2);
    if (key === 't') {
      timestamp = parseInt(value, 10);
    } else if (key === 'v1') {
      signatures.push(value);
    }
  }

  if (!timestamp || signatures.length === 0) {
    return { valid: false, reason: 'Missing timestamp or v1 signatures in header' };
  }

  // Check tolerance window
  if (Math.abs(currentTime - timestamp) > tolerance) {
    return { valid: false, reason: `Timestamp outside tolerance window of ${tolerance}s` };
  }

  const expectedPayload = `${timestamp}.${rawBody}`;
  const hmac = crypto.createHmac('sha256', secret);
  hmac.update(expectedPayload);
  const expectedSig = hmac.digest('hex');

  const expectedBuffer = Buffer.from(expectedSig, 'utf8');

  for (const sig of signatures) {
    const sigBuffer = Buffer.from(sig, 'utf8');
    if (sigBuffer.length === expectedBuffer.length && crypto.timingSafeEqual(sigBuffer, expectedBuffer)) {
      return { valid: true, reason: null };
    }
  }

  return { valid: false, reason: 'Signature mismatch' };
}

// CLI test runner
if (process.argv.includes('--test')) {
  const vectorsPath = path.resolve('docs/integrations/signature-test-vectors.json');
  if (!fs.existsSync(vectorsPath)) {
    console.error(`❌ Test vectors file not found at ${vectorsPath}`);
    process.exit(1);
  }

  const vectorsData = JSON.parse(fs.readFileSync(vectorsPath, 'utf8'));
  console.log(`🔍 Verifying ${vectorsData.vectors.length} test vector(s)...`);

  let failures = 0;
  for (const v of vectorsData.vectors) {
    const result = verifyWebhookSignature(v.payload, v.header, v.secret_used, v.current_time);
    if (result.valid !== v.expected_valid) {
      console.error(`❌ Vector '${v.name}' failed. Expected: ${v.expected_valid}, got: ${result.valid}. Reason: ${result.reason}`);
      failures++;
    } else {
      console.log(`  ✓ Vector '${v.name}' matched expected (${result.valid ? 'VALID' : 'INVALID'})`);
    }
  }

  if (failures > 0) {
    console.error(`❌ ${failures} vector test(s) failed.`);
    process.exit(1);
  } else {
    console.log('✅ All signature test vectors verified successfully in Node.js.');
  }
}

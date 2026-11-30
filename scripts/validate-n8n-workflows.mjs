#!/usr/bin/env node

/**
 * Validates n8n workflow templates and tests the signature verification
 * node in a node:vm sandbox against test vectors.
 *
 * Usage:
 *   node scripts/validate-n8n-workflows.mjs
 */

import fs from 'fs';
import path from 'path';
import vm from 'vm';
import crypto from 'crypto';
import { createRequire } from 'module';

const require = createRequire(import.meta.url);

const EXPECTED_WORKFLOWS = [
  { file: 'order-paid-telegram.json', isWebhook: true, isAi: false },
  { file: 'variant-low-stock-alert.json', isWebhook: true, isAi: false },
  { file: 'review-triage-draft.json', isWebhook: true, isAi: true },
  { file: 'unanswered-question-draft.json', isWebhook: false, isAi: true },
  { file: 'daily-digest-telegram.json', isWebhook: false, isAi: false },
  { file: 'order-lookup-tool.json', isWebhook: false, isAi: false },
];

const WORKFLOWS_DIR = path.resolve('integrations/n8n/workflows');
const TEST_VECTORS_PATH = path.resolve('docs/integrations/signature-test-vectors.json');

console.log('🔍 Validating n8n deployment kit & workflow templates...');

let errorsCount = 0;

// 1. Check deployment files
const DEPLOY_FILES = [
  'deploy/n8n/docker-compose.yml',
  'deploy/n8n/.env.example',
  'deploy/nginx/automation.conf',
];

for (const depFile of DEPLOY_FILES) {
  const fullPath = path.resolve(depFile);
  if (!fs.existsSync(fullPath)) {
    console.error(`❌ Missing deployment file: ${depFile}`);
    errorsCount++;
  } else {
    console.log(`  ✓ Deployment file exists: ${depFile}`);
  }
}

// 2. Validate workflow files
let sampleSignatureCode = null;

for (const wf of EXPECTED_WORKFLOWS) {
  const filePath = path.join(WORKFLOWS_DIR, wf.file);
  if (!fs.existsSync(filePath)) {
    console.error(`❌ Missing workflow template: ${wf.file}`);
    errorsCount++;
    continue;
  }

  let content;
  try {
    const raw = fs.readFileSync(filePath, 'utf8');
    content = JSON.parse(raw);
  } catch (e) {
    console.error(`❌ Invalid JSON in ${wf.file}: ${e.message}`);
    errorsCount++;
    continue;
  }

  if (!content.name || typeof content.name !== 'string') {
    console.error(`❌ Workflow ${wf.file} missing valid 'name' attribute`);
    errorsCount++;
  }

  if (!Array.isArray(content.nodes) || content.nodes.length === 0) {
    console.error(`❌ Workflow ${wf.file} has no nodes`);
    errorsCount++;
  }

  if (!content.connections || typeof content.connections !== 'object') {
    console.error(`❌ Workflow ${wf.file} missing 'connections' object`);
    errorsCount++;
  }

  if (wf.isWebhook) {
    const hasWebhookTrigger = content.nodes.some(n => n.type === 'n8n-nodes-base.webhook');
    const verifySigNode = content.nodes.find(n => n.name === 'Verify Signature');

    if (!hasWebhookTrigger) {
      console.error(`❌ Inbound webhook workflow ${wf.file} missing webhook trigger node`);
      errorsCount++;
    }

    if (!verifySigNode) {
      console.error(`❌ Inbound webhook workflow ${wf.file} missing 'Verify Signature' node`);
      errorsCount++;
    } else {
      const code = verifySigNode.parameters?.jsCode || '';
      if (!code.includes('x-shop-signature') || !code.includes('createHmac') || !code.includes('timingSafeEqual')) {
        console.error(`❌ 'Verify Signature' node in ${wf.file} does not implement proper HMAC / timing-safe check`);
        errorsCount++;
      }
      if (!sampleSignatureCode) {
        sampleSignatureCode = code;
      }
    }
  }

  if (wf.isAi) {
    const stringified = JSON.stringify(content);
    const hasUntrustedGuard = stringified.includes('UNTRUSTED_CONTENT') || stringified.includes('untrusted');
    const hasAntiInjection = stringified.toLowerCase().includes('prompt injection') || stringified.toLowerCase().includes('jailbreak');

    if (!hasUntrustedGuard || !hasAntiInjection) {
      console.error(`❌ AI workflow ${wf.file} missing anti-prompt-injection or untrusted content wrapping guardrails`);
      errorsCount++;
    }

    const targetsDrafts = stringified.includes('/api/v1/agent/drafts');
    if (!targetsDrafts) {
      console.error(`❌ AI workflow ${wf.file} does not target /api/v1/agent/drafts for human approval`);
      errorsCount++;
    }
  }

  console.log(`  ✓ Validated template: ${wf.file} (${content.nodes.length} nodes)`);
}

// 3. Test n8n signature verification code against test vectors in node:vm
if (sampleSignatureCode && fs.existsSync(TEST_VECTORS_PATH)) {
  console.log('\n🧪 Testing n8n signature verification Code node inside node:vm sandbox...');
  const vectorsData = JSON.parse(fs.readFileSync(TEST_VECTORS_PATH, 'utf8'));

  for (const v of vectorsData.vectors) {
    const mockInput = {
      first: () => ({
        json: {
          headers: {
            'x-shop-signature': v.header
          },
          rawBody: v.payload,
          body: JSON.parse(v.payload)
        }
      })
    };

    const mockEnv = {
      SHOP_WEBHOOK_SECRET: v.secret_used
    };

    // Override Date.now for time window verification
    const sandbox = {
      require,
      Buffer,
      parseInt,
      Math,
      JSON,
      Date: class extends Date {
        static now() {
          return v.current_time * 1000;
        }
      },
      $input: mockInput,
      $env: mockEnv
    };

    let executedValid = false;
    let thrownError = null;

    try {
      const wrappedCode = `(function() {\n${sampleSignatureCode}\n})()`;
      const script = new vm.Script(wrappedCode);
      const context = vm.createContext(sandbox);
      const result = script.runInContext(context);
      if (Array.isArray(result) && result[0]?.json?.verified === true) {
        executedValid = true;
      }
    } catch (e) {
      thrownError = e.message;
    }

    if (executedValid !== v.expected_valid) {
      console.error(`❌ Vector '${v.name}' in n8n sandbox mismatch. Expected valid: ${v.expected_valid}, got: ${executedValid}. Error: ${thrownError}`);
      errorsCount++;
    } else {
      console.log(`  ✓ Sandbox vector '${v.name}': ${executedValid ? 'PASSED (valid signature verified)' : `PASSED (correctly rejected: ${thrownError})`}`);
    }
  }
} else {
  console.error('❌ Could not test signature node: missing code or test vectors.');
  errorsCount++;
}

if (errorsCount > 0) {
  console.error(`\n❌ Workflow validation finished with ${errorsCount} error(s).`);
  process.exit(1);
} else {
  console.log('\n✅ All n8n workflow templates and sandbox signature tests PASSED successfully.');
}

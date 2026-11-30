#!/usr/bin/env node

/**
 * Universal Verification Script for NovaTech Store Platform (Phase 15).
 * Executes backend test/audit suite, frontend test/audit suite, critical flow matrix,
 * and optional end-to-end tests with timing and summary reporting.
 *
 * Usage:
 *   node scripts/verify.mjs [--ci] [--e2e]
 */

import { execSync } from 'child_process';
import path from 'path';
import fs from 'fs';

const rootDir = process.cwd();
const backendDir = path.join(rootDir, 'backend');
const frontendDir = path.join(rootDir, 'frontend');

const args = process.argv.slice(2);
const isCI = args.includes('--ci');
const runE2E = args.includes('--e2e');

const phpExecutable = process.platform === 'win32' && fs.existsSync('F:/laragon/bin/php/PHP_8.2.8_Windows.x64/php.exe')
  ? 'F:/laragon/bin/php/PHP_8.2.8_Windows.x64/php.exe'
  : 'php';

const tasks = [
  // 1. Backend Group
  {
    group: 'Backend',
    name: 'Backend PHPUnit / Pest Suite',
    cwd: backendDir,
    cmd: `"${phpExecutable}" artisan test`,
  },
  {
    group: 'Backend',
    name: 'Backend Security Audit',
    cwd: backendDir,
    cmd: `"${phpExecutable}" artisan security:audit`,
  },
  {
    group: 'Backend',
    name: 'Backend Tests Audit (Anti-pattern Scan)',
    cwd: backendDir,
    cmd: `"${phpExecutable}" artisan tests:audit`,
  },
  {
    group: 'Backend',
    name: 'Backend Required PHP Extensions Check',
    cwd: backendDir,
    cmd: `"${phpExecutable}" artisan ops:extensions`,
  },
  {
    group: 'Backend',
    name: 'Backend Migration Safety & Zero-Downtime Lint',
    cwd: backendDir,
    cmd: `"${phpExecutable}" artisan migrations:lint`,
  },

  // 2. Frontend Group
  {
    group: 'Frontend',
    name: 'TypeScript Typecheck',
    cwd: frontendDir,
    cmd: 'npm run typecheck',
  },
  {
    group: 'Frontend',
    name: 'ESLint',
    cwd: frontendDir,
    cmd: 'npm run lint',
  },
  {
    group: 'Frontend',
    name: 'RTL Logical Direction Check',
    cwd: frontendDir,
    cmd: 'npm run check:rtl',
  },
  {
    group: 'Frontend',
    name: 'Vitest Unit & Integration Coverage',
    cwd: frontendDir,
    cmd: 'npm run test:coverage',
  },
  {
    group: 'Frontend',
    name: 'Vite Production Build',
    cwd: frontendDir,
    cmd: 'npm run build',
  },
  {
    group: 'Frontend',
    name: 'Production Dist Bundle & Security Check',
    cwd: rootDir,
    cmd: 'node scripts/check-dist.mjs',
  },
  {
    group: 'Frontend',
    name: 'Bundle Size Budget Check',
    cwd: frontendDir,
    cmd: 'npm run check:bundle',
  },
  {
    group: 'Frontend',
    name: 'Frontend Security Scan',
    cwd: rootDir,
    cmd: 'node scripts/security-scan.mjs',
  },
  {
    group: 'Frontend',
    name: 'Frontend Tests Audit',
    cwd: rootDir,
    cmd: 'node scripts/tests-audit.mjs',
  },

  // 3. Matrix Traceability & Production Readiness Group
  {
    group: 'Traceability',
    name: 'Critical Flows Matrix Generator',
    cwd: rootDir,
    cmd: 'node scripts/flow-matrix.mjs',
  },
  {
    group: 'Ops',
    name: 'Case Sensitivity & Windows->Linux Pitfalls Check',
    cwd: rootDir,
    cmd: 'node scripts/check-case.mjs',
  },
  {
    group: 'Ops',
    name: 'Environment Variables Documentation Freshness Check',
    cwd: rootDir,
    cmd: 'node scripts/env-docs.mjs --check',
  },

  // 4. Integrations & Automation Group
  {
    group: 'Integrations',
    name: 'Agent Tools Schema & Catalog Check',
    cwd: backendDir,
    cmd: `"${phpExecutable}" artisan integrations:tools --check`,
  },
  {
    group: 'Integrations',
    name: 'Webhook Signature Test Vectors Verification',
    cwd: rootDir,
    cmd: 'node scripts/webhook-verify.mjs --test',
  },
  {
    group: 'Integrations',
    name: 'n8n Workflow Templates & Sandbox Verification',
    cwd: rootDir,
    cmd: 'node scripts/validate-n8n-workflows.mjs',
  },
];

if (runE2E) {
  tasks.push({
    group: 'E2E',
    name: 'Playwright End-to-End Suite',
    cwd: frontendDir,
    cmd: 'npm run e2e',
  });
}

console.log('===============================================================');
console.log(` Starting Full System Verification ${isCI ? '[CI MODE]' : '[LOCAL MODE]'}`);
console.log('===============================================================\n');

const results = [];
let overallSuccess = true;

for (const task of tasks) {
  process.stdout.write(`⏳ [${task.group}] ${task.name}... `);
  const start = Date.now();

  try {
    execSync(task.cmd, {
      cwd: task.cwd,
      stdio: 'pipe',
      encoding: 'utf8',
      env: {
        ...process.env,
        CI: isCI ? 'true' : process.env.CI,
      },
    });
    const duration = ((Date.now() - start) / 1000).toFixed(2);
    console.log(`✅ PASS (${duration}s)`);
    results.push({ ...task, status: 'PASS', duration: `${duration}s` });
  } catch (error) {
    const duration = ((Date.now() - start) / 1000).toFixed(2);
    console.log(`❌ FAIL (${duration}s)`);
    if (error.stdout) console.error('\n--- STDOUT ---\n' + error.stdout);
    if (error.stderr) console.error('\n--- STDERR ---\n' + error.stderr);
    results.push({ ...task, status: 'FAIL', duration: `${duration}s`, error: error.message });
    overallSuccess = false;
    break; // Stop on first failing task
  }
}

console.log('\n===============================================================');
console.log(' Verification Summary Table');
console.log('===============================================================');
console.log('| Group        | Task Name                              | Status  | Duration |');
console.log('| :----------- | :------------------------------------- | :------ | :------- |');

for (const r of results) {
  const statusStr = r.status === 'PASS' ? '✅ PASS' : '❌ FAIL';
  console.log(`| ${r.group.padEnd(12)} | ${r.name.padEnd(38)} | ${statusStr} | ${r.duration.padStart(8)} |`);
}
console.log('===============================================================\n');

if (!overallSuccess) {
  console.error('❌ Verification failed. Please resolve the issue above.\n');
  process.exit(1);
} else {
  console.log('🎉 All verification gates passed successfully!\n');
  process.exit(0);
}

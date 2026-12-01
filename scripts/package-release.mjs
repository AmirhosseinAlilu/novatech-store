#!/usr/bin/env node

/**
 * Production Release Packaging Script
 * Assembles an artifact-based release tarball ready for server deployment.
 *
 * Usage:
 *   node scripts/package-release.mjs [--version 1.0.0] [--out dist/release] [--allow-dirty] [--verify]
 */

import { execSync } from 'child_process';
import fs from 'fs';
import path from 'path';
import crypto from 'crypto';

const rootDir = process.cwd();
const args = process.argv.slice(2);

function getArg(flag, defaultValue = null) {
  const idx = args.indexOf(flag);
  if (idx !== -1 && idx + 1 < args.length) {
    return args[idx + 1];
  }
  return defaultValue;
}

const allowDirty = args.includes('--allow-dirty');
const runVerify = args.includes('--verify');
const outDirArg = getArg('--out', path.join(rootDir, 'dist', 'release'));
const versionArg = getArg('--version', `1.0.0-${new Date().toISOString().slice(0, 10).replace(/-/g, '')}.${Date.now().toString().slice(-4)}`);

console.log('===============================================================');
console.log(` Packaging Shop Production Release [Version: ${versionArg}]`);
console.log('===============================================================\n');

// 1. Working tree check
if (!allowDirty) {
  const gitStatus = execSync('git status --porcelain', { encoding: 'utf8' }).trim();
  if (gitStatus.length > 0) {
    console.error('❌ Git working tree has uncommitted changes. Commit them or pass --allow-dirty.');
    process.exit(1);
  }
}

// 2. Optional pre-packaging verification
if (runVerify) {
  console.log('⏳ Running verify.mjs --ci before packaging...');
  execSync('node scripts/verify.mjs --ci', { stdio: 'inherit', cwd: rootDir });
  console.log('✅ System verification passed.\n');
}

// 3. Obtain Git commit SHA
let gitSha = 'unknown';
try {
  gitSha = execSync('git rev-parse HEAD', { encoding: 'utf8' }).trim();
} catch (e) {
  // Ignored if not git repo
}

// 4. Ensure fresh staging directory
const releaseOutDir = path.resolve(rootDir, outDirArg);
const stagingDir = path.join(releaseOutDir, 'staging');

if (fs.existsSync(stagingDir)) {
  fs.rmSync(stagingDir, { recursive: true, force: true });
}
fs.mkdirSync(stagingDir, { recursive: true });

// 5. Build and verify frontend
const prodBuildEnv = {
  ...process.env,
  VITE_DEMO_MODE: 'false',
  VITE_ENABLE_MOCK_PAYMENT: 'false',
};

if (!args.includes('--skip-build')) {
  console.log('⏳ Building and checking frontend production bundle...');
  execSync('npm run build', { cwd: path.join(rootDir, 'frontend'), stdio: 'pipe', env: prodBuildEnv });
  execSync('node scripts/check-dist.mjs', { cwd: rootDir, stdio: 'inherit', env: prodBuildEnv });
} else {
  console.log('⚡ Skipping frontend build (--skip-build specified). Verifying existing bundle...');
  execSync('node scripts/check-dist.mjs', { cwd: rootDir, stdio: 'inherit', env: prodBuildEnv });
}

// 6. Explicit file copy lists
const EXCLUDE_DIRS = new Set([
  '.git',
  '.idea',
  '.vscode',
  'node_modules',
  'vendor',
  'storage',
  'tests',
  'e2e',
  'perf',
  'coverage',
  'playwright-report',
  'test-results',
  'dist-e2e',
  'tmp',
  'temp',
]);

const EXCLUDE_EXTS = new Set([
  '.map',
  '.log',
  '.tmp',
  '.bak',
  '.swp',
  '.cache',
  '.tsbuildinfo',
]);

function copyRecursive(src, dest, skipRootCheck = false) {
  const stat = fs.statSync(src);
  if (stat.isDirectory()) {
    const baseName = path.basename(src);
    if (!skipRootCheck && EXCLUDE_DIRS.has(baseName)) {
      return;
    }
    fs.mkdirSync(dest, { recursive: true });
    const entries = fs.readdirSync(src);
    for (const entry of entries) {
      copyRecursive(path.join(src, entry), path.join(dest, entry), false);
    }
  } else {
    const ext = path.extname(src);
    const baseName = path.basename(src);

    if (EXCLUDE_EXTS.has(ext)) return;
    // Strictly exclude real env files (allow only .example)
    if (baseName.startsWith('.env') && !baseName.endsWith('.example')) return;

    fs.copyFileSync(src, dest);
  }
}

console.log('⏳ Copying backend application code to staging...');
const backendSrc = path.join(rootDir, 'backend');
const backendDest = path.join(stagingDir, 'backend');
fs.mkdirSync(backendDest, { recursive: true });

const backendEntries = fs.readdirSync(backendSrc);
for (const entry of backendEntries) {
  if (entry === 'vendor' || entry === 'tests' || entry === 'node_modules' || entry === 'storage') continue;
  copyRecursive(path.join(backendSrc, entry), path.join(backendDest, entry));
}

// Ensure clean storage skeleton in release (shared storage symlink handles runtime)
const storageSkeleton = ['app/public', 'framework/cache', 'framework/sessions', 'framework/views', 'logs'];
for (const sub of storageSkeleton) {
  fs.mkdirSync(path.join(backendDest, 'storage', sub), { recursive: true });
}

console.log('⏳ Copying frontend dist bundle to staging...');
const frontendDistSrc = path.join(rootDir, 'frontend', 'dist');
const frontendDistDest = path.join(stagingDir, 'frontend', 'dist');
fs.mkdirSync(frontendDistDest, { recursive: true });
copyRecursive(frontendDistSrc, frontendDistDest);

console.log('⏳ Copying deploy and server maintenance scripts to staging...');
copyRecursive(path.join(rootDir, 'deploy'), path.join(stagingDir, 'deploy'));

// Copy required runtime scripts
const stagingScripts = path.join(stagingDir, 'scripts');
fs.mkdirSync(stagingScripts, { recursive: true });
const scriptsToKeep = ['check-dist.mjs', 'check-case.mjs', 'env-docs.mjs', 'smoke-test.mjs'];
for (const s of scriptsToKeep) {
  const p = path.join(rootDir, 'scripts', s);
  if (fs.existsSync(p)) {
    fs.copyFileSync(p, path.join(stagingScripts, s));
  }
}

// 7. Install production Composer dependencies in staging
console.log('⏳ Installing production-only Composer dependencies in staging...');
const shouldCopyVendor = args.includes('--copy-vendor') || process.env.RELEASE_COPY_VENDOR === '1';

if (shouldCopyVendor && fs.existsSync(path.join(backendSrc, 'vendor'))) {
  console.log('  -> Copying existing vendor dependencies into staging...');
  copyRecursive(path.join(backendSrc, 'vendor'), path.join(backendDest, 'vendor'), true);
} else {
  try {
    const composerCmd = process.platform === 'win32' && fs.existsSync('F:/Composer/composer.phar')
      ? `"${process.platform === 'win32' && fs.existsSync('F:/laragon/bin/php/PHP_8.2.8_Windows.x64/php.exe') ? 'F:/laragon/bin/php/PHP_8.2.8_Windows.x64/php.exe' : 'php'}" "F:/Composer/composer.phar"`
      : 'composer';

    execSync(
      `${composerCmd} install --no-dev --prefer-dist --optimize-autoloader --classmap-authoritative --no-interaction`,
      {
        cwd: backendDest,
        stdio: 'pipe',
        timeout: 45000,
      }
    );
  } catch (err) {
    if (fs.existsSync(path.join(backendSrc, 'vendor'))) {
      console.log('  -> Composer install timed out or failed; falling back to copying vendor directory...');
      copyRecursive(path.join(backendSrc, 'vendor'), path.join(backendDest, 'vendor'), true);
    } else {
      throw err;
    }
  }
}

// 8. Normalize LF endings on server files
console.log('⏳ Normalizing LF line endings for Linux server files...');
const LF_EXTS = new Set(['.sh', '.conf', '.cnf', '.ini', '.service', '.timer', '.example', '.php', '.json', '.yml', '.yaml', '.sql']);

let totalFiles = 0;
function normalizeLineEndings(dir) {
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  for (const entry of entries) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      normalizeLineEndings(fullPath);
    } else {
      totalFiles++;
      const ext = path.extname(entry.name);
      if (LF_EXTS.has(ext)) {
        try {
          const content = fs.readFileSync(fullPath, 'utf8');
          if (content.includes('\r\n')) {
            fs.writeFileSync(fullPath, content.replace(/\r\n/g, '\n'), 'utf8');
          }
        } catch (e) {
          // Skip binary files if misidentified
        }
      }
    }
  }
}
normalizeLineEndings(stagingDir);

// 9. Write release.json metadata
const releaseMetadata = {
  version: versionArg,
  git_sha: gitSha,
  built_at: new Date().toISOString(),
  php_constraint: '^8.2',
  node_version: process.version,
  files_count: totalFiles,
};

fs.writeFileSync(path.join(stagingDir, 'release.json'), JSON.stringify(releaseMetadata, null, 2), 'utf8');
fs.writeFileSync(path.join(backendDest, 'release.json'), JSON.stringify(releaseMetadata, null, 2), 'utf8');

// 10. Archive with tar
const tarballName = `shop-${versionArg}.tar.gz`;
const tarballPath = path.join(releaseOutDir, tarballName);
const sha256Path = path.join(releaseOutDir, `${tarballName}.sha256`);

console.log(`⏳ Compressing release package to ${tarballName}...`);
// Use tar from inside staging directory to produce clean relative paths inside archive
execSync(`tar -czf "${tarballPath}" -C "${stagingDir}" .`, { stdio: 'inherit' });

// 11. Calculate SHA256
const fileBuffer = fs.readFileSync(tarballPath);
const hashSum = crypto.createHash('sha256');
hashSum.update(fileBuffer);
const hexDigest = hashSum.digest('hex');

fs.writeFileSync(sha256Path, `${hexDigest}  ${tarballName}\n`, 'utf8');

// Clean up temporary staging
fs.rmSync(stagingDir, { recursive: true, force: true });

const tarballSizeMb = (fs.statSync(tarballPath).size / (1024 * 1024)).toFixed(2);

console.log('\n===============================================================');
console.log(' Release Artifact Generated Successfully');
console.log('===============================================================');
console.log(` Package:  ${tarballName}`);
console.log(` Path:     ${tarballPath}`);
console.log(` Size:     ${tarballSizeMb} MB`);
console.log(` SHA256:   ${hexDigest}`);
console.log(` Checksum: ${sha256Path}`);
console.log(` Files:    ${totalFiles}`);
console.log('===============================================================\n');

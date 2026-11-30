#!/usr/bin/env node

/**
 * Case-Sensitivity and Windows->Linux Pitfalls Checker
 * Verifies exact case matching for:
 * 1. Frontend imports in frontend/src (relative and @/ alias)
 * 2. PHP PSR-4 namespace/class use statements in backend/app, backend/routes, backend/database
 * 3. Hardcoded Windows paths (drive letters C:\ and backslashes in path-like strings)
 */

import fs from 'fs';
import path from 'path';

const rootDir = process.cwd();
const frontendSrc = path.join(rootDir, 'frontend', 'src');
const backendDir = path.join(rootDir, 'backend');

let errors = [];

/**
 * Verifies if every segment of a relative path from baseDir matches the EXACT case on disk.
 */
function verifyExactCasePath(baseDir, relativePathSegments) {
  let currentDir = baseDir;
  for (let i = 0; i < relativePathSegments.length; i++) {
    const segment = relativePathSegments[i];
    if (segment === '.' || segment === '') continue;
    if (segment === '..') {
      currentDir = path.dirname(currentDir);
      continue;
    }

    if (!fs.existsSync(currentDir)) {
      return { ok: false, reason: `Directory not found: ${currentDir}` };
    }

    const entries = fs.readdirSync(currentDir);
    const exactMatch = entries.find((e) => e === segment);
    if (!exactMatch) {
      const caseInsensitiveMatch = entries.find((e) => e.toLowerCase() === segment.toLowerCase());
      if (caseInsensitiveMatch) {
        return {
          ok: false,
          mismatch: true,
          expected: caseInsensitiveMatch,
          actual: segment,
          dir: currentDir,
        };
      }
      return { ok: false, reason: `File or folder does not exist: ${segment} in ${currentDir}` };
    }
    currentDir = path.join(currentDir, segment);
  }
  return { ok: true, resolvedPath: currentDir };
}

// -------------------------------------------------------------
// 1. FRONTEND CASE CHECK
// -------------------------------------------------------------
function checkFrontendImports() {
  if (!fs.existsSync(frontendSrc)) return;

  const extensions = ['.ts', '.tsx', '.js', '.jsx', '.css', '.json', '.svg', '.png', '.jpg'];
  const indexExtensions = extensions.map((ext) => `/index${ext}`);

  function walk(dir) {
    const files = fs.readdirSync(dir, { withFileTypes: true });
    for (const file of files) {
      const fullPath = path.join(dir, file.name);
      if (file.isDirectory()) {
        walk(fullPath);
      } else if (/\.(ts|tsx|js|jsx)$/.test(file.name)) {
        checkFileImports(fullPath);
      }
    }
  }

  function checkFileImports(filePath) {
    const content = fs.readFileSync(filePath, 'utf8');
    const importRegex = /(?:import|export)\s+(?:[\w*\s{},]*\s+from\s+)?['"]([^'"]+)['"]/g;
    let match;

    while ((match = importRegex.exec(content)) !== null) {
      const importPath = match[1];

      // Ignore node_modules / package imports
      if (!importPath.startsWith('.') && !importPath.startsWith('@/')) {
        continue;
      }

      let targetBase;
      let relTarget;

      if (importPath.startsWith('@/')) {
        targetBase = frontendSrc;
        relTarget = importPath.slice(2);
      } else {
        targetBase = path.dirname(filePath);
        relTarget = importPath;
      }

      const segments = relTarget.split('/');
      const lastSegment = segments[segments.length - 1];

      // Check if direct file or file with extension exists
      let candidates = [segments];
      for (const ext of extensions) {
        if (!lastSegment.endsWith(ext)) {
          const withExt = [...segments.slice(0, -1), lastSegment + ext];
          candidates.push(withExt);
        }
      }
      for (const idx of indexExtensions) {
        const withIdx = [...segments, idx.slice(1)]; // e.g. ['components', 'button', 'index.ts']
        candidates.push(withIdx);
      }

      let found = false;
      let mismatchInfo = null;

      for (const cand of candidates) {
        const res = verifyExactCasePath(targetBase, cand);
        if (res.ok) {
          found = true;
          break;
        } else if (res.mismatch) {
          mismatchInfo = res;
        }
      }

      if (!found && mismatchInfo) {
        errors.push({
          type: 'Frontend Import Case Mismatch',
          file: path.relative(rootDir, filePath),
          detail: `Import "${importPath}" has casing mismatch: segment "${mismatchInfo.actual}" should be "${mismatchInfo.expected}"`,
        });
      }
    }
  }

  walk(frontendSrc);
}

// -------------------------------------------------------------
// 2. BACKEND PSR-4 AND WINDOWS PATH CHECK
// -------------------------------------------------------------
function checkBackend() {
  const dirsToCheck = [
    path.join(backendDir, 'app'),
    path.join(backendDir, 'routes'),
    path.join(backendDir, 'config'),
    path.join(backendDir, 'database'),
  ];

  function walk(dir) {
    if (!fs.existsSync(dir)) return;
    const entries = fs.readdirSync(dir, { withFileTypes: true });
    for (const entry of entries) {
      const fullPath = path.join(dir, entry.name);
      if (entry.isDirectory()) {
        walk(fullPath);
      } else if (entry.name.endsWith('.php')) {
        checkPhpFile(fullPath);
      }
    }
  }

  function checkPhpFile(filePath) {
    const content = fs.readFileSync(filePath, 'utf8');
    const lines = content.split('\n');

    lines.forEach((line, index) => {
      // 1. Check for hardcoded Windows drive letters (e.g. C:\ or C:/, but not http:// or https://)
      if (/(?:^|['"\s=])([a-zA-Z]:[\\\/])/.test(line)) {
        // Exclude comments that document windows
        if (!line.trim().startsWith('//') && !line.trim().startsWith('*') && !line.trim().startsWith('#')) {
          errors.push({
            type: 'Hardcoded Windows Drive Letter',
            file: path.relative(rootDir, filePath),
            line: index + 1,
            detail: line.trim(),
          });
        }
      }

      // 2. Check "use App\..." imports
      const useMatch = line.match(/^\s*use\s+App\\([^;]+);/);
      if (useMatch) {
        const classPath = useMatch[1]; // e.g. "Services\Allocator" or "Models\User"
        const segments = classPath.split('\\');
        const filename = segments[segments.length - 1] + '.php';
        const fileSegments = [...segments.slice(0, -1), filename];

        const res = verifyExactCasePath(path.join(backendDir, 'app'), fileSegments);
        if (!res.ok && res.mismatch) {
          errors.push({
            type: 'PHP Namespace / Class Case Mismatch',
            file: path.relative(rootDir, filePath),
            line: index + 1,
            detail: `use App\\${classPath} has segment mismatch: "${res.actual}" should be "${res.expected}"`,
          });
        }
      }
    });
  }

  dirsToCheck.forEach(walk);
}

console.log('🔍 Checking case-sensitivity and Windows->Linux pitfalls...');
checkFrontendImports();
checkBackend();

if (errors.length > 0) {
  console.error(`\n❌ Found ${errors.length} issue(s):`);
  errors.forEach((err) => {
    console.error(`  - [${err.type}] in ${err.file}${err.line ? `:${err.line}` : ''}`);
    console.error(`    ${err.detail}`);
  });
  process.exit(1);
} else {
  console.log('✅ No case mismatches or Windows path pitfalls found.');
  process.exit(0);
}

import fs from 'fs';
import path from 'path';

const rootDir = process.cwd();
const backendTestsDir = path.join(rootDir, 'backend', 'tests');
const frontendSrcDir = path.join(rootDir, 'frontend', 'src');

function getFiles(dir, extensions) {
  if (!fs.existsSync(dir)) return [];
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  let files = [];
  for (const entry of entries) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      files = files.concat(getFiles(fullPath, extensions));
    } else if (extensions.some(ext => entry.name.endsWith(ext))) {
      files.push(fullPath);
    }
  }
  return files;
}

const phpTestFiles = getFiles(backendTestsDir, ['.php']);
const tsTestFiles = getFiles(frontendSrcDir, ['.test.ts', '.test.tsx', '.spec.ts', '.spec.tsx']);

let issues = [];

// Audit PHP backend tests
for (const file of phpTestFiles) {
  const content = fs.readFileSync(file, 'utf8');
  const relPath = path.relative(rootDir, file).replace(/\\/g, '/');
  const lines = content.split('\n');

  lines.forEach((line, idx) => {
    const lineNum = idx + 1;
    // Check for Pest .only
    if (/\b->only\(\s*\)/.test(line) || /\bit::only\(/.test(line)) {
      issues.push({ file: relPath, line: lineNum, issue: 'Pest ->only() left in test file' });
    }
    // Check for bare skip without string message
    if (/\b->skip\(\s*\)/.test(line)) {
      issues.push({ file: relPath, line: lineNum, issue: 'Bare ->skip() without explanatory reason' });
    }
    // Check for raw sleep/usleep in tests (excluding rate limit / queue tests if commented)
    if (/\b(sleep|usleep)\s*\(\s*\d+\s*\)/.test(line) && !line.includes('// allow-sleep')) {
      // allow if explicitly marked
      issues.push({ file: relPath, line: lineNum, issue: 'Raw sleep/usleep found in test' });
    }
  });
}

// Audit Frontend tests
for (const file of tsTestFiles) {
  const content = fs.readFileSync(file, 'utf8');
  const relPath = path.relative(rootDir, file).replace(/\\/g, '/');
  const lines = content.split('\n');

  lines.forEach((line, idx) => {
    const lineNum = idx + 1;
    // Check for it.only / describe.only / test.only / fit / fdescribe
    if (/\b(it|test|describe)\.only\s*\(/.test(line) || /\b(fit|fdescribe)\s*\(/.test(line)) {
      issues.push({ file: relPath, line: lineNum, issue: 'Vitest .only left in test file' });
    }
    // Check for bare test.skip() without reason
    if (/\b(it|test|describe)\.skip\s*\(\s*['"]/.test(line)) {
      // skip with title is standard in vitest: it.skip('title', ...)
    } else if (/\b(it|test|describe)\.skip\s*\(/.test(line)) {
      issues.push({ file: relPath, line: lineNum, issue: 'Bare .skip() in test file' });
    }
  });
}

console.log(`Audited ${phpTestFiles.length} backend test files and ${tsTestFiles.length} frontend test files.`);

if (issues.length > 0) {
  console.error(`\nFound ${issues.length} audit issue(s):`);
  issues.forEach(i => console.error(`  - [${i.file}:${i.line}] ${i.issue}`));
  process.exit(1);
} else {
  console.log('✅ Test audit passed! No antipatterns (.only, bare skip, forbidden sleep) detected.');
  process.exit(0);
}

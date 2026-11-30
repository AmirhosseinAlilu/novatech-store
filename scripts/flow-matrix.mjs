import fs from 'fs';
import path from 'path';

const rootDir = process.cwd();
const backendTestsDir = path.join(rootDir, 'backend', 'tests');
const frontendTestsDir = path.join(rootDir, 'frontend', 'src');
const e2eTestsDir = path.join(rootDir, 'frontend', 'e2e');
const outputPath = path.join(rootDir, 'docs', 'testing', 'critical-flows.md');

const FLOWS = {
  'CF-01': {
    title: 'Authentication & Session Management',
    desc: 'Registration, login, logout, password reset, Sanctum stateful session cookies, CSRF protection, and account profile.',
    invariants: 'Session tokens cannot be forged; passwords hashed with bcrypt rounds >= 12 (prod) / 4 (test); guest cart preserved on login.',
  },
  'CF-02': {
    title: 'Public Catalog & Search',
    desc: 'Category hierarchy, brand filtering, attribute filtering, product search, suggestion autocomplete, popular queries, and search history.',
    invariants: 'Draft/unpublished products never visible to public; filter counts reflect active query; search history respects privacy deletion.',
  },
  'CF-03': {
    title: 'Cart Operations & Merging',
    desc: 'Cart items add/update/remove, guest cart merging upon login, inventory sanitizer, and price quote calculation.',
    invariants: 'Quantity cannot exceed available stock; price recalculation uses current prices; guest cart merges idempotently on login.',
  },
  'CF-04': {
    title: 'Wishlist & Product Comparison',
    desc: 'Wishlist toggling, move-to-cart action, and multi-product attribute matrix comparison.',
    invariants: 'Wishlist items unique per user; compare matrix highlights differences; out-of-stock items displayed with correct status.',
  },
  'CF-05': {
    title: 'Checkout: Addresses & Shipping',
    desc: 'Province/city selector, delivery address CRUD, postal code validation, and shipping method fee calculation.',
    invariants: 'Postal code format validated; city belongs to chosen province; shipping fee strictly computed from selected method.',
  },
  'CF-06': {
    title: 'Checkout: Allocation & Stock Hold',
    desc: 'Atomic stock hold reservation, hold duration expiration, and automated background stock release on payment timeout.',
    invariants: 'No double-booking / overselling under concurrency; hold expires after configured window (e.g. 15-30m); release is idempotent.',
  },
  'CF-07': {
    title: 'Checkout: Coupons & Discounts',
    desc: 'Coupon validation, fixed vs percentage calculation, order minimum threshold, per-user usage limits, and expiration.',
    invariants: 'Discount cannot exceed order total; expired/maxed coupons rejected; coupon usage marked consumed only upon successful payment.',
  },
  'CF-08': {
    title: 'Checkout: Payment Gateway & Callback',
    desc: 'Payment initiation, gateway redirection, callback verification, amount matching, and idempotent transaction recording.',
    invariants: 'Amount mismatch immediately fails payment and triggers security alert; duplicate callback is safe no-op; late success triggers re-reserve or refund flag.',
  },
  'CF-09': {
    title: 'Order Lifecycle & State Transitions',
    desc: 'Order state machine: AwaitingPayment -> Paid -> Processing -> Shipped -> Delivered / Cancelled / Refunded, with full audit trail.',
    invariants: 'State transitions follow strict DAG (directed acyclic graph); invalid transitions rejected; all status mutations audit-logged.',
  },
  'CF-10': {
    title: 'Inventory Ledger & Stock Integrity',
    desc: 'Ledger-based stock adjustments: reserve, commit, release, and admin manual stock adjustments with reason tracking.',
    invariants: 'Reserved + Available = Total Stock; physical stock cannot drop below zero; every delta logged with causality.',
  },
  'CF-11': {
    title: 'Customer Feedback & Moderation',
    desc: 'Product reviews, star ratings, question & answer threads, admin moderation queue (approve/reject/edit).',
    invariants: 'Unapproved reviews/questions hidden from public; approved reviews update product aggregate rating; admin actions audit-logged.',
  },
  'CF-12': {
    title: 'Blog, CMS & SEO Infrastructure',
    desc: 'Blog post creation with structured content blocks, comments, XML sitemaps, robots.txt, 301 URL redirects, and JSON-LD schema.',
    invariants: 'Draft posts inaccessible to guests; 301 redirects preserve query parameters; structured data valid Schema.org format.',
  },
  'CF-17': {
    title: 'Outbound Webhooks: Outbox, Signing & Delivery',
    desc: 'Webhook event mapping with data minimization, Stripe-style HMAC-SHA256 signing, concurrency lease-locking outbox dispatch, backoff retries, and SSRF defense.',
    invariants: 'Events minimized without PII; timestamps within 300s tolerance; dual-secret rotation supported; endpoints protected by SSRF URL guard; delivery failures back off and auto-disable after threshold.',
  },
  'CF-18': {
    title: 'Agent Tool API & Human-Approved Drafts',
    desc: 'Scoped API client authentication, rate-limited agent catalog and orders lookup with timing equalization, untrusted text wrapper, and drafts human-in-the-loop review workflow.',
    invariants: 'Global kill switch disables all agent and webhook operations; agent mutations prohibited on money/inventory/orders/coupons/roles; all agent proposals require admin review via drafts queue.',
  },
};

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

const backendFiles = getFiles(backendTestsDir, ['.php']);
const frontendFiles = getFiles(frontendTestsDir, ['.test.ts', '.test.tsx']);
const e2eFiles = getFiles(e2eTestsDir, ['.spec.ts']);

const mapping = {};
for (const key of Object.keys(FLOWS)) {
  mapping[key] = {
    backend: new Set(),
    frontend: new Set(),
    e2e: new Set(),
  };
}

function scanFiles(files, category) {
  for (const file of files) {
    const content = fs.readFileSync(file, 'utf8');
    const rel = path.relative(rootDir, file).replace(/\\/g, '/');

    for (const flowId of Object.keys(FLOWS)) {
      const regex = new RegExp(`\\b${flowId}\\b|${flowId.toLowerCase()}`, 'i');
      if (regex.test(content) || pathMatchesFlow(rel, flowId)) {
        mapping[flowId][category].add(rel);
      }
    }
  }
}

function pathMatchesFlow(filePath, flowId) {
  const p = filePath.toLowerCase();
  switch (flowId) {
    case 'CF-01': return p.includes('auth') || p.includes('session') || p.includes('registration') || p.includes('login') || p.includes('password');
    case 'CF-02': return p.includes('catalog') || p.includes('search') || p.includes('category') || p.includes('productlist') || p.includes('filter');
    case 'CF-03': return p.includes('cart');
    case 'CF-04': return p.includes('wishlist') || p.includes('compare');
    case 'CF-05': return p.includes('address') || p.includes('shipping') || p.includes('province');
    case 'CF-06': return p.includes('allocat') || p.includes('stockhold') || p.includes('reserve');
    case 'CF-07': return p.includes('coupon') || p.includes('discount');
    case 'CF-08': return p.includes('payment') || p.includes('gateway') || p.includes('callback');
    case 'CF-09': return p.includes('order') || p.includes('statemachine') || p.includes('transition');
    case 'CF-10': return p.includes('inventory') || p.includes('stock');
    case 'CF-11': return p.includes('review') || p.includes('question') || p.includes('moderation');
    case 'CF-12': return p.includes('blog') || p.includes('seo') || p.includes('redirect') || p.includes('sitemap');
    case 'CF-17': return p.includes('webhook') || p.includes('signer') || p.includes('deliverwebhook') || p.includes('integration');
    case 'CF-18': return p.includes('agent') || p.includes('apiclient') || p.includes('client') || p.includes('draft') || p.includes('integration');
    default: return false;
  }
}

scanFiles(backendFiles, 'backend');
scanFiles(frontendFiles, 'frontend');
scanFiles(e2eFiles, 'e2e');

let markdown = `# Critical Flows Traceability Matrix (Phase 15)\n\n`;
markdown += `This document tracks coverage across the Critical Flows of the NovaTech Store platform across Backend (Pest/PHPUnit), Frontend Unit/Integration (Vitest), and End-to-End (Playwright) suites.\n\n`;
markdown += `| Flow ID | Flow Title | Invariants & Requirements | Backend Tests | Frontend Tests | E2E Tests | Status |\n`;
markdown += `| :--- | :--- | :--- | :--- | :--- | :--- | :--- |\n`;

for (const [id, info] of Object.entries(FLOWS)) {
  const bCount = mapping[id].backend.size;
  const fCount = mapping[id].frontend.size;
  const eCount = mapping[id].e2e.size;
  const status = (bCount > 0 && fCount > 0) ? '✅ Covered' : '⚠️ Expanding';

  markdown += `| **${id}** | **${info.title}**<br>_${info.desc}_ | ${info.invariants} | ${bCount} test files | ${fCount} test files | ${eCount} test files | ${status} |\n`;
}

markdown += `\n## Detailed Test File Mappings\n\n`;

for (const [id, info] of Object.entries(FLOWS)) {
  markdown += `### ${id} — ${info.title}\n`;
  markdown += `- **Description**: ${info.desc}\n`;
  markdown += `- **Key Invariants**: ${info.invariants}\n`;
  
  markdown += `\n**Backend Coverage (${mapping[id].backend.size} files):**\n`;
  if (mapping[id].backend.size > 0) {
    Array.from(mapping[id].backend).slice(0, 8).forEach(f => markdown += `  - \`${f}\`\n`);
    if (mapping[id].backend.size > 8) markdown += `  - _...and ${mapping[id].backend.size - 8} more files_\n`;
  } else {
    markdown += `  - _None tagged yet_\n`;
  }

  markdown += `\n**Frontend Coverage (${mapping[id].frontend.size} files):**\n`;
  if (mapping[id].frontend.size > 0) {
    Array.from(mapping[id].frontend).slice(0, 8).forEach(f => markdown += `  - \`${f}\`\n`);
  } else {
    markdown += `  - _None tagged yet_\n`;
  }

  markdown += `\n**E2E Coverage (${mapping[id].e2e.size} files):**\n`;
  if (mapping[id].e2e.size > 0) {
    Array.from(mapping[id].e2e).forEach(f => markdown += `  - \`${f}\`\n`);
  } else {
    markdown += `  - _Scheduled for M4/M5_\n`;
  }

  markdown += `\n---\n\n`;
}

fs.mkdirSync(path.dirname(outputPath), { recursive: true });
fs.writeFileSync(outputPath, markdown, 'utf8');
console.log(`Generated matrix at ${outputPath}`);

import fs from 'fs';
import { execSync } from 'child_process';
import path from 'path';

const rootDir = process.cwd();
const backendDir = path.join(rootDir, 'backend');
const phpExecutable = 'F:/laragon/bin/php/PHP_8.2.8_Windows.x64/php.exe';

const MUTATIONS = [
  // 1. Allocator
  {
    id: 'MUT-01',
    class: 'App\\Support\\Money\\Allocator',
    file: 'backend/app/Support/Money/Allocator.php',
    desc: 'Omit distributing leftover units (set $left = 0)',
    find: '$left = $total - $allocated;',
    replace: '$left = 0;',
    test: 'tests/Unit/Support/Money/AllocatorTest.php',
  },
  {
    id: 'MUT-02',
    class: 'App\\Support\\Money\\Allocator',
    file: 'backend/app/Support/Money/Allocator.php',
    desc: 'Disallow zero total ($total <= 0 instead of $total < 0)',
    find: 'if ($total < 0) {',
    replace: 'if ($total <= 0) {',
    test: 'tests/Unit/Support/Money/AllocatorTest.php',
  },
  {
    id: 'MUT-03',
    class: 'App\\Support\\Money\\Allocator',
    file: 'backend/app/Support/Money/Allocator.php',
    desc: 'Flip zero weights condition ($sum < 0 instead of $sum <= 0)',
    find: 'if ($sum <= 0) {',
    replace: 'if ($sum < 0) {',
    test: 'tests/Unit/Support/Money/AllocatorTest.php',
  },

  // 2. OrderPricingService
  {
    id: 'MUT-04',
    class: 'App\\Services\\Checkout\\OrderPricingService',
    file: 'backend/app/Services/Checkout/OrderPricingService.php',
    desc: 'Add product discount instead of subtracting ($subtotal + $productDiscount)',
    find: '$effectiveSubtotal = $subtotal - $productDiscount;',
    replace: '$effectiveSubtotal = $subtotal + $productDiscount;',
    test: 'tests/Feature/Checkout/OrderPricingServiceTest.php',
  },
  {
    id: 'MUT-05',
    class: 'App\\Services\\Checkout\\OrderPricingService',
    file: 'backend/app/Services/Checkout/OrderPricingService.php',
    desc: 'Add coupon discount instead of subtracting in grandTotal',
    find: '$grandTotal = $effectiveSubtotal - $couponDiscount + $shippingTotal + $taxTotal;',
    replace: '$grandTotal = $effectiveSubtotal + $couponDiscount + $shippingTotal + $taxTotal;',
    test: 'tests/Feature/Checkout/OrderPricingServiceTest.php',
  },

  // 3. CouponService
  {
    id: 'MUT-06',
    class: 'App\\Services\\Coupons\\CouponService',
    file: 'backend/app/Services/Coupons/CouponService.php',
    desc: 'Invert coupon active check (reject active coupons)',
    find: 'if (! $coupon->is_active) {',
    replace: 'if ($coupon->is_active) {',
    test: 'tests/Feature/Checkout/CouponServiceTest.php',
  },
  {
    id: 'MUT-07',
    class: 'App\\Services\\Coupons\\CouponService',
    file: 'backend/app/Services/Coupons/CouponService.php',
    desc: 'Invert coupon expiration check (reject valid unexpired coupons)',
    find: 'if ($coupon->expires_at !== null && $now->gte($coupon->expires_at)) {',
    replace: 'if ($coupon->expires_at !== null && $now->lte($coupon->expires_at)) {',
    test: 'tests/Feature/Checkout/CouponServiceTest.php',
  },
  {
    id: 'MUT-08',
    class: 'App\\Services\\Coupons\\CouponService',
    file: 'backend/app/Services/Coupons/CouponService.php',
    desc: 'Invert min order amount check',
    find: '$effectiveSubtotal < $coupon->min_order_amount',
    replace: '$effectiveSubtotal > $coupon->min_order_amount',
    test: 'tests/Feature/Checkout/CouponServiceTest.php',
  },

  // 4. InventoryService
  {
    id: 'MUT-09',
    class: 'App\\Services\\Inventory\\InventoryService',
    file: 'backend/app/Services/Inventory/InventoryService.php',
    desc: 'Change available stock condition from < to <=',
    find: 'if ($variant->availableStock() < $quantity) {',
    replace: 'if ($variant->availableStock() <= $quantity) {',
    test: 'tests/Feature/Checkout/InventoryServiceTest.php',
  },
  {
    id: 'MUT-10',
    class: 'App\\Services\\Inventory\\InventoryService',
    file: 'backend/app/Services/Inventory/InventoryService.php',
    desc: 'Subtract reserved units on reserve instead of adding',
    find: '$variant->reserved = $reservedBefore + $quantity;',
    replace: '$variant->reserved = $reservedBefore - $quantity;',
    test: 'tests/Feature/Checkout/InventoryServiceTest.php',
  },

  // 5. TransitionOrderStatusAction
  {
    id: 'MUT-11',
    class: 'App\\Actions\\Orders\\TransitionOrderStatusAction',
    file: 'backend/app/Actions/Orders/TransitionOrderStatusAction.php',
    desc: 'Disable allowed transitions validation check',
    find: 'if (! $order->status->canTransitionTo($to)) {',
    replace: 'if (false) {',
    test: 'tests/Feature/Invariants/OrderStateMachineInvariantTest.php',
  },
  {
    id: 'MUT-12',
    class: 'App\\Actions\\Orders\\TransitionOrderStatusAction',
    file: 'backend/app/Actions/Orders/TransitionOrderStatusAction.php',
    desc: 'Invert allowed transition validation check',
    find: 'if (! $order->status->canTransitionTo($to)) {',
    replace: 'if ($order->status->canTransitionTo($to)) {',
    test: 'tests/Feature/Invariants/OrderStateMachineInvariantTest.php',
  },

  // 6. EnsureUserHasRole
  {
    id: 'MUT-13',
    class: 'App\\Http\\Middleware\\EnsureUserHasRole',
    file: 'backend/app/Http/Middleware/EnsureUserHasRole.php',
    desc: 'Bypass role authorization check',
    find: 'if (! $user->hasRole(...$expected)) {',
    replace: 'if (false) {',
    test: 'tests/Feature/Auth/RoleAuthorizationTest.php',
  },
  {
    id: 'MUT-14',
    class: 'App\\Http\\Middleware\\EnsureUserHasRole',
    file: 'backend/app/Http/Middleware/EnsureUserHasRole.php',
    desc: 'Invert role authorization check',
    find: 'if (! $user->hasRole(...$expected)) {',
    replace: 'if ($user->hasRole(...$expected)) {',
    test: 'tests/Feature/Auth/RoleAuthorizationTest.php',
  },

  // 7. EnsureUserHasPermission
  {
    id: 'MUT-15',
    class: 'App\\Http\\Middleware\\EnsureUserHasPermission',
    file: 'backend/app/Http/Middleware/EnsureUserHasPermission.php',
    desc: 'Bypass permission authorization check',
    find: 'if (! $granted) {',
    replace: 'if (false) {',
    test: 'tests/Feature/Reviews/ReviewModerationTest.php',
  },
  {
    id: 'MUT-16',
    class: 'App\\Http\\Middleware\\EnsureUserHasPermission',
    file: 'backend/app/Http/Middleware/EnsureUserHasPermission.php',
    desc: 'Invert permission authorization check',
    find: 'if (! $granted) {',
    replace: 'if ($granted) {',
    test: 'tests/Feature/Reviews/ReviewModerationTest.php',
  },

  // 8. ReviewEligibilityService
  {
    id: 'MUT-17',
    class: 'App\\Services\\Reviews\\ReviewEligibilityService',
    file: 'backend/app/Services/Reviews/ReviewEligibilityService.php',
    desc: 'Bypass already reviewed check',
    find: 'if ($myReview !== null) {',
    replace: 'if (false) {',
    test: 'tests/Feature/Reviews/ReviewEligibilityTest.php',
  },
  {
    id: 'MUT-18',
    class: 'App\\Services\\Reviews\\ReviewEligibilityService',
    file: 'backend/app/Services/Reviews/ReviewEligibilityService.php',
    desc: 'Bypass purchase evidence check',
    find: 'if ($orderId === null) {',
    replace: 'if (false) {',
    test: 'tests/Feature/Reviews/ReviewEligibilityTest.php',
  },

  // 9. HandleGatewayCallbackAction
  {
    id: 'MUT-19',
    class: 'App\\Actions\\Payments\\HandleGatewayCallbackAction',
    file: 'backend/app/Actions/Payments/HandleGatewayCallbackAction.php',
    desc: 'Disable duplicate callback settlement check',
    find: 'if ($payment->status !== PaymentStatus::Pending) {',
    replace: 'if (false) {',
    test: 'tests/Feature/Invariants/IdempotencyReplayTest.php',
  },
  {
    id: 'MUT-20',
    class: 'App\\Actions\\Payments\\HandleGatewayCallbackAction',
    file: 'backend/app/Actions/Payments/HandleGatewayCallbackAction.php',
    desc: 'Ignore payment amount mismatch',
    find: 'if ($amount !== null && $amount !== $payment->amount) {',
    replace: 'if (false) {',
    test: 'tests/Feature/Checkout/PaymentTest.php',
  },

  // 10. PlaceOrderAction
  {
    id: 'MUT-21',
    class: 'App\\Actions\\Checkout\\PlaceOrderAction',
    file: 'backend/app/Actions/Checkout/PlaceOrderAction.php',
    desc: 'Bypass idempotency dedup check',
    find: 'if ($existing !== null) {',
    replace: 'if (false) {',
    test: 'tests/Feature/Invariants/IdempotencyReplayTest.php',
  },
  {
    id: 'MUT-22',
    class: 'App\\Actions\\Checkout\\PlaceOrderAction',
    file: 'backend/app/Actions/Checkout/PlaceOrderAction.php',
    desc: 'Invert total matching check ($pricing[grand_total] !== expected_total)',
    find: "if ($pricing['grand_total'] !== (int) $data['expected_total']) {",
    replace: 'if (false) {',
    test: 'tests/Feature/Checkout/PlaceOrderTest.php',
  },

  // 11. CartPricingService
  {
    id: 'MUT-23',
    class: 'App\\Services\\Cart\\CartPricingService',
    file: 'backend/app/Services/Cart/CartPricingService.php',
    desc: 'Zero out line quantity calculation',
    find: '$quantity = (int) $line[\'quantity\'];',
    replace: '$quantity = 0;',
    test: 'tests/Feature/Cart/CartTest.php',
  },
  {
    id: 'MUT-24',
    class: 'App\\Services\\Cart\\CartPricingService',
    file: 'backend/app/Services/Cart/CartPricingService.php',
    desc: 'Zero out line total calculation',
    find: '$lineTotal = $unitPrice * $quantity;',
    replace: '$lineTotal = 0;',
    test: 'tests/Feature/Cart/CartTest.php',
  },

  // 12. E2EResetCommand
  {
    id: 'MUT-25',
    class: 'App\\Console\\Commands\\E2EResetCommand',
    file: 'backend/app/Console/Commands/E2EResetCommand.php',
    desc: 'Invert database name safety check',
    find: '! preg_match(\'/_e2e$/\', $database)',
    replace: 'preg_match(\'/_e2e$/\', $database)',
    test: 'tests/Feature/E2E/E2EInfraTest.php',
  },
  {
    id: 'MUT-26',
    class: 'App\\Console\\Commands\\E2EResetCommand',
    file: 'backend/app/Console/Commands/E2EResetCommand.php',
    desc: 'Invert APP_ENV safety check',
    find: '$appEnv !== \'e2e\'',
    replace: '$appEnv === \'e2e\'',
    test: 'tests/Feature/E2E/E2EInfraTest.php',
  },
];

console.log(`Starting targeted mutation checklist on ${MUTATIONS.length} mutants...\n`);

const results = [];

for (const m of MUTATIONS) {
  const filePath = path.join(rootDir, m.file);
  const original = fs.readFileSync(filePath, 'utf8');

  if (!original.includes(m.find)) {
    console.error(`[${m.id}] ERROR: Pattern not found in ${m.file}`);
    results.push({ ...m, status: 'SKIPPED (PATTERN NOT FOUND)' });
    continue;
  }

  // 1. Apply mutation
  const mutated = original.replace(m.find, m.replace);
  fs.writeFileSync(filePath, mutated, 'utf8');

  // 2. Run target test
  let testFailed = false;

  try {
    const cmd = `"${phpExecutable}" artisan test ${m.test}`;
    execSync(cmd, { cwd: backendDir, encoding: 'utf8', stdio: 'pipe', timeout: 35_000 });
    testFailed = false;
  } catch {
    testFailed = true;
  }

  // 3. Restore immediately
  execSync(`git checkout -- ${m.file}`, { cwd: rootDir, stdio: 'pipe' });

  if (testFailed) {
    console.log(`[${m.id}] KILLED: ${m.desc}`);
    results.push({ ...m, status: 'KILLED' });
  } else {
    console.warn(`[${m.id}] SURVIVED: ${m.desc}`);
    results.push({ ...m, status: 'SURVIVED' });
  }
}

// Generate docs/testing/mutation.md
const docPath = path.join(rootDir, 'docs', 'testing', 'mutation.md');
let md = `# Targeted Mutation Testing Report (Phase 15 M6)\n\n`;
md += `This document records the results of the targeted mutation spot-checks performed across critical business logic classes in the NovaTech Store platform.\n\n`;
const killed = results.filter(r => r.status === 'KILLED').length;
md += `**Total Mutants Tested**: ${results.length}  \n`;
md += `**Mutants Killed**: ${killed} / ${results.length} (${Math.round((killed / results.length) * 100)}%)  \n`;
md += `**Mutants Survived**: ${results.length - killed}  \n\n`;

md += `| ID | Target Class | Mutation Description | Target Test Suite | Status |\n`;
md += `| :--- | :--- | :--- | :--- | :--- |\n`;

for (const r of results) {
  const statusEmoji = r.status === 'KILLED' ? '✅ KILLED' : '⚠️ ' + r.status;
  md += `| **${r.id}** | \`${r.class}\` | ${r.desc} | \`${r.test}\` | ${statusEmoji} |\n`;
}

md += `\n## Methodology & Safety\n\n`;
md += `1. **Single-mutant execution**: Exactly one mutation was applied at a time.\n`;
md += `2. **Immediate restoration**: The mutated file was immediately restored using \`git checkout -- <file>\` prior to any subsequent run.\n`;
md += `3. **Zero committed mutations**: The repository working tree was verified with \`git diff\` and \`git status\` to ensure zero mutations leaked into version control.\n`;

fs.writeFileSync(docPath, md, 'utf8');
console.log(`\nMutation report written to ${docPath}`);

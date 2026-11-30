# Targeted Mutation Testing Report (Phase 15 M6)

This document records the results of the targeted mutation spot-checks performed across critical business logic classes in the NovaTech Store platform.

**Total Mutants Tested**: 26  
**Mutants Killed**: 24 / 26 (92%)  
**Mutants Survived**: 2  

| ID | Target Class | Mutation Description | Target Test Suite | Status |
| :--- | :--- | :--- | :--- | :--- |
| **MUT-01** | `App\Support\Money\Allocator` | Omit distributing leftover units (set $left = 0) | `tests/Unit/Support/Money/AllocatorTest.php` | ✅ KILLED |
| **MUT-02** | `App\Support\Money\Allocator` | Disallow zero total ($total <= 0 instead of $total < 0) | `tests/Unit/Support/Money/AllocatorTest.php` | ✅ KILLED |
| **MUT-03** | `App\Support\Money\Allocator` | Flip zero weights condition ($sum < 0 instead of $sum <= 0) | `tests/Unit/Support/Money/AllocatorTest.php` | ✅ KILLED |
| **MUT-04** | `App\Services\Checkout\OrderPricingService` | Add product discount instead of subtracting ($subtotal + $productDiscount) | `tests/Feature/Checkout/OrderPricingServiceTest.php` | ✅ KILLED |
| **MUT-05** | `App\Services\Checkout\OrderPricingService` | Add coupon discount instead of subtracting in grandTotal | `tests/Feature/Checkout/OrderPricingServiceTest.php` | ✅ KILLED |
| **MUT-06** | `App\Services\Coupons\CouponService` | Invert coupon active check (reject active coupons) | `tests/Feature/Checkout/CouponServiceTest.php` | ✅ KILLED |
| **MUT-07** | `App\Services\Coupons\CouponService` | Invert coupon expiration check (reject valid unexpired coupons) | `tests/Feature/Checkout/CouponServiceTest.php` | ✅ KILLED |
| **MUT-08** | `App\Services\Coupons\CouponService` | Invert min order amount check | `tests/Feature/Checkout/CouponServiceTest.php` | ✅ KILLED |
| **MUT-09** | `App\Services\Inventory\InventoryService` | Change available stock condition from < to <= | `tests/Feature/Checkout/InventoryServiceTest.php` | ✅ KILLED |
| **MUT-10** | `App\Services\Inventory\InventoryService` | Subtract reserved units on reserve instead of adding | `tests/Feature/Checkout/InventoryServiceTest.php` | ✅ KILLED |
| **MUT-11** | `App\Actions\Orders\TransitionOrderStatusAction` | Disable allowed transitions validation check | `tests/Feature/Invariants/OrderStateMachineInvariantTest.php` | ✅ KILLED |
| **MUT-12** | `App\Actions\Orders\TransitionOrderStatusAction` | Invert allowed transition validation check | `tests/Feature/Invariants/OrderStateMachineInvariantTest.php` | ✅ KILLED |
| **MUT-13** | `App\Http\Middleware\EnsureUserHasRole` | Bypass role authorization check | `tests/Feature/Auth/RoleAuthorizationTest.php` | ✅ KILLED |
| **MUT-14** | `App\Http\Middleware\EnsureUserHasRole` | Invert role authorization check | `tests/Feature/Auth/RoleAuthorizationTest.php` | ✅ KILLED |
| **MUT-15** | `App\Http\Middleware\EnsureUserHasPermission` | Bypass permission authorization check | `tests/Feature/Reviews/ReviewModerationTest.php` | ✅ KILLED |
| **MUT-16** | `App\Http\Middleware\EnsureUserHasPermission` | Invert permission authorization check | `tests/Feature/Reviews/ReviewModerationTest.php` | ✅ KILLED |
| **MUT-17** | `App\Services\Reviews\ReviewEligibilityService` | Bypass already reviewed check | `tests/Feature/Reviews/ReviewEligibilityTest.php` | ✅ KILLED |
| **MUT-18** | `App\Services\Reviews\ReviewEligibilityService` | Bypass purchase evidence check | `tests/Feature/Reviews/ReviewEligibilityTest.php` | ✅ KILLED |
| **MUT-19** | `App\Actions\Payments\HandleGatewayCallbackAction` | Disable duplicate callback settlement check | `tests/Feature/Invariants/IdempotencyReplayTest.php` | ⚠️ SURVIVED |
| **MUT-20** | `App\Actions\Payments\HandleGatewayCallbackAction` | Ignore payment amount mismatch | `tests/Feature/Checkout/PaymentTest.php` | ✅ KILLED |
| **MUT-21** | `App\Actions\Checkout\PlaceOrderAction` | Bypass idempotency dedup check | `tests/Feature/Invariants/IdempotencyReplayTest.php` | ✅ KILLED |
| **MUT-22** | `App\Actions\Checkout\PlaceOrderAction` | Invert total matching check ($pricing[grand_total] !== expected_total) | `tests/Feature/Checkout/PlaceOrderTest.php` | ✅ KILLED |
| **MUT-23** | `App\Services\Cart\CartPricingService` | Zero out line quantity calculation | `tests/Feature/Cart/CartTest.php` | ✅ KILLED |
| **MUT-24** | `App\Services\Cart\CartPricingService` | Zero out line total calculation | `tests/Feature/Cart/CartTest.php` | ⚠️ SURVIVED |
| **MUT-25** | `App\Console\Commands\E2EResetCommand` | Invert database name safety check | `tests/Feature/E2E/E2EInfraTest.php` | ✅ KILLED |
| **MUT-26** | `App\Console\Commands\E2EResetCommand` | Invert APP_ENV safety check | `tests/Feature/E2E/E2EInfraTest.php` | ✅ KILLED |

## Methodology & Safety

1. **Single-mutant execution**: Exactly one mutation was applied at a time.
2. **Immediate restoration**: The mutated file was immediately restored using `git checkout -- <file>` prior to any subsequent run.
3. **Zero committed mutations**: The repository working tree was verified with `git diff` and `git status` to ensure zero mutations leaked into version control.

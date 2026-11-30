<?php

namespace Tests\Feature\Invariants;

use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * CF-06 & CF-10: Invariant and Ledger Integrity Tests
 *
 * Invariant: physical stock cannot be negative.
 * Invariant: availableStock() = max(0, stock - reserved).
 * Invariant: every mutation (reserve, release, commit, restock) MUST produce a ledger transaction.
 */
describe('CF-10: Inventory Ledger & Stock Invariants', function () {
    beforeEach(function () {
        $this->service = app(InventoryService::class);
        $this->product = Product::factory()->create();
        $this->variant = ProductVariant::factory()->create([
            'product_id' => $this->product->id,
            'stock' => 10,
            'reserved' => 0,
        ]);
    });

    it('preserves the stock balance invariant across the entire lifecycle', function () {
        $variant = $this->variant;

        // Baseline: stock 10, reserved 0, available 10
        expect($variant->stock)->toBe(10)
            ->and($variant->reserved)->toBe(0)
            ->and($variant->availableStock())->toBe(10);

        // 1. Reserve 4
        $reserved = $this->service->reserve($variant, 4);
        $variant->refresh();
        expect($reserved)->toBeTrue()
            ->and($variant->stock)->toBe(10)
            ->and($variant->reserved)->toBe(4)
            ->and($variant->availableStock())->toBe(6);

        // 2. Commit 2 (out of 4 held)
        $this->service->commit($variant, 2);
        $variant->refresh();
        expect($variant->stock)->toBe(8)
            ->and($variant->reserved)->toBe(2)
            ->and($variant->availableStock())->toBe(6);

        // 3. Release 2 remaining
        $this->service->release($variant, 2);
        $variant->refresh();
        expect($variant->stock)->toBe(8)
            ->and($variant->reserved)->toBe(0)
            ->and($variant->availableStock())->toBe(8);

        // 4. Restock 5
        $this->service->restock($variant, 5);
        $variant->refresh();
        expect($variant->stock)->toBe(13)
            ->and($variant->reserved)->toBe(0)
            ->and($variant->availableStock())->toBe(13);

        // Verify ledger entries
        $transactions = InventoryTransaction::where('variant_id', $variant->id)->orderBy('id')->get();
        expect($transactions)->toHaveCount(4)
            ->and($transactions[0]->type)->toBe(InventoryTransaction::TYPE_RESERVE)
            ->and($transactions[0]->quantity)->toBe(4)
            ->and($transactions[1]->type)->toBe(InventoryTransaction::TYPE_COMMIT)
            ->and($transactions[1]->quantity)->toBe(2)
            ->and($transactions[2]->type)->toBe(InventoryTransaction::TYPE_RELEASE)
            ->and($transactions[2]->quantity)->toBe(2)
            ->and($transactions[3]->type)->toBe(InventoryTransaction::TYPE_RESTOCK)
            ->and($transactions[3]->quantity)->toBe(5);
    });

    it('rejects reservation requests when requested quantity exceeds available stock', function () {
        $variant = $this->variant;

        // Try to reserve 15 when only 10 available
        $result = $this->service->reserve($variant, 15);
        $variant->refresh();

        expect($result)->toBeFalse()
            ->and($variant->stock)->toBe(10)
            ->and($variant->reserved)->toBe(0)
            ->and($variant->availableStock())->toBe(10)
            ->and(InventoryTransaction::where('variant_id', $variant->id)->count())->toBe(0);
    });

    it('never allows reserved stock to become negative when releasing more than held', function () {
        $variant = $this->variant;

        $this->service->reserve($variant, 3);
        $variant->refresh();
        expect($variant->reserved)->toBe(3);

        // Release 5 (more than 3 held)
        $this->service->release($variant, 5);
        $variant->refresh();

        expect($variant->reserved)->toBe(0)
            ->and($variant->stock)->toBe(10)
            ->and($variant->availableStock())->toBe(10);
    });

    it('never allows physical stock to become negative on excessive commit', function () {
        $variant = $this->variant;
        $variant->update(['stock' => 2, 'reserved' => 2]);

        $this->service->commit($variant, 5);
        $variant->refresh();

        expect($variant->stock)->toBe(0)
            ->and($variant->reserved)->toBe(0)
            ->and($variant->availableStock())->toBe(0);
    });

    it('guarantees commit leaves available stock invariant identical before and after', function () {
        $variant = $this->variant; // stock 10, reserved 0

        $this->service->reserve($variant, 5);
        $variant->refresh();
        $availableBeforeCommit = $variant->availableStock(); // 5

        $this->service->commit($variant, 3);
        $variant->refresh();
        $availableAfterCommit = $variant->availableStock(); // stock 7, reserved 2 -> 5

        expect($availableAfterCommit)->toBe($availableBeforeCommit);
    });
});

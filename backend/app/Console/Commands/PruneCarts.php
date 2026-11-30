<?php

namespace App\Console\Commands;

use App\Models\Cart;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Reclaim carts nobody has touched.
 *
 * A cart whose `last_activity_at` is older than `cart.prune_after_days` is
 * deleted — a guest who never logged in does not cost a row forever. The
 * job runs daily so the table stays small; the delete is a hard delete
 * because the cart is the user's own convenience, not an audit trail.
 */
final class PruneCarts extends Command
{
    /** @var string */
    protected $signature = 'carts:prune';

    /** @var string */
    protected $description = 'Delete carts with no activity for the configured retention period';

    public function handle(): int
    {
        $days = (int) config('shop.cart.prune_after_days', 90);
        $cutoff = Carbon::now()->subDays($days);

        $deleted = Cart::query()
            ->where(function ($q) use ($cutoff): void {
                $q->whereNull('last_activity_at')
                    ->orWhere('last_activity_at', '<', $cutoff);
            })
            ->delete();

        $this->info("Pruned {$deleted} carts.");

        return self::SUCCESS;
    }
}

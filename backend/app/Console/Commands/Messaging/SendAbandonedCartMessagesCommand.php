<?php

namespace App\Console\Commands\Messaging;

use App\Models\Cart;
use App\Models\Messaging\AutomatedMessageLog;
use App\Models\Orders\Order;
use App\Services\Messaging\MarketingSendGuard;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\SmsSender;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

final class SendAbandonedCartMessagesCommand extends Command
{
    protected $signature = 'messages:abandoned-cart
                            {--dry-run : Simulate execution without dispatching SMS}
                            {--limit=100 : Maximum number of carts to process}';

    protected $description = 'Scan abandoned carts and dispatch recovery messages subject to consent, quiet hours, and frequency limits.';

    public function handle(SmsSender $smsSender): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        $limit = (int) $this->option('limit');

        $now = Carbon::now();
        $startWindow = $now->copy()->subHours(72);
        $endWindow = $now->copy()->subHours(24);

        $this->info("Scanning abandoned carts between {$startWindow->toDateTimeString()} and {$endWindow->toDateTimeString()}...");

        // Find active carts updated between 24 and 72 hours ago
        $carts = Cart::query()
            ->where(function ($q) use ($startWindow, $endWindow) {
                $q->whereBetween('last_activity_at', [$startWindow, $endWindow])
                    ->orWhere(function ($sub) use ($startWindow, $endWindow) {
                        $sub->whereNull('last_activity_at')
                            ->whereBetween('updated_at', [$startWindow, $endWindow]);
                    });
            })
            ->whereHas('items.variant', function ($q) {
                // Must have at least one in-stock item
                $q->where('stock', '>', 0);
            })
            ->whereHas('user', function ($q) {
                $q->whereNotNull('verified_phone');
            })
            ->with(['user', 'items.variant'])
            ->limit($limit)
            ->get();

        $processed = 0;
        $dispatched = 0;
        $skipped = 0;

        $secret = (string) config('messaging.hash_key', config('app.key'));
        $frontendUrl = rtrim((string) config('app.frontend_url', config('app.url', 'http://localhost:5173')), '/');
        $cartUrl = "{$frontendUrl}/cart";

        foreach ($carts as $cart) {
            $processed++;
            $user = $cart->user;

            if (! $user || empty($user->verified_phone)) {
                $skipped++;
                continue;
            }

            // Check if user has placed any order since the cart was last updated
            $lastActivity = $cart->last_activity_at ?? $cart->updated_at;
            $hasOrderSince = Order::query()
                ->where('user_id', $user->id)
                ->where('created_at', '>=', $lastActivity)
                ->exists();

            if ($hasOrderSince) {
                $skipped++;
                continue;
            }

            $phone = PhoneNumber::parse($user->verified_phone);
            if (! $phone) {
                $skipped++;
                continue;
            }

            // Inspect all 6 gates via MarketingSendGuard
            $guard = MarketingSendGuard::inspect(
                channel: 'sms',
                purpose: 'marketing',
                recipient: $phone,
                user: $user,
                frequencyDays: 7
            );

            if (! $guard['can_send']) {
                $skipped++;
                $this->line("Skipping user {$user->id} ({$phone->masked()}): {$guard['reason']}");
                continue;
            }

            if ($isDryRun) {
                $this->line("[DRY RUN] Would send abandoned cart reminder to {$phone->masked()} (Cart #{$cart->id})");
                $dispatched++;
                continue;
            }

            $dedupeKey = "abandoned_cart:{$cart->id}:" . $now->toDateString();
            $customerName = ! empty($user->name) ? $user->name : 'Customer';

            try {
                $smsSender->dispatch(
                    purpose: 'marketing',
                    recipient: $phone,
                    template: 'abandoned_cart',
                    params: [
                        'name' => $customerName,
                        'url' => $cartUrl,
                    ],
                    options: [
                        'user_id' => $user->id,
                        'dedupe_key' => $dedupeKey,
                    ]
                );

                AutomatedMessageLog::create([
                    'user_id' => $user->id,
                    'recipient_hash' => $phone->hash($secret),
                    'message_type' => 'abandoned_cart',
                    'reference_id' => $cart->id,
                    'sent_at' => now(),
                ]);

                $dispatched++;
                $this->info("Dispatched abandoned cart reminder to {$phone->masked()} (Cart #{$cart->id})");
            } catch (\Throwable $e) {
                $skipped++;
                Log::warning('Failed to dispatch abandoned cart SMS', [
                    'cart_id' => $cart->id,
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Completed abandoned cart scan. Processed: {$processed}, Dispatched: {$dispatched}, Skipped: {$skipped}");

        return Command::SUCCESS;
    }
}

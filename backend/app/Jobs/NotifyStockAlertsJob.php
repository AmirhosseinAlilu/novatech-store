<?php

namespace App\Jobs;

use App\Models\Messaging\AutomatedMessageLog;
use App\Models\Messaging\StockAlert;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Messaging\MarketingSendGuard;
use App\Services\Messaging\PhoneNumber;
use App\Services\Messaging\SmsSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

final class NotifyStockAlertsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly int $productId,
        public readonly ?int $variantId = null,
    ) {}

    public function handle(SmsSender $smsSender): void
    {
        $product = Product::query()->find($this->productId);
        if (! $product) {
            return;
        }

        $query = StockAlert::query()
            ->where('product_id', $this->productId)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->orderBy('created_at', 'asc')
            ->limit(50);

        if ($this->variantId !== null) {
            $query->where(function ($q) {
                $q->whereNull('variant_id')
                    ->orWhere('variant_id', $this->variantId);
            });
        }

        $alerts = $query->with('user')->get();

        if ($alerts->isEmpty()) {
            return;
        }

        $frontendUrl = rtrim((string) config('app.frontend_url', config('app.url', 'http://localhost:5173')), '/');
        $productUrl = "{$frontendUrl}/products/{$product->slug}";
        $hashSecret = (string) config('messaging.hash_key', config('app.key'));

        foreach ($alerts as $alert) {
            $phoneString = $alert->phone;
            $user = $alert->user;

            if (! $phoneString && $user && isset($user->verified_phone)) {
                $phoneString = $user->verified_phone;
            }

            if (! $phoneString) {
                $alert->update(['status' => 'cancelled']);
                continue;
            }

            $phone = PhoneNumber::parse($phoneString);
            if (! $phone) {
                $alert->update(['status' => 'cancelled']);
                continue;
            }

            $guard = MarketingSendGuard::inspect(
                channel: 'sms',
                purpose: 'stock_alert',
                recipient: $phone,
                user: $user,
                frequencyDays: 0
            );

            if (! $guard['can_send']) {
                if ($guard['reason'] === 'recipient_suppressed') {
                    $alert->update(['status' => 'cancelled']);
                }
                continue;
            }

            $dedupeKey = "stock_alert:{$alert->id}:{$this->productId}:" . now()->toDateString();

            try {
                $smsSender->dispatch(
                    purpose: 'stock_alert',
                    recipient: $phone,
                    template: 'stock_available',
                    params: [
                        'product' => $product->name,
                        'url' => $productUrl,
                    ],
                    options: [
                        'user_id' => $alert->user_id,
                        'dedupe_key' => $dedupeKey,
                    ]
                );

                $alert->update([
                    'status' => 'notified',
                    'notified_at' => now(),
                ]);

                AutomatedMessageLog::create([
                    'user_id' => $alert->user_id,
                    'recipient_hash' => $phone->hash($hashSecret),
                    'message_type' => 'stock_alert',
                    'reference_id' => $this->productId,
                    'sent_at' => now(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('Failed to dispatch stock alert SMS', [
                    'alert_id' => $alert->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}

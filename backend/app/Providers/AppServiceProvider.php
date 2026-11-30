<?php

namespace App\Providers;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Observers\ProductObserver;
use App\Observers\ProductVariantObserver;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configurePasswordDefaults();
        $this->configureRateLimiting();
        $this->configureSlowQueryLogging();
        $this->configurePasswordResetUrl();
        $this->registerObservers();
        $this->registerWebhookListeners();
    }

    /**
     * Enforce a baseline password complexity across registration, password
     * change, and reset forms: minimum 8 characters with letters and numbers.
     * Optionally verify against compromised password databases (HaveIBeenPwned).
     */
    private function configurePasswordDefaults(): void
    {
        Password::defaults(function () {
            $rule = Password::min(8)->letters()->numbers();

            return config('auth.password_rules.check_pwned', false)
                ? $rule->uncompromised()
                : $rule;
        });
    }

    /**
     * The hooks that keep denormalised data honest.
     *
     * Variant writes recompute the product's listing aggregates; product
     * writes maintain published_at and bump the catalog cache version so no
     * stale listing or facet outlives a change.
     */
    private function registerObservers(): void
    {
        Product::observe(ProductObserver::class);
        ProductVariant::observe(ProductVariantObserver::class);
        \App\Models\Category::observe(\App\Observers\CategoryObserver::class);
        \App\Models\BlogPost::observe(\App\Observers\BlogPostObserver::class);
        \App\Models\BlogCategory::observe(\App\Observers\BlogCategoryObserver::class);
    }

    private function registerWebhookListeners(): void
    {
        \Illuminate\Support\Facades\Event::listen(\App\Events\OrderPlaced::class, [\App\Listeners\Integrations\DispatchWebhookListener::class, 'onOrderPlaced']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\OrderPaid::class, [\App\Listeners\Integrations\DispatchWebhookListener::class, 'onOrderPaid']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\OrderCancelled::class, [\App\Listeners\Integrations\DispatchWebhookListener::class, 'onOrderCancelled']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\OrderShipped::class, [\App\Listeners\Integrations\DispatchWebhookListener::class, 'onOrderShipped']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\OrderDelivered::class, [\App\Listeners\Integrations\DispatchWebhookListener::class, 'onOrderDelivered']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\PaymentFailed::class, [\App\Listeners\Integrations\DispatchWebhookListener::class, 'onPaymentFailed']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\ReviewApproved::class, [\App\Listeners\Integrations\DispatchWebhookListener::class, 'onReviewApproved']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\QuestionAnswered::class, [\App\Listeners\Integrations\DispatchWebhookListener::class, 'onQuestionAnswered']);
    }

    /**
     * Point password reset mails at the SPA instead of at an API route.
     *
     * Laravel's ResetPassword notification builds its URL from the
     * `password.reset` route, and this API has no such route — its reset
     * endpoint is a POST that the SPA calls with the token, not a page a
     * browser can open. Without this override the notification blows up with
     * RouteNotFoundException, but only for addresses that exist, which would
     * both break the feature and turn it into an account-existence oracle.
     *
     * The link carries the token and the email; the SPA posts both back to
     * POST /api/v1/auth/reset-password. See docs/api/overview.md.
     */
    private function configurePasswordResetUrl(): void
    {
        ResetPassword::createUrlUsing(function (User $notifiable, string $token): string {
            return sprintf(
                '%s/reset-password?%s',
                rtrim((string) config('app.frontend_url'), '/'),
                http_build_query([
                    'token' => $token,
                    'email' => $notifiable->getEmailForPasswordReset(),
                ]),
            );
        });
    }

    /**
     * Rate limiting for the API.
     *
     * `api` is the blanket ceiling that bootstrap/app.php puts on every route
     * in the api group. The three named limiters are per-IP ceilings on the
     * public auth endpoints; a route opts into one with `throttle:login` and
     * the like.
     *
     * These are coarse, IP-wide caps. They are NOT the brute-force control for
     * login — that one counts failures per email + IP and lives in LoginUser.
     * A limiter that also counts successful logins would penalise normal use
     * without slowing a guesser down.
     *
     * See docs/architecture/security.md.
     */
    private function configureRateLimiting(): void
    {
        $multiplier = max(1, (int) config('shop.rate_limit_multiplier', 1));

        RateLimiter::for('api', function (Request $request) use ($multiplier) {
            return Limit::perMinute(60 * $multiplier)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(10 * $multiplier)->by($request->ip()));

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5 * $multiplier)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5 * $multiplier)->by($request->ip()));

        // The catalogue's public reads get their own budget — a customer
        // paging through listings must not eat the blanket api limiter's
        // allowance the SPA itself needs for auth.
        RateLimiter::for('catalog', fn (Request $request) => Limit::perMinute(120 * $multiplier)->by($request->ip()));

        RateLimiter::for('suggestions', fn (Request $request) => Limit::perMinute(90 * $multiplier)->by($request->ip()));

        RateLimiter::for('search-history', fn (Request $request) => Limit::perMinute(60 * $multiplier)->by($request->user()?->id ?: $request->ip()));

        // Cart and wishlist — user-scoped mutations at the same ceiling the
        // auth endpoints get, because a cart is not a thing to hammer.
        RateLimiter::for('cart', fn (Request $request) => Limit::perMinute(60 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('wishlist', fn (Request $request) => Limit::perMinute(60 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('compare', fn (Request $request) => Limit::perMinute(60 * $multiplier)->by($request->ip()));

        // Checkout. Order placement gets the tightest cap — it is the one
        // endpoint that writes an order, reserves stock and consumes a
        // coupon usage, so it is also the one a bot wants. Payment
        // initiation is looser because a retry loop after a failed card
        // try is legitimate traffic. The callback is the loosest: a bank
        // retrying its post-back must not be told to slow down, or a real
        // payment could land while the API tells the bank to go away.
        RateLimiter::for('addresses', fn (Request $request) => Limit::perMinute(60 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('checkout-summary', fn (Request $request) => Limit::perMinute(60 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('checkout-order', fn (Request $request) => Limit::perMinute(10 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('payment-initiate', fn (Request $request) => Limit::perMinute(20 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('payment-callback', fn (Request $request) => Limit::perMinute(120 * $multiplier)->by($request->ip()));

        // Orders and notifications — reads are cheap and the bell polls the
        // unread count, so they get a generous budget; mutations get the
        // usual write ceiling.
        RateLimiter::for('orders', fn (Request $request) => Limit::perMinute(60 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('order-invoice', fn (Request $request) => Limit::perMinute(30 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('notifications', fn (Request $request) => Limit::perMinute(120 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('notification-mutations', fn (Request $request) => Limit::perMinute(60 * $multiplier)->by($request->user()?->id ?: $request->ip()));

        // Reviews and questions — writes get their own budget so a bot
        // cannot stuff the moderation queue, and the moderation surface
        // itself gets the admin ceiling.
        RateLimiter::for('review-write', function (Request $request) use ($multiplier) {
            return [
                Limit::perHour(5 * $multiplier)->by($request->user()?->id ?: $request->ip()),
                Limit::perDay(10 * $multiplier)->by($request->user()?->id ?: $request->ip()),
            ];
        });
        RateLimiter::for('question-write', function (Request $request) use ($multiplier) {
            return [
                Limit::perHour(5 * $multiplier)->by($request->user()?->id ?: $request->ip()),
                Limit::perDay(10 * $multiplier)->by($request->user()?->id ?: $request->ip()),
            ];
        });
        RateLimiter::for('admin-moderation', fn (Request $request) => Limit::perMinute(120 * $multiplier)->by($request->user()?->id ?: $request->ip()));

        // The admin panel — a generous budget for shell traffic, and a
        // tighter one for dangerous mutations (refunds, role changes).
        // Both are per-user, never per-IP.
        RateLimiter::for('admin', fn (Request $request) => Limit::perMinute(120 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('admin-sensitive', fn (Request $request) => Limit::perMinute(20 * $multiplier)->by($request->user()?->id ?: $request->ip()));

        // Uploads and system health probes
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(30 * $multiplier)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('health', fn (Request $request) => Limit::perMinute(60 * $multiplier)->by($request->ip()));
    }

    /**
     * Alert on queries exceeding 500ms threshold.
     */
    private function configureSlowQueryLogging(): void
    {
        DB::whenQueryingForLongerThan(500, function ($connection, $event = null): void {
            Log::channel('shop')->warning('Slow database query exceeded 500ms threshold', [
                'connection' => $connection->getName(),
                'sql' => $event?->sql,
                'time_ms' => $event?->time,
            ]);
        });
    }
}

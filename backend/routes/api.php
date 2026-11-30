<?php

use App\Http\Controllers\Api\V1\Admin\Catalog\DestroyAttributeController;
use App\Http\Controllers\Api\V1\Admin\Catalog\DestroyAttributeValueController;
use App\Http\Controllers\Api\V1\Admin\Catalog\DestroyBrandController;
use App\Http\Controllers\Api\V1\Admin\Catalog\DestroyCategoryController;
use App\Http\Controllers\Api\V1\Admin\Catalog\DestroyProductController;
use App\Http\Controllers\Api\V1\Admin\Catalog\DestroyProductImageController;
use App\Http\Controllers\Api\V1\Admin\Catalog\DestroyProductVariantController;
use App\Http\Controllers\Api\V1\Admin\Catalog\StoreAttributeController;
use App\Http\Controllers\Api\V1\Admin\Catalog\StoreAttributeValueController;
use App\Http\Controllers\Api\V1\Admin\Catalog\StoreBrandController;
use App\Http\Controllers\Api\V1\Admin\Catalog\StoreCategoryController;
use App\Http\Controllers\Api\V1\Admin\Catalog\StoreProductController;
use App\Http\Controllers\Api\V1\Admin\Catalog\StoreProductImageController;
use App\Http\Controllers\Api\V1\Admin\Catalog\StoreProductVariantController;
use App\Http\Controllers\Api\V1\Admin\Catalog\UpdateAttributeController;
use App\Http\Controllers\Api\V1\Admin\Catalog\UpdateAttributeValueController;
use App\Http\Controllers\Api\V1\Admin\Catalog\UpdateBrandController;
use App\Http\Controllers\Api\V1\Admin\Catalog\UpdateCategoryController;
use App\Http\Controllers\Api\V1\Admin\Catalog\UpdateProductController;
use App\Http\Controllers\Api\V1\Admin\Catalog\UpdateProductImageController;
use App\Http\Controllers\Api\V1\Admin\Catalog\UpdateProductVariantController;
use App\Http\Controllers\Api\V1\Auth\ChangePasswordController;
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\OtpRequestController;
use App\Http\Controllers\Api\V1\Auth\OtpVerifyController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\ResetPasswordController;
use App\Http\Controllers\Api\V1\Catalog\ListBrandsController;
use App\Http\Controllers\Api\V1\Catalog\ListCategoriesController;
use App\Http\Controllers\Api\V1\Catalog\ListCategoryProductsController;
use App\Http\Controllers\Api\V1\Catalog\ListProductFiltersController;
use App\Http\Controllers\Api\V1\Catalog\ListProductsController;
use App\Http\Controllers\Api\V1\Catalog\ListRelatedProductsController;
use App\Http\Controllers\Api\V1\Catalog\ShowBrandController;
use App\Http\Controllers\Api\V1\Catalog\ShowCategoryController;
use App\Http\Controllers\Api\V1\Catalog\ShowProductController;
use App\Http\Controllers\Api\V1\Cart\AddCartItemController;
use App\Http\Controllers\Api\V1\Cart\ClearCartController;
use App\Http\Controllers\Api\V1\Cart\DestroyCartItemController;
use App\Http\Controllers\Api\V1\Cart\MergeCartController;
use App\Http\Controllers\Api\V1\Cart\QuoteCartController;
use App\Http\Controllers\Api\V1\Cart\SanitizeCartController;
use App\Http\Controllers\Api\V1\Cart\ShowCartController;
use App\Http\Controllers\Api\V1\Cart\UpdateCartItemController;
use App\Http\Controllers\Api\V1\Compare\ListCompareController;
use App\Http\Controllers\Api\V1\CspReportController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Wishlist\AddWishlistItemController;
use App\Http\Controllers\Api\V1\Wishlist\DestroyWishlistItemController;
use App\Http\Controllers\Api\V1\Wishlist\ListWishlistController;
use App\Http\Controllers\Api\V1\Wishlist\ListWishlistIdsController;
use App\Http\Controllers\Api\V1\Wishlist\MoveToCartController;
use App\Http\Controllers\Api\V1\Addresses\DestroyAddressController;
use App\Http\Controllers\Api\V1\Addresses\ListAddressesController;
use App\Http\Controllers\Api\V1\Addresses\StoreAddressController;
use App\Http\Controllers\Api\V1\Addresses\UpdateAddressController;
use App\Http\Controllers\Api\V1\Checkout\PlaceOrderController;
use App\Http\Controllers\Api\V1\Checkout\SummaryController;
use App\Http\Controllers\Api\V1\Notifications\DestroyNotificationController;
use App\Http\Controllers\Api\V1\Notifications\ListNotificationsController;
use App\Http\Controllers\Api\V1\Notifications\ReadAllNotificationsController;
use App\Http\Controllers\Api\V1\Notifications\ReadNotificationController;
use App\Http\Controllers\Api\V1\Notifications\UnreadCountController;
use App\Http\Controllers\Api\V1\Admin\Moderation\AnswerQuestionController;
use App\Http\Controllers\Api\V1\Admin\Moderation\ApproveQuestionController;
use App\Http\Controllers\Api\V1\Admin\Moderation\ApproveReviewController;
use App\Http\Controllers\Api\V1\Admin\Moderation\DestroyAnswerController;
use App\Http\Controllers\Api\V1\Admin\Moderation\ListQuestionsController;
use App\Http\Controllers\Api\V1\Admin\Moderation\ListReviewsController;
use App\Http\Controllers\Api\V1\Admin\Moderation\RejectQuestionController;
use App\Http\Controllers\Api\V1\Admin\Moderation\RejectReviewController;
use App\Http\Controllers\Api\V1\Admin\Moderation\ShowReviewController;
use App\Http\Controllers\Api\V1\Admin\Moderation\UpdateAnswerController;
use App\Http\Controllers\Api\V1\Orders\CancelOrderController;
use App\Http\Controllers\Api\V1\Orders\ListOrdersController;
use App\Http\Controllers\Api\V1\Orders\ShowOrderController;
use App\Http\Controllers\Api\V1\Orders\ShowInvoiceController;
use App\Http\Controllers\Api\V1\Payments\GatewayCallbackController;
use App\Http\Controllers\Api\V1\Payments\InitiatePaymentController;
use App\Http\Controllers\Api\V1\Payments\MockPaymentController;
use App\Http\Controllers\Api\V1\Provinces\ListProvinceCitiesController;
use App\Http\Controllers\Api\V1\Provinces\ListProvincesController;
use App\Http\Controllers\Api\V1\Questions\DestroyQuestionController;
use App\Http\Controllers\Api\V1\Questions\ListOwnQuestionsController;
use App\Http\Controllers\Api\V1\Questions\ListProductQuestionsController;
use App\Http\Controllers\Api\V1\Questions\StoreQuestionController;
use App\Http\Controllers\Api\V1\Reviews\DestroyReviewController;
use App\Http\Controllers\Api\V1\Reviews\ListOwnReviewsController;
use App\Http\Controllers\Api\V1\Reviews\ListProductReviewsController;
use App\Http\Controllers\Api\V1\Reviews\ShowReviewEligibilityController;
use App\Http\Controllers\Api\V1\Reviews\StoreReviewController;
use App\Http\Controllers\Api\V1\Reviews\UpdateReviewController;
use App\Http\Controllers\Api\V1\Search\ClearSearchHistoryController;
use App\Http\Controllers\Api\V1\Search\DestroySearchHistoryController;
use App\Http\Controllers\Api\V1\Search\ListPopularSearchesController;
use App\Http\Controllers\Api\V1\Search\ListSearchHistoryController;
use App\Http\Controllers\Api\V1\Search\ListSuggestionsController;
use App\Http\Middleware\RequireStatefulSession;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API routes
|--------------------------------------------------------------------------
|
| Everything in this file is served under /api by bootstrap/app.php, so the
| version prefix below makes the public path /api/v1/... .
|
| Rules (docs/architecture/backend.md):
|   - Every JSON endpoint lives under a version segment. Never add an
|     unversioned business route such as /api/products.
|   - No business logic here — routes resolve to controllers only.
|   - Reads may be public. Every write is admin-only and lives under the
|     admin group below (ADR-009). A catalogue write reachable without
|     `auth:sanctum` + `role:admin` is a bug, not a convenience.
|
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('health', HealthController::class)->name('health');
    Route::post('csp-report', CspReportController::class)->middleware('throttle:30,1')->name('csp-report');

    /*
    |--------------------------------------------------------------------------
    | Public Unsubscribe & Inbound SMS Webhooks (Phase 18)
    |--------------------------------------------------------------------------
    */
    Route::prefix('unsubscribe')->name('unsubscribe.')->group(function (): void {
        Route::get('{token}', \App\Http\Controllers\Api\V1\Unsubscribe\ShowUnsubscribeController::class)->name('show');
        Route::post('{token}', \App\Http\Controllers\Api\V1\Unsubscribe\ConfirmUnsubscribeController::class)->name('confirm');
        Route::post('{token}/one-click', \App\Http\Controllers\Api\V1\Unsubscribe\OneClickUnsubscribeController::class)->name('one-click');
    });

    Route::post('webhooks/sms/inbound/{provider}/{secret}', \App\Http\Controllers\Api\V1\Webhooks\InboundSmsWebhookController::class)
        ->middleware('throttle:60,1')
        ->name('webhooks.sms.inbound');

    Route::prefix('auth')->name('auth.')->group(function (): void {
        /*
         * Public. RequireStatefulSession comes first because it rejects a
         * request on its own merits (Sanctum only gives it a session when the
         * Origin matches SANCTUM_STATEFUL_DOMAINS) rather than letting a
         * non-SPA client spend the quota the SPA itself needs.
         *
         * The named limiters live in AppServiceProvider; each sits on top of
         * the blanket throttle:api the whole group already carries.
         */
        Route::post('register', RegisterController::class)
            ->middleware([RequireStatefulSession::class, 'throttle:register'])
            ->name('register');

        Route::post('login', LoginController::class)
            ->middleware([RequireStatefulSession::class, 'throttle:login'])
            ->name('login');

        Route::post('forgot-password', ForgotPasswordController::class)
            ->middleware('throttle:password-reset')
            ->name('password.email');

        Route::post('reset-password', ResetPasswordController::class)
            ->middleware('throttle:password-reset')
            ->name('password.reset');

        Route::post('otp/request', OtpRequestController::class)
            ->middleware([RequireStatefulSession::class])
            ->name('otp.request');

        Route::post('otp/verify', OtpVerifyController::class)
            ->middleware([RequireStatefulSession::class, 'throttle:login'])
            ->name('otp.verify');

        // Requires the session cookie.
        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('logout', LogoutController::class)->name('logout');
            Route::get('me', MeController::class)->name('me');
            Route::put('password', ChangePasswordController::class)->name('password.change');
        });
    });

    /*
    |----------------------------------------------------------------------
    | Account Management (Phase 18)
    |----------------------------------------------------------------------
    */
    Route::middleware('auth:sanctum')->prefix('account')->name('account.')->group(function (): void {
        Route::post('phone/otp', \App\Http\Controllers\Api\V1\Account\RequestPhoneOtpController::class)
            ->middleware('throttle:password-reset')
            ->name('phone.otp');
        Route::post('phone/confirm', \App\Http\Controllers\Api\V1\Account\ConfirmPhoneChangeController::class)
            ->middleware('throttle:login')
            ->name('phone.confirm');
        Route::delete('phone', \App\Http\Controllers\Api\V1\Account\UnlinkPhoneController::class)->name('phone.unlink');
        Route::put('credentials', \App\Http\Controllers\Api\V1\Account\UpdateCredentialsController::class)->name('credentials.update');
        Route::get('preferences', \App\Http\Controllers\Api\V1\Account\ShowPreferencesController::class)->name('preferences.show');
        Route::put('preferences', \App\Http\Controllers\Api\V1\Account\UpdatePreferencesController::class)->name('preferences.update');
    });

    /*
    |----------------------------------------------------------------------
    | Stock Alerts (Phase 18)
    |----------------------------------------------------------------------
    */
    Route::post('stock-alerts', \App\Http\Controllers\Api\V1\StockAlerts\StoreStockAlertController::class)
        ->middleware('throttle:10,1')
        ->name('stock-alerts.store');

    Route::middleware('auth:sanctum')->prefix('stock-alerts')->name('stock-alerts.')->group(function (): void {
        Route::get('', \App\Http\Controllers\Api\V1\StockAlerts\ListStockAlertsController::class)->name('index');
        Route::delete('{id}', \App\Http\Controllers\Api\V1\StockAlerts\DestroyStockAlertController::class)->name('destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Public catalogue (Phase 4)
    |----------------------------------------------------------------------
    |
    | Read-only, and read-only because there is nothing to write: no controller
    | in this group exists for a POST, PUT or DELETE, so a customer cannot
    | reach a mutation by guessing a verb.
    |
    | Detail routes take the slug, not the id. A catalogue is addressed the way
    | people share it, and a slug also means an unpublished product's numeric
    | id tells a stranger nothing. The lookup is done in the controller with
    | `firstOrFail()` after constraining the query, which is why these
    | parameters are plain strings rather than implicit bindings.
    */
    Route::get('categories', ListCategoriesController::class)->name('categories.index');
    Route::get('categories/{slug}', ShowCategoryController::class)->name('categories.show');
    Route::get('categories/{slug}/products', ListCategoryProductsController::class)
        ->middleware('throttle:catalog')
        ->name('categories.products');

    Route::get('brands', ListBrandsController::class)->name('brands.index');
    Route::get('brands/{slug}', ShowBrandController::class)->name('brands.show');

    Route::get('products', ListProductsController::class)
        ->middleware('throttle:catalog')
        ->name('products.index');
    Route::get('products/filters', ListProductFiltersController::class)
        ->middleware('throttle:catalog')
        ->name('products.filters');
    Route::get('products/{slug}', ShowProductController::class)->name('products.show');
    Route::get('products/{slug}/related', ListRelatedProductsController::class)->name('products.related');

    /*
    |----------------------------------------------------------------------
    | Reviews & questions — public reads (Phase 11)
    |----------------------------------------------------------------------
    |
    | Only `approved` content is served: pending and rejected reviews and
    | questions are never public, and the public list's `display_name` is
    | the only identity it gives up.
    */
    Route::get('products/{slug}/reviews', ListProductReviewsController::class)
        ->middleware('throttle:catalog')
        ->name('products.reviews');

    Route::get('products/{slug}/review-eligibility', ShowReviewEligibilityController::class)
        ->middleware('throttle:catalog')
        ->name('products.review-eligibility');

    Route::get('products/{slug}/questions', ListProductQuestionsController::class)
        ->middleware('throttle:catalog')
        ->name('products.questions');

    Route::get('search/suggestions', ListSuggestionsController::class)
        ->middleware('throttle:suggestions')
        ->name('search.suggestions');
    Route::get('search/popular', ListPopularSearchesController::class)->name('search.popular');
    Route::get('compare', ListCompareController::class)->name('compare');

    Route::middleware(['auth:sanctum', 'throttle:cart'])->group(function (): void {
        Route::get('cart', ShowCartController::class)->name('cart.show');
        Route::post('cart/items', AddCartItemController::class)->name('cart.items.store');
        Route::match(['PUT', 'PATCH'], 'cart/items/{variant}', UpdateCartItemController::class)->name('cart.items.update');
        Route::delete('cart/items/{variant}', DestroyCartItemController::class)->name('cart.items.destroy');
        Route::delete('cart', ClearCartController::class)->name('cart.clear');
        Route::post('cart/merge', MergeCartController::class)->name('cart.merge');
        Route::post('cart/sanitize', SanitizeCartController::class)->name('cart.sanitize');
    });

    Route::post('cart/quote', QuoteCartController::class)->name('cart.quote');

    Route::middleware(['auth:sanctum', 'throttle:wishlist'])->group(function (): void {
        Route::get('wishlist', ListWishlistController::class)->name('wishlist.index');
        Route::get('wishlist/ids', ListWishlistIdsController::class)->name('wishlist.ids');
        Route::post('wishlist/items', AddWishlistItemController::class)->name('wishlist.items.store');
        Route::delete('wishlist/items/{product}', DestroyWishlistItemController::class)->name('wishlist.items.destroy');
        Route::post('wishlist/items/{product}/move-to-cart', MoveToCartController::class)->name('wishlist.items.move-to-cart');
    });

    Route::middleware(['auth:sanctum', 'throttle:search-history'])->group(function (): void {
        Route::get('search/history', ListSearchHistoryController::class)->name('search.history.index');
        Route::delete('search/history/{history}', DestroySearchHistoryController::class)->name('search.history.destroy');
        Route::delete('search/history', ClearSearchHistoryController::class)->name('search.history.clear');
    });

    /*
    |----------------------------------------------------------------------
    | Provinces & cities (Phase 9)
    |----------------------------------------------------------------------
    |
    | Read-only reference data for the checkout's address form. Public —
    | provinces change so rarely they could ship inside the bundle, but
    | keeping them server-side means one source of truth for both the SPA
    | and any future mobile client.
    */
    Route::get('provinces', ListProvincesController::class)->name('provinces.index');
    Route::get('provinces/{province}/cities', ListProvinceCitiesController::class)
        ->name('provinces.cities');

    /*
    |----------------------------------------------------------------------
    | Addresses (Phase 9)
    |----------------------------------------------------------------------
    |
    | A customer's saved addresses. Every write is scoped to the
    | authenticated user inside the controllers — the URL carries no
    | user id for a stranger to guess.
    */
    Route::middleware(['auth:sanctum', 'throttle:addresses'])->group(function (): void {
        Route::get('addresses', ListAddressesController::class)->name('addresses.index');
        Route::post('addresses', StoreAddressController::class)->name('addresses.store');
        Route::match(['PUT', 'PATCH'], 'addresses/{address}', UpdateAddressController::class)->name('addresses.update');
        Route::delete('addresses/{address}', DestroyAddressController::class)->name('addresses.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Reviews & questions — writes and moderation (Phase 11)
    |----------------------------------------------------------------------
    |
    | Submit/edit/delete are customer-scoped; the admin group is permission-
    | gated, not role-gated, because "may moderate" and "may answer" are
    | different things and a role cannot tell them apart.
    */
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('products/{slug}/reviews', StoreReviewController::class)
            ->middleware('throttle:review-write')
            ->name('products.reviews.store');

        Route::get('account/reviews', ListOwnReviewsController::class)->name('account.reviews');
        Route::get('account/questions', ListOwnQuestionsController::class)->name('account.questions');

        Route::match(['PUT', 'PATCH'], 'reviews/{review}', UpdateReviewController::class)
            ->middleware('throttle:review-write')
            ->name('reviews.update');
        Route::delete('reviews/{review}', DestroyReviewController::class)->name('reviews.destroy');

        Route::post('products/{slug}/questions', StoreQuestionController::class)
            ->middleware('throttle:question-write')
            ->name('products.questions.store');
        Route::delete('questions/{question}', DestroyQuestionController::class)->name('questions.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Admin foundation (Phase 12)
    |----------------------------------------------------------------------
    |
    | `auth:sanctum` + `active` + `permission:` — the three gates every admin
    | route carries. `permission:` is deliberately NOT route-model-binding
    | dependent: it answers 401/403 without ever touching the database for a
    | resource, so a customer probing /admin/orders/999 gets 403, not 404.
    |
    | GET /admin/me is the shell's bootstrap: the SPA asks it which nav items
    | and routes to render, and it is the one route every staff member can
    | reach regardless of their bundle (any permission satisfies it).
    */
    Route::middleware(['auth:sanctum', 'active', 'throttle:admin'])->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('me', \App\Http\Controllers\Api\V1\Admin\Foundation\ShowAdminMeController::class)
            ->middleware('permission:dashboard.view,products.view,orders.view,users.view,content.manage,reviews.moderate,questions.moderate,questions.answer,audit.view,settings.manage')
            ->name('me');
        Route::get('roles', \App\Http\Controllers\Api\V1\Admin\Foundation\ListRolesController::class)
            ->middleware('permission:users.assign_roles,users.view')
            ->name('roles.index');
        Route::get('health', \App\Http\Controllers\Api\V1\Admin\AdminHealthController::class)
            ->middleware('permission:dashboard.view,settings.manage')
            ->name('health');
    });

    Route::middleware(['auth:sanctum', 'active', 'permission:dashboard.view', 'throttle:admin'])
        ->prefix('admin/dashboard')
        ->name('admin.dashboard.')
        ->group(function (): void {
            Route::get('summary', \App\Http\Controllers\Api\V1\Admin\Dashboard\ShowSummaryController::class)
                ->name('summary');
            Route::get('sales', \App\Http\Controllers\Api\V1\Admin\Dashboard\ShowSalesController::class)
                ->name('sales');
            Route::get('best-sellers', \App\Http\Controllers\Api\V1\Admin\Dashboard\ShowBestSellersController::class)
                ->name('best-sellers');
            Route::get('recent-orders', \App\Http\Controllers\Api\V1\Admin\Dashboard\ShowRecentOrdersController::class)
                ->name('recent-orders');
            Route::get('low-stock', \App\Http\Controllers\Api\V1\Admin\Dashboard\ShowLowStockController::class)
                ->name('low-stock');
        });

    Route::middleware(['auth:sanctum', 'active', 'permission:reviews.moderate'])->group(function (): void {
        Route::get('admin/reviews', ListReviewsController::class)
            ->middleware('throttle:admin-moderation')
            ->name('admin.reviews.index');
        Route::get('admin/reviews/{review}', ShowReviewController::class)->name('admin.reviews.show');
        Route::post('admin/reviews/{review}/approve', ApproveReviewController::class)->name('admin.reviews.approve');
        Route::post('admin/reviews/{review}/reject', RejectReviewController::class)->name('admin.reviews.reject');
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function (): void {
        Route::get('admin/questions', ListQuestionsController::class)
            ->middleware('throttle:admin-moderation')
            ->name('admin.questions.index')
            ->middleware('permission:questions.moderate,questions.answer');
        Route::post('admin/questions/{question}/approve', ApproveQuestionController::class)
            ->middleware('permission:questions.moderate')
            ->name('admin.questions.approve');
        Route::post('admin/questions/{question}/reject', RejectQuestionController::class)
            ->middleware('permission:questions.moderate')
            ->name('admin.questions.reject');
        Route::post('admin/questions/{question}/answers', AnswerQuestionController::class)
            ->middleware('permission:questions.answer')
            ->name('admin.questions.answers.store');
        Route::match(['PUT', 'PATCH'], 'admin/answers/{answer}', UpdateAnswerController::class)
            ->middleware('permission:questions.answer')
            ->name('admin.answers.update');
        Route::delete('admin/answers/{answer}', DestroyAnswerController::class)
            ->middleware('permission:questions.answer')
            ->name('admin.answers.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Checkout & orders (Phase 9)
    |----------------------------------------------------------------------
    |
    | POST checkout/summary prices the user's server cart exactly the way
    | PlaceOrder will — same resolvers, same coupon evaluation — so the
    | review screen shows what the order will cost before it exists. It
    | writes nothing.
    |
    | POST checkout/orders creates the order. It requires the
    | `Idempotency-Key` header and honours `expected_total`; both rules
    | live in PlaceOrderAction, not here.
    */
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('checkout/summary', SummaryController::class)
            ->middleware('throttle:checkout-summary')
            ->name('checkout.summary');

        Route::post('checkout/orders', PlaceOrderController::class)
            ->middleware('throttle:checkout-order')
            ->name('checkout.orders.store');

        Route::get('orders', ListOrdersController::class)
            ->middleware('throttle:orders')
            ->name('orders.index');

        Route::get('orders/{order:number}', ShowOrderController::class)->name('orders.show');

        Route::get('orders/{order:number}/invoice', ShowInvoiceController::class)
            ->middleware('throttle:order-invoice')
            ->name('orders.invoice');
        Route::post('orders/{order:number}/cancel', CancelOrderController::class)
            ->middleware('throttle:checkout-order')
            ->name('orders.cancel');
        Route::post('orders/{order:number}/pay', InitiatePaymentController::class)
            ->middleware('throttle:payment-initiate')
            ->name('orders.pay');

        /*
        |----------------------------------------------------------------------
        | Customer Returns (Phase 19)
        |----------------------------------------------------------------------
        */
        Route::get('orders/{order:number}/returnable', \App\Http\Controllers\Api\V1\Returns\ShowReturnEligibilityController::class)
            ->name('orders.returnable');

        Route::prefix('returns')->name('returns.')->group(function (): void {
            Route::get('', \App\Http\Controllers\Api\V1\Returns\ListReturnRequestsController::class)->name('index');
            Route::post('', \App\Http\Controllers\Api\V1\Returns\StoreReturnRequestController::class)->name('store');
            Route::get('{returnRequest:number}', \App\Http\Controllers\Api\V1\Returns\ShowReturnRequestController::class)->name('show');
            Route::post('{returnRequest:number}/images', \App\Http\Controllers\Api\V1\Returns\UploadReturnImageController::class)
                ->middleware('throttle:uploads')
                ->name('images.store');
            Route::post('{returnRequest:number}/submit', \App\Http\Controllers\Api\V1\Returns\SubmitReturnRequestController::class)->name('submit');
            Route::post('{returnRequest:number}/cancel', \App\Http\Controllers\Api\V1\Returns\CancelReturnRequestController::class)->name('cancel');
            Route::put('{returnRequest:number}/shipment', \App\Http\Controllers\Api\V1\Returns\UpdateReturnShipmentController::class)->name('shipment.update');
            Route::get('{returnRequest:number}/receipt', \App\Http\Controllers\Api\V1\Returns\ShowReturnReceiptController::class)->name('receipt');
        });
    });

    /*
    |----------------------------------------------------------------------
    | Notifications (Phase 10)
    |----------------------------------------------------------------------
    |
    | The bell list — the user's own notifications only. Read and delete are
    | idempotent (a repeated click or a double-tap is a no-op, not an error).
    */
    Route::middleware(['auth:sanctum', 'throttle:notifications'])->group(function (): void {
        Route::get('notifications', ListNotificationsController::class)->name('notifications.index');
        Route::get('notifications/unread-count', UnreadCountController::class)->name('notifications.unread-count');
        Route::post('notifications/read-all', ReadAllNotificationsController::class)
            ->middleware('throttle:notification-mutations')
            ->name('notifications.read-all');
        Route::post('notifications/{notification}/read', ReadNotificationController::class)
            ->middleware('throttle:notification-mutations')
            ->name('notifications.read');
        Route::delete('notifications/{notification}', DestroyNotificationController::class)
            ->middleware('throttle:notification-mutations')
            ->name('notifications.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Payment gateway callbacks (Phase 9)
    |----------------------------------------------------------------------
    |
    | The bank posts back here after the customer pays. This route MUST NOT
    | sit behind auth:sanctum or CSRF: the gateway is a third-party site
    | redirecting the customer's browser back cross-site, so there is no
    | session cookie and no XSRF token. Authenticity comes from the
    | gateway's own verification handshake inside
    | HandleGatewayCallbackAction, never from the request headers.
    |
    | GET and POST both reach it — some gateways redirect the browser,
    | others POST a form. The action's idempotency makes a double-hit a
    | no-op either way.
    */
    Route::match(['GET', 'POST'], 'payments/{gateway}/callback', GatewayCallbackController::class)
        ->middleware('throttle:payment-callback')
        ->name('payments.callback');

    /*
     * The mock gateway's page. Mounted unconditionally because the
     * controller 404s itself whenever the mock gateway is disabled or the
     * app runs in production without DEMO_MODE — the route existing is not
     * the mock being enabled.
     */
    Route::get('payments/mock/{authority}', MockPaymentController::class)
        ->middleware('throttle:payment-callback')
        ->name('payments.mock');

    /*
    |----------------------------------------------------------------------
    | Admin catalogue (Phase 4)
    |----------------------------------------------------------------------
    |
    | Every catalogue write in this phase is here, behind `auth:sanctum` and
    | `role:admin` (ADR-009). The prefix is what keeps admin operations off the
    | public surface: there is no route outside this group that creates,
    | updates, publishes or deletes a catalogue record.
    |
    | Nested routes use scopeBindings(), so a variant, image or attribute
    | value must actually belong to the parent named in the URL. Without it,
    | /admin/products/7/variants/99 would happily edit another product's
    | variant as long as the caller was an admin.
    */
    Route::prefix('admin')->name('admin.')
        ->middleware(['auth:sanctum', 'active', 'role:admin'])
        ->group(function (): void {
            Route::prefix('categories')->name('categories.')->group(function (): void {
                Route::get('', \App\Http\Controllers\Api\V1\Admin\Catalog\ListCategoriesController::class)
                    ->name('index');
                Route::post('', StoreCategoryController::class)->name('store');
                Route::match(['PUT', 'PATCH'], '{category}', UpdateCategoryController::class)->name('update');
                Route::delete('{category}', DestroyCategoryController::class)->name('destroy');
            });

            Route::prefix('brands')->name('brands.')->group(function (): void {
                Route::get('', \App\Http\Controllers\Api\V1\Admin\Catalog\ListBrandsController::class)
                    ->name('index');
                Route::post('', StoreBrandController::class)->name('store');
                Route::match(['PUT', 'PATCH'], '{brand}', UpdateBrandController::class)->name('update');
                Route::delete('{brand}', DestroyBrandController::class)->name('destroy');
            });

            Route::prefix('attributes')->name('attributes.')->group(function (): void {
                Route::get('', \App\Http\Controllers\Api\V1\Admin\Catalog\ListAttributesController::class)
                    ->name('index');
                Route::post('', StoreAttributeController::class)->name('store');
                Route::match(['PUT', 'PATCH'], '{attribute}', UpdateAttributeController::class)->name('update');
                Route::delete('{attribute}', DestroyAttributeController::class)->name('destroy');

                Route::post('{attribute}/values', StoreAttributeValueController::class)
                    ->scopeBindings()
                    ->name('values.store');

                Route::match(['PUT', 'PATCH'], '{attribute}/values/{value}', UpdateAttributeValueController::class)
                    ->scopeBindings()
                    ->name('values.update');

                Route::delete('{attribute}/values/{value}', DestroyAttributeValueController::class)
                    ->scopeBindings()
                    ->name('values.destroy');
            });

            Route::prefix('products')->name('products.')->group(function (): void {
                Route::get('', \App\Http\Controllers\Api\V1\Admin\Catalog\ListProductsController::class)
                    ->name('index');
                Route::post('', StoreProductController::class)->name('store');
                Route::get('{product}', \App\Http\Controllers\Api\V1\Admin\Catalog\ShowProductController::class)
                    ->name('show');
                Route::match(['PUT', 'PATCH'], '{product}', UpdateProductController::class)->name('update');
                Route::delete('{product}', DestroyProductController::class)->name('destroy');
                Route::post('{product}/publish', \App\Http\Controllers\Api\V1\Admin\Catalog\ToggleProductPublishController::class)
                    ->defaults('mode', 'publish')
                    ->name('publish');
                Route::post('{product}/unpublish', \App\Http\Controllers\Api\V1\Admin\Catalog\ToggleProductPublishController::class)
                    ->defaults('mode', 'unpublish')
                    ->name('unpublish');

                Route::post('{product}/variants', StoreProductVariantController::class)
                    ->scopeBindings()
                    ->name('variants.store');

                Route::match(['PUT', 'PATCH'], '{product}/variants/{variant}', UpdateProductVariantController::class)
                    ->scopeBindings()
                    ->name('variants.update');

                Route::delete('{product}/variants/{variant}', DestroyProductVariantController::class)
                    ->scopeBindings()
                    ->name('variants.destroy');

                Route::post('{product}/images', StoreProductImageController::class)
                    ->scopeBindings()
                    ->name('images.store');

                // Metadata only — alt text, gallery position, which shot is
                // primary. Replacing the bytes is a delete plus an upload.
                Route::match(['PUT', 'PATCH'], '{product}/images/{image}', UpdateProductImageController::class)
                    ->scopeBindings()
                    ->name('images.update');

                Route::delete('{product}/images/{image}', DestroyProductImageController::class)
                    ->scopeBindings()
                    ->name('images.destroy');
            });
        });

    /*
    |----------------------------------------------------------------------
    | Admin inventory (Phase 12 — M2)
    |----------------------------------------------------------------------
    |
    | `auth:sanctum` + `active` + `permission:inventory.adjust` — the correction
    | gate. Stock moves go through `AdjustStock` so the ledger row records both
    | before and after; a bare column update is impossible by construction.
    */
    Route::middleware(['auth:sanctum', 'active', 'permission:inventory.adjust', 'throttle:admin'])
        ->prefix('admin/variants')
        ->name('admin.variants.')
        ->group(function (): void {
            Route::patch('{variant}/stock', \App\Http\Controllers\Api\V1\Admin\Inventory\AdjustVariantStockController::class)
                ->name('adjust-stock');
        });

    /*
    |----------------------------------------------------------------------
    | Admin discounts & coupons (Phase 12 — M3)
    |----------------------------------------------------------------------
    |
    | `discounts` are campaigns; `coupons` are the existing customer-facing
    | codes — both managed here under the same two permissions.
    |
    | `discounts.manage` is the write gate. `discounts.view` alone is not
    | defined — a manager who can write can read. The existing `coupons.manage`
    | permission gates the coupon CRUD alongside it.
    */
    Route::middleware(['auth:sanctum', 'active', 'permission:discounts.manage,coupons.manage', 'throttle:admin'])
        ->prefix('admin/discounts')
        ->name('admin.discounts.')
        ->group(function (): void {
            Route::get('', \App\Http\Controllers\Api\V1\Admin\Discounts\ListDiscountsController::class)
                ->name('index');
            Route::post('', \App\Http\Controllers\Api\V1\Admin\Discounts\StoreDiscountController::class)
                ->name('store');
            Route::get('{discount}', \App\Http\Controllers\Api\V1\Admin\Discounts\ShowDiscountController::class)
                ->name('show');
            Route::match(['PUT', 'PATCH'], '{discount}', \App\Http\Controllers\Api\V1\Admin\Discounts\UpdateDiscountController::class)
                ->name('update');
            Route::delete('{discount}', \App\Http\Controllers\Api\V1\Admin\Discounts\DestroyDiscountController::class)
                ->name('destroy');
        });

    /*
    |----------------------------------------------------------------------
    | Admin orders (Phase 12 — M4)
    |----------------------------------------------------------------------
    |
    | `orders.view` reads the list and detail. `orders.manage` allows status
    | transitions, shipment updates, and internal notes. Both permissions
    | are needed to do everything.
    */
    Route::middleware(['auth:sanctum', 'active', 'throttle:admin'])
        ->prefix('admin/orders')
        ->name('admin.orders.')
        ->group(function (): void {
            Route::get('', \App\Http\Controllers\Api\V1\Admin\Orders\IndexOrderController::class)
                ->middleware('permission:orders.view')
                ->name('index');
            Route::get('{order}', \App\Http\Controllers\Api\V1\Admin\Orders\ShowOrderController::class)
                ->middleware('permission:orders.view')
                ->name('show');
            Route::post('{order}/transition', \App\Http\Controllers\Api\V1\Admin\Orders\TransitionOrderStatusController::class)
                ->middleware('permission:orders.manage')
                ->name('transition');
            Route::post('{order}/notes', \App\Http\Controllers\Api\V1\Admin\Orders\StoreOrderNoteController::class)
                ->middleware('permission:orders.manage')
                ->name('notes.store');
            Route::post('{order}/shipment', \App\Http\Controllers\Api\V1\Admin\Orders\UpdateShipmentController::class)
                ->middleware('permission:orders.manage')
                ->name('shipment.update');
            Route::post('{order:number}/goodwill-refunds', \App\Http\Controllers\Api\V1\Admin\Orders\StoreGoodwillRefundController::class)
                ->middleware('permission:returns.refund')
                ->name('goodwill-refunds');
        });

    /*
    |----------------------------------------------------------------------
    | Admin returns & RMA (Phase 19)
    |----------------------------------------------------------------------
    */
    Route::middleware(['auth:sanctum', 'active', 'throttle:admin'])
        ->prefix('admin/returns')
        ->name('admin.returns.')
        ->group(function (): void {
            Route::get('', \App\Http\Controllers\Api\V1\Admin\Returns\IndexReturnController::class)
                ->middleware('permission:returns.view')
                ->name('index');
            Route::get('{returnRequest:number}', \App\Http\Controllers\Api\V1\Admin\Returns\ShowReturnController::class)
                ->middleware('permission:returns.view')
                ->name('show');
            Route::post('{returnRequest:number}/approve', \App\Http\Controllers\Api\V1\Admin\Returns\ApproveReturnController::class)
                ->middleware('permission:returns.process')
                ->name('approve');
            Route::post('{returnRequest:number}/reject', \App\Http\Controllers\Api\V1\Admin\Returns\RejectReturnController::class)
                ->middleware('permission:returns.process')
                ->name('reject');
            Route::post('{returnRequest:number}/mark-received', \App\Http\Controllers\Api\V1\Admin\Returns\MarkReceivedReturnController::class)
                ->middleware('permission:returns.process')
                ->name('mark-received');
            Route::post('{returnRequest:number}/refund-preview', \App\Http\Controllers\Api\V1\Admin\Returns\RefundPreviewController::class)
                ->middleware('permission:returns.process')
                ->name('refund-preview');
            Route::post('{returnRequest:number}/inspect', \App\Http\Controllers\Api\V1\Admin\Returns\InspectReturnController::class)
                ->middleware('permission:returns.process')
                ->name('inspect');
            Route::post('{returnRequest:number}/close', \App\Http\Controllers\Api\V1\Admin\Returns\CloseReturnController::class)
                ->middleware('permission:returns.process')
                ->name('close');
            Route::post('{returnRequest:number}/admin-note', \App\Http\Controllers\Api\V1\Admin\Returns\AdminNoteReturnController::class)
                ->middleware('permission:returns.process')
                ->name('admin-note');
            Route::post('{returnRequest:number}/refund/execute', \App\Http\Controllers\Api\V1\Admin\Returns\ExecuteReturnRefundController::class)
                ->middleware('permission:returns.refund')
                ->name('refund.execute');
        });

    /*
    |----------------------------------------------------------------------
    | Admin refunds (Phase 19)
    |----------------------------------------------------------------------
    */
    Route::middleware(['auth:sanctum', 'active', 'throttle:admin'])
        ->prefix('admin/refunds')
        ->name('admin.refunds.')
        ->group(function (): void {
            Route::get('', \App\Http\Controllers\Api\V1\Admin\Refunds\IndexRefundController::class)
                ->middleware('permission:refunds.view')
                ->name('index');
            Route::get('{refund}', \App\Http\Controllers\Api\V1\Admin\Refunds\ShowRefundController::class)
                ->middleware('permission:refunds.view')
                ->name('show');
            Route::post('{refund}/complete-manual', \App\Http\Controllers\Api\V1\Admin\Refunds\CompleteManualRefundController::class)
                ->middleware('permission:returns.refund')
                ->name('complete-manual');
            Route::post('{refund}/retry', \App\Http\Controllers\Api\V1\Admin\Refunds\RetryRefundController::class)
                ->middleware('permission:returns.refund')
                ->name('retry');
            Route::post('{refund}/cancel', \App\Http\Controllers\Api\V1\Admin\Refunds\CancelRefundController::class)
                ->middleware('permission:returns.refund')
                ->name('cancel');
        });

    /*
    |----------------------------------------------------------------------
    | Blog — public storefront (Phase 13 — M1)
    |----------------------------------------------------------------------
    */
    Route::prefix('blog')->name('blog.')->group(function (): void {
        Route::get('posts', \App\Http\Controllers\Api\V1\Blog\IndexPostController::class)
            ->middleware('throttle:catalog')
            ->name('posts.index');
        Route::get('posts/{slug}', \App\Http\Controllers\Api\V1\Blog\ShowPostController::class)
            ->middleware('throttle:catalog')
            ->name('posts.show');
        Route::get('categories', \App\Http\Controllers\Api\V1\Blog\IndexCategoryController::class)
            ->middleware('throttle:catalog')
            ->name('categories.index');
        Route::get('tags', \App\Http\Controllers\Api\V1\Blog\IndexTagController::class)
            ->middleware('throttle:catalog')
            ->name('tags.index');
        Route::get('posts/{slug}/comments', \App\Http\Controllers\Api\V1\Blog\IndexCommentController::class)
            ->middleware('throttle:catalog')
            ->name('posts.comments.index');
        Route::post('posts/{slug}/comments', \App\Http\Controllers\Api\V1\Blog\StoreCommentController::class)
            ->middleware(['auth:sanctum', 'throttle:review-write'])
            ->name('posts.comments.store');
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('account/comments', \App\Http\Controllers\Api\V1\Blog\IndexAccountCommentController::class)
            ->name('account.comments');
        Route::delete('comments/{id}', \App\Http\Controllers\Api\V1\Blog\DestroyCommentController::class)
            ->name('comments.destroy');
    });

    /*
    |----------------------------------------------------------------------
    | Admin blog & comments (Phase 13 — M1)
    |----------------------------------------------------------------------
    */
    Route::middleware(['auth:sanctum', 'active', 'throttle:admin'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function (): void {
            // Blog posts, categories, tags gated by blog.manage
            Route::middleware('permission:blog.manage')->prefix('blog')->name('blog.')->group(function (): void {
                Route::get('posts', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogPostController::class, 'index'])->name('posts.index');
                Route::post('posts', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogPostController::class, 'store'])->name('posts.store');
                Route::get('posts/{id}', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogPostController::class, 'show'])->name('posts.show');
                Route::match(['PUT', 'PATCH'], 'posts/{id}', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogPostController::class, 'update'])->name('posts.update');
                Route::delete('posts/{id}', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogPostController::class, 'destroy'])->name('posts.destroy');
                Route::post('posts/{id}/restore', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogPostController::class, 'restore'])->name('posts.restore');
                Route::post('posts/{id}/publish', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogPostController::class, 'publish'])->name('posts.publish');
                Route::post('posts/{id}/unpublish', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogPostController::class, 'unpublish'])->name('posts.unpublish');
                Route::post('posts/{id}/featured-image', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogPostController::class, 'uploadFeaturedImage'])->name('posts.featured-image');

                Route::get('categories', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogCategoryController::class, 'index'])->name('categories.index');
                Route::post('categories', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogCategoryController::class, 'store'])->name('categories.store');
                Route::match(['PUT', 'PATCH'], 'categories/{id}', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogCategoryController::class, 'update'])->name('categories.update');
                Route::delete('categories/{id}', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogCategoryController::class, 'destroy'])->name('categories.destroy');
                Route::post('categories/reorder', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogCategoryController::class, 'reorder'])->name('categories.reorder');

                Route::get('tags', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogTagController::class, 'index'])->name('tags.index');
                Route::post('tags', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogTagController::class, 'store'])->name('tags.store');
                Route::match(['PUT', 'PATCH'], 'tags/{id}', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogTagController::class, 'update'])->name('tags.update');
                Route::delete('tags/{id}', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminBlogTagController::class, 'destroy'])->name('tags.destroy');
            });

            // Comments moderation gated by comments.moderate
            Route::middleware('permission:comments.moderate')->prefix('comments')->name('comments.')->group(function (): void {
                Route::get('', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminCommentController::class, 'index'])->name('index');
                Route::post('bulk', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminCommentController::class, 'bulk'])->name('bulk');
                Route::post('{id}/approve', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminCommentController::class, 'approve'])->name('approve');
                Route::post('{id}/reject', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminCommentController::class, 'reject'])->name('reject');
                Route::delete('{id}', [\App\Http\Controllers\Api\V1\Admin\Blog\AdminCommentController::class, 'destroy'])->name('destroy');
            });

            // SEO redirects gated by seo.manage
            Route::middleware('permission:seo.manage')->prefix('seo')->name('seo.')->group(function (): void {
                Route::get('redirects', [\App\Http\Controllers\Api\V1\Admin\Seo\AdminRedirectController::class, 'index'])->name('redirects.index');
                Route::post('redirects', [\App\Http\Controllers\Api\V1\Admin\Seo\AdminRedirectController::class, 'store'])->name('redirects.store');
                Route::delete('redirects/{id}', [\App\Http\Controllers\Api\V1\Admin\Seo\AdminRedirectController::class, 'destroy'])->name('redirects.destroy');
            });

            // Automation & Integrations (Phase 17) gated by integrations.manage
            Route::middleware('permission:integrations.manage')->prefix('integrations')->name('integrations.')->group(function (): void {
                Route::get('settings', \App\Http\Controllers\Api\V1\Admin\Integrations\ShowIntegrationSettingsController::class)->name('settings.show');
                Route::put('settings', \App\Http\Controllers\Api\V1\Admin\Integrations\UpdateIntegrationSettingsController::class)->name('settings.update');

                Route::prefix('api-clients')->name('api-clients.')->group(function (): void {
                    Route::get('', \App\Http\Controllers\Api\V1\Admin\Integrations\ListApiClientsController::class)->name('index');
                    Route::post('', \App\Http\Controllers\Api\V1\Admin\Integrations\StoreApiClientController::class)->name('store');
                    Route::get('{client}', \App\Http\Controllers\Api\V1\Admin\Integrations\ShowApiClientController::class)->name('show');
                    Route::put('{client}', \App\Http\Controllers\Api\V1\Admin\Integrations\UpdateApiClientController::class)->name('update');
                    Route::post('{client}/rotate', \App\Http\Controllers\Api\V1\Admin\Integrations\RotateApiClientSecretController::class)->name('rotate');
                    Route::delete('{client}', \App\Http\Controllers\Api\V1\Admin\Integrations\RevokeApiClientController::class)->name('revoke');
                });

                Route::prefix('webhook-endpoints')->name('webhook-endpoints.')->group(function (): void {
                    Route::get('', \App\Http\Controllers\Api\V1\Admin\Integrations\ListWebhookEndpointsController::class)->name('index');
                    Route::post('', \App\Http\Controllers\Api\V1\Admin\Integrations\StoreWebhookEndpointController::class)->name('store');
                    Route::get('{endpoint}', \App\Http\Controllers\Api\V1\Admin\Integrations\ShowWebhookEndpointController::class)->name('show');
                    Route::put('{endpoint}', \App\Http\Controllers\Api\V1\Admin\Integrations\UpdateWebhookEndpointController::class)->name('update');
                    Route::delete('{endpoint}', \App\Http\Controllers\Api\V1\Admin\Integrations\DestroyWebhookEndpointController::class)->name('destroy');
                    Route::post('{endpoint}/rotate-secret', \App\Http\Controllers\Api\V1\Admin\Integrations\RotateWebhookEndpointSecretController::class)->name('rotate-secret');
                    Route::post('{endpoint}/test', \App\Http\Controllers\Api\V1\Admin\Integrations\TestWebhookEndpointController::class)->name('test');
                    Route::get('{endpoint}/deliveries', \App\Http\Controllers\Api\V1\Admin\Integrations\ListWebhookDeliveriesController::class)->name('deliveries');
                });

                Route::post('webhook-deliveries/{delivery}/resend', \App\Http\Controllers\Api\V1\Admin\Integrations\ResendWebhookDeliveryController::class)
                    ->name('webhook-deliveries.resend');
            });
            // Human-approved drafts (Phase 17) gated by drafts.review
            Route::middleware('permission:drafts.review')->prefix('drafts')->name('drafts.')->group(function (): void {
                Route::get('', \App\Http\Controllers\Api\V1\Admin\Integrations\Drafts\ListDraftsController::class)->name('index');
                Route::get('{draft}', \App\Http\Controllers\Api\V1\Admin\Integrations\Drafts\ShowDraftController::class)->name('show');
                Route::post('{draft}/approve', \App\Http\Controllers\Api\V1\Admin\Integrations\Drafts\ApproveDraftController::class)->name('approve');
                Route::post('{draft}/reject', \App\Http\Controllers\Api\V1\Admin\Integrations\Drafts\RejectDraftController::class)->name('reject');
            });

            // Users administration / phone unlink (Phase 18)
            Route::middleware('permission:users.view,messaging.manage')->prefix('users')->name('users.')->group(function (): void {
                Route::get('', \App\Http\Controllers\Api\V1\Admin\Users\ListUsersController::class)->name('index');
                Route::post('{id}/unlink-phone', \App\Http\Controllers\Api\V1\Admin\Users\UnlinkUserPhoneController::class)->name('unlink-phone');
            });

            // Messaging management (Phase 18)
            Route::prefix('messaging')->name('messaging.')->group(function (): void {
                Route::middleware('permission:messaging.view,messaging.manage')->group(function (): void {
                    Route::get('overview', \App\Http\Controllers\Api\V1\Admin\Messaging\OverviewController::class)->name('overview');
                    Route::get('settings', \App\Http\Controllers\Api\V1\Admin\Messaging\ShowSettingsController::class)->name('settings.show');
                    Route::get('sms', \App\Http\Controllers\Api\V1\Admin\Messaging\ListSmsMessagesController::class)->name('sms.index');
                    Route::get('suppressions', \App\Http\Controllers\Api\V1\Admin\Messaging\ListSuppressionsController::class)->name('suppressions.index');
                });

                Route::middleware('permission:messaging.manage')->group(function (): void {
                    Route::put('settings', \App\Http\Controllers\Api\V1\Admin\Messaging\UpdateSettingsController::class)->name('settings.update');
                    Route::post('sms/{id}/resend', \App\Http\Controllers\Api\V1\Admin\Messaging\ResendSmsMessageController::class)->name('sms.resend');
                    Route::post('suppressions', \App\Http\Controllers\Api\V1\Admin\Messaging\StoreSuppressionController::class)->name('suppressions.store');
                    Route::delete('suppressions/{id}', \App\Http\Controllers\Api\V1\Admin\Messaging\DestroySuppressionController::class)->name('suppressions.destroy');
                });
            });

            // Search Administration (Phase 20)
            Route::prefix('search')->name('search.')->group(function (): void {
                // search.view
                Route::middleware('permission:search.view')->group(function (): void {
                    Route::get('status', [\App\Http\Controllers\Api\V1\Admin\Search\SearchStatusController::class, 'status'])->name('status');
                    Route::get('runs', [\App\Http\Controllers\Api\V1\Admin\Search\SearchOperationsController::class, 'runs'])->name('runs');
                    Route::get('analytics', [\App\Http\Controllers\Api\V1\Admin\Search\SearchAnalyticsController::class, 'analytics'])->name('analytics');
                });

                // search.manage
                Route::middleware('permission:search.manage')->group(function (): void {
                    Route::put('settings', [\App\Http\Controllers\Api\V1\Admin\Search\SearchStatusController::class, 'updateSettings'])->name('settings.update');
                    Route::post('circuit-breaker/reset', [\App\Http\Controllers\Api\V1\Admin\Search\SearchStatusController::class, 'resetCircuitBreaker'])->name('circuit-breaker.reset');
                    Route::post('verify', [\App\Http\Controllers\Api\V1\Admin\Search\SearchOperationsController::class, 'verify'])->name('verify');
                    Route::get('synonyms/preview', [\App\Http\Controllers\Api\V1\Admin\Search\SynonymsController::class, 'preview'])->name('synonyms.preview');
                    Route::apiResource('synonyms', \App\Http\Controllers\Api\V1\Admin\Search\SynonymsController::class);
                });

                // search.reindex
                Route::middleware('permission:search.reindex')->group(function (): void {
                    Route::post('reindex', [\App\Http\Controllers\Api\V1\Admin\Search\SearchOperationsController::class, 'reindex'])->name('reindex');
                });
            });
        });

    /*
    |--------------------------------------------------------------------------
    | Agent Tool API (Phase 17)
    |--------------------------------------------------------------------------
    */
    Route::middleware(['api-client'])->prefix('agent')->name('agent.')->group(function (): void {
        Route::get('ping', \App\Http\Controllers\Api\V1\Agent\AgentPingController::class)->name('ping');
        Route::get('test-scope', \App\Http\Controllers\Api\V1\Agent\AgentScopedTestController::class)
            ->middleware('scope:catalog:read')
            ->name('test-scope');

        Route::get('tools', \App\Http\Controllers\Api\V1\Agent\Tools\ToolCatalogController::class)->name('tools');

        // catalog:read
        Route::middleware('scope:catalog:read')->group(function (): void {
            Route::get('products/search', \App\Http\Controllers\Api\V1\Agent\Catalog\SearchProductsController::class)->name('products.search');
            Route::get('products/{id_or_slug}', \App\Http\Controllers\Api\V1\Agent\Catalog\ShowProductController::class)->name('products.show');
            Route::get('categories', \App\Http\Controllers\Api\V1\Agent\Catalog\ListCategoriesController::class)->name('categories.index');
        });

        // orders:lookup
        Route::post('orders/lookup', \App\Http\Controllers\Api\V1\Agent\Orders\LookupOrderController::class)
            ->middleware('scope:orders:lookup')
            ->name('orders.lookup');

        // inventory:read
        Route::get('inventory/low-stock', \App\Http\Controllers\Api\V1\Agent\Inventory\LowStockController::class)
            ->middleware('scope:inventory:read')
            ->name('inventory.low-stock');

        // reports:read
        Route::get('reports/daily', \App\Http\Controllers\Api\V1\Agent\Reports\DailyReportController::class)
            ->middleware('scope:reports:read')
            ->name('reports.daily');

        // reviews:read
        Route::middleware('scope:reviews:read')->group(function (): void {
            Route::get('reviews/pending', \App\Http\Controllers\Api\V1\Agent\Reviews\PendingReviewsController::class)->name('reviews.pending');
            Route::get('questions/unanswered', \App\Http\Controllers\Api\V1\Agent\Reviews\UnansweredQuestionsController::class)->name('questions.unanswered');
        });

        // drafts:write
        Route::post('drafts', \App\Http\Controllers\Api\V1\Agent\Drafts\StoreDraftController::class)
            ->middleware('scope:drafts:write')
            ->name('drafts.store');

        // notes:write
        Route::post('orders/{order}/notes', \App\Http\Controllers\Api\V1\Agent\Orders\StoreOrderNoteController::class)
            ->middleware('scope:notes:write')
            ->name('orders.notes.store');
    });
});

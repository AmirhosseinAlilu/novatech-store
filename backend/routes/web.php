<?php

use App\Http\Controllers\Web\FeedController;
use App\Http\Controllers\Web\RobotsController;
use App\Http\Controllers\Web\SitemapController;
use App\Http\Controllers\Web\SpaShellController;
use Illuminate\Support\Facades\Route;

// SEO feeds and sitemaps (rate limited 60/min)
Route::middleware(['throttle:60,1'])->group(function (): void {
    Route::get('/robots.txt', RobotsController::class)->name('robots.txt');
    Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
    Route::get('/sitemaps/products-{chunk}.xml', [SitemapController::class, 'products'])
        ->whereNumber('chunk')
        ->name('sitemap.products');
    Route::get('/sitemaps/categories.xml', [SitemapController::class, 'categories'])->name('sitemap.categories');
    Route::get('/sitemaps/blog.xml', [SitemapController::class, 'blog'])->name('sitemap.blog');
    Route::get('/sitemaps/pages.xml', [SitemapController::class, 'pages'])->name('sitemap.pages');

    Route::get('/blog/feed.xml', FeedController::class)->name('blog.feed');
});

// Dual-register CSRF cookie endpoint for SPA clients querying under /api/v1
Route::get('/api/v1/sanctum/csrf-cookie', [\Laravel\Sanctum\Http\Controllers\CsrfCookieController::class, 'show'])
    ->middleware(['web']);

// Named login route for graceful fallback redirects
Route::get('/login', fn () => redirect(rtrim((string) config('shop.frontend_url'), '/') . '/login'))->name('login');

// Fallback to SEO SPA Shell for storefront navigation
Route::fallback(SpaShellController::class)->name('spa.shell');

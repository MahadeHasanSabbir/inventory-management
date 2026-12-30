<?php

use App\Http\Controllers\Billing\BillingWebhookController;
use App\Http\Controllers\Billing\SslCommerzReturnController;
use App\Http\Controllers\ShopPaymentController;
use App\Http\Controllers\Site\SiteController;
use App\Http\Controllers\SwitchLocaleController;
use App\Http\Middleware\RefuseBlockedGuests;
use App\Models\Company;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Public site.
Route::get('/', [SiteController::class, 'home'])->name('site.home');
Route::get('/pricing', [SiteController::class, 'pricing'])->name('site.pricing');
Route::get('/contact', [SiteController::class, 'contact'])->name('site.contact');
Route::post('/contact', [SiteController::class, 'storeContact'])->middleware('throttle:5,10')->name('site.contact.store');

Route::post('/locale/{locale}', SwitchLocaleController::class)->name('locale.switch');

// Payment gateways post here without a CSRF token; each gateway verifies what it receives.
// Customers come back from SSLCommerz without their session, so they look like guests here.
Route::withoutMiddleware([ValidateCsrfToken::class, RefuseBlockedGuests::class])->middleware('throttle:billing')->group(function (): void {
    Route::post('/billing/{gateway}/webhook', BillingWebhookController::class)
        ->whereIn('gateway', array_keys(Company::gatewayOptions()))
        ->name('billing.webhook');
    Route::match(['get', 'post'], '/billing/sslcommerz/return/{result}', SslCommerzReturnController::class)
        ->whereIn('result', ['success', 'fail', 'cancel'])
        ->name('billing.sslcommerz.return');

    // The same for the companies' online shops, each with its own SSLCommerz store.
    Route::post('/shop/payments/ipn', [ShopPaymentController::class, 'notify'])->name('shop.payments.ipn');
    Route::match(['get', 'post'], '/shop/payments/return/{result}', [ShopPaymentController::class, 'comeBack'])
        ->whereIn('result', ['success', 'fail', 'cancel'])
        ->name('shop.payments.return');
});

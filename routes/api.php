<?php

use App\Enums\ApiAbility;
use App\Http\Controllers\Api\Shop\ShopCatalogController;
use App\Http\Controllers\Api\Shop\ShopController;
use App\Http\Controllers\Api\Shop\ShopOrderController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Middleware\Api\EnsureShopIsOpen;
use App\Http\Middleware\Api\LimitFailedApiTokens;
use App\Http\Middleware\Api\SetApiCompany;
use Illuminate\Support\Facades\Route;

/*
| The e-commerce API, /api/v1. Authenticated by a company's API token
| (Bearer), limited per token by the company's plan; each group needs a
| token ability. Docs: /docs/api (php artisan scribe:generate).
*/

Route::prefix('v1')
    ->name('api.v1.')
    ->middleware([LimitFailedApiTokens::class, 'auth:sanctum', SetApiCompany::class, 'throttle:api'])
    ->group(function (): void {
        Route::middleware(ApiAbility::CatalogRead->middleware())->group(function (): void {
            Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::get('products', [ProductController::class, 'index'])->name('products.index');
            Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show')->whereNumber('product');
        });

        Route::middleware(ApiAbility::StockRead->middleware())->group(function (): void {
            Route::get('variants/{variant}/availability', [StockController::class, 'availability'])->name('variants.availability')->whereNumber('variant');
            Route::post('stock/check', [StockController::class, 'check'])->name('stock.check');
        });

        Route::middleware(ApiAbility::OrdersRead->middleware())->group(function (): void {
            Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show')->whereNumber('order');
        });

        Route::middleware(ApiAbility::OrdersWrite->middleware())->group(function (): void {
            Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
            Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel')->whereNumber('order');
        });

        // The online shop's own API. Contract: docs/shop-api/README.md.
        Route::prefix('shop')->name('shop.')->group(function (): void {
            Route::middleware([ApiAbility::ShopRead->middleware(), EnsureShopIsOpen::class])->group(function (): void {
                Route::get('/', [ShopController::class, 'show'])->name('show');
                Route::get('pages', [ShopController::class, 'pages'])->name('pages.index');
                Route::get('pages/{slug}', [ShopController::class, 'page'])->name('pages.show');
                Route::post('quote', [ShopController::class, 'quote'])->name('quote');
                Route::get('categories', [ShopCatalogController::class, 'categories'])->name('categories');
                Route::get('filters', [ShopCatalogController::class, 'filters'])->name('filters');
                Route::get('products', [ShopCatalogController::class, 'products'])->name('products.index');
                Route::get('products/{slug}', [ShopCatalogController::class, 'product'])->name('products.show');
                Route::get('orders/{id}', [ShopOrderController::class, 'show'])->name('orders.show')->whereNumber('id');
                Route::post('orders/track', [ShopOrderController::class, 'track'])->name('orders.track');
            });

            Route::middleware([ApiAbility::ShopWrite->middleware(), EnsureShopIsOpen::class])->group(function (): void {
                Route::post('orders', [ShopOrderController::class, 'store'])->name('orders.store');
                Route::post('orders/{id}/payment', [ShopOrderController::class, 'pay'])->name('orders.payment')->whereNumber('id')->middleware('throttle:shop-payment');
                Route::post('orders/{id}/payment/check', [ShopOrderController::class, 'checkPayment'])->name('orders.payment.check')->whereNumber('id')->middleware('throttle:shop-payment');
            });
        });

        Route::middleware(ApiAbility::CustomersWrite->middleware())->group(function (): void {
            Route::post('customers', [CustomerController::class, 'upsert'])->name('customers.upsert');
        });
    });

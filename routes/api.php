<?php

use App\Enums\ApiAbility;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\StockController;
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

        Route::middleware(ApiAbility::CustomersWrite->middleware())->group(function (): void {
            Route::post('customers', [CustomerController::class, 'upsert'])->name('customers.upsert');
        });
    });

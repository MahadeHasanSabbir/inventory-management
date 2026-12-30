<?php

namespace App\Providers\Filament;

use App\Filament\App\Pages\AcceptInvitation;
use App\Filament\App\Pages\PointOfSale;
use App\Filament\App\Pages\Tenancy\EditCompanyProfile;
use App\Filament\App\Pages\Tenancy\RegisterCompany;
use App\Filament\App\Support\BillingBanner;
use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\LabelSheetController;
use App\Http\Controllers\PosReceiptController;
use App\Http\Controllers\PurchaseOrderPdfController;
use App\Http\Middleware\EnsureCompanyMfaPolicy;
use App\Http\Middleware\SetCurrentCompany;
use App\Models\Company;
use App\Providers\Filament\Concerns\ConfiguresPanelDefaults;
use Filament\Http\Middleware\Authenticate;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Route;

/**
 * The tenant panel at /app/{company-slug}: everything a company works with.
 */
class AppPanelProvider extends PanelProvider
{
    use ConfiguresPanelDefaults;

    public function panel(Panel $panel): Panel
    {
        return $this->applyDefaults($panel)
            ->default()
            ->id('app')
            ->path('app')
            ->login(Login::class)
            ->registration()
            ->passwordReset()
            ->emailVerification()
            // Simple (card) layout: the profile has no company, and the full layout
            // needs one for its navigation and tenant menu.
            ->profile(EditProfile::class)
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->tenant(Company::class, slugAttribute: 'slug')
            ->tenantRegistration(RegisterCompany::class)
            ->tenantProfile(EditCompanyProfile::class)
            ->tenantMiddleware([SetCurrentCompany::class], isPersistent: true)
            // Registers the MFA set-up page; the middleware decides per company whether MFA is forced.
            ->requiresMultiFactorAuthentication()
            ->multiFactorAuthenticationRequiredMiddlewareName(EnsureCompanyMfaPolicy::class)
            ->authenticatedRoutes(function (): void {
                Route::get('invitations/{token}', AcceptInvitation::class)->name('invitations.accept');
            })
            ->authenticatedTenantRoutes(function (Panel $panel): void {
                // Filament adds these two checks to its own pages only.
                Route::middleware([
                    $panel->getEmailVerifiedMiddleware(),
                    $panel->getMultiFactorAuthenticationRequiredMiddleware(),
                ])->group(function (): void {
                    Route::get('labels', LabelSheetController::class)->name('labels');
                    Route::get('purchase-orders/{purchaseOrder}/pdf', PurchaseOrderPdfController::class)->name('purchase-orders.pdf')->whereNumber('purchaseOrder');
                    Route::get('invoices/{invoice}/pdf', InvoicePdfController::class)->name('invoices.pdf')->whereNumber('invoice');
                    Route::get('pos/receipts/{order}', PosReceiptController::class)->name('pos.receipt')->whereNumber('order');
                });
            })
            // The camera barcode scanner, on the till only.
            ->renderHook(PanelsRenderHook::BODY_END, fn () => PointOfSale::scannerScript(), scopes: PointOfSale::class)
            // Trial ending, payment overdue or read-only: on every page.
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => BillingBanner::render())
            ->databaseNotifications()
            ->databaseNotificationsPollingInterval('60s')
            ->navigationGroups([
                NavigationGroup::make(fn (): string => __('navigation.catalog')),
                NavigationGroup::make(fn (): string => __('navigation.sales')),
                NavigationGroup::make(fn (): string => __('navigation.online_shop')),
                NavigationGroup::make(fn (): string => __('navigation.inventory')),
                NavigationGroup::make(fn (): string => __('navigation.purchasing')),
                NavigationGroup::make(fn (): string => __('navigation.reports')),
                NavigationGroup::make(fn (): string => __('navigation.settings')),
            ])
            ->discoverResources(in: app_path('Filament/App/Resources'), for: 'App\Filament\App\Resources')
            ->discoverPages(in: app_path('Filament/App/Pages'), for: 'App\Filament\App\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/App/Widgets'), for: 'App\Filament\App\Widgets')
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}

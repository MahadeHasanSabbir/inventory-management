# Inventory SaaS

A multi-tenant inventory, purchasing, sales and POS SaaS. Built with PHP 8.4, Laravel 13, Filament 5 (Livewire 4, Tailwind 4), MySQL 8.4 and Pest 4.

## Local development (native Windows only)

There is no Docker, Sail, Redis or Horizon locally, and no SQLite. Don't add them, and don't change the stack without asking.

- PHP 8.4 is at `C:\php\php84`. MySQL 8.4 runs on `127.0.0.1:3306` as `root` with no password.
- Dev DB: `inventory_management`. Test DB: `inventory_management_test`, set in `phpunit.xml`. Tests never touch the dev DB.
- Queue, cache and session all use the `database` driver. Mail goes to the `log` driver.

```bash
composer setup                       # first run: install, .env, key, migrate, scribe, npm build
php artisan migrate:fresh --seed     # demo data (prints a demo API token)
php artisan db:seed --class=ShopDemoSeeder   # company Demo Shop for the shop API (repeatable, prints its token once)
composer dev                         # artisan dev: serve + queue:listen + vite (no pail; it needs pcntl)
php artisan schedule:work            # scheduler, in a separate terminal when you need it
```

Demo logins (password `password`): `admin@example.com` (super admin, `/admin`), `owner@example.com` (owner of Demo Traders, BDT, and Acme Global), `cashier@example.com` (cashier, Bangla UI).

URLs: `/` public site, `/app` tenant panel, `/admin` platform panel, `/api/v1` API, `/docs/api` API docs (`/docs.postman`, `/docs.openapi`).

## Checks

```bash
php artisan test --compact                      # Pest, all of it, against the MySQL test DB
php artisan test --compact --filter=StockService
vendor/bin/pint --test                          # style (vendor/bin/pint to fix)
vendor/bin/phpstan analyse --memory-limit=2G    # Larastan
php artisan scribe:generate                     # regenerate API docs and the Postman collection
```

**API end-to-end:** after `migrate:fresh --seed` (it prints a demo token), the generated collection (`/docs.postman`) runs as is, each part with its own company's token: `postman collection run <collection> -i Catalog -i Stock -i Orders -i Customers --env-var token=<token>`, and after `ShopDemoSeeder`, `-i "Online shop"` with Demo Shop's token ("Pay" answers 422: the example order is paid on delivery). The docs' examples come from `App\Http\Api\ApiExamples`; see its docblock for the details.

Feature tests use `RefreshDatabase` and sync permissions before each test. The helpers in `tests/Pest.php` are the way to set up a test: `companyWithMember()`, `useCompany()`, `inAppPanel()`, `asCompany()`, `stockItem()`, `receiveStock()`, `onPlan()`, `apiToken()` and `api()`.

## Rules the code depends on

**Tenancy (single DB, `company_id`):**
- Every tenant model uses `BelongsToCompany`, which is enforced by an arch test. Its scope **fails closed**: querying or saving with no current company throws `MissingCompanyContext`. A save into a different company also throws.
- The current company lives in the `CurrentCompany` singleton. Three things set it: the Filament tenant middleware (`SetCurrentCompany`), the API token middleware, and the `WithCompanyContext` job middleware. Jobs carry a `companyId`. Commands use `CurrentCompany::runAs()`.
- Platform code opts out explicitly with `Model::withoutCompanyScope()`.
- Unique indexes on tenant tables are composite with `company_id`.

**Stock:**
- `App\Services\Inventory\StockService` is the **only writer** of `stock_levels`, `stock_movements`, `stock_reservations` and serial status. Those models use `WrittenByStockService`, so a direct save or delete throws. Arch tests enforce this.
- Every change takes a row lock on the variant and writes a ledger movement. Stock never goes negative, and expired batches can't be sold.
- Callers that touch several variants call `lockVariants()` first.
- Allocation is FEFO (`AllocationService`). Costing is weighted average in base currency (`CostingService`). Sales lines snapshot the unit cost at fulfilment.

**Money and quantities:**
- Money is stored as integer minor units through `MoneyCast` (Brick Money), in the document's currency, with `exchange_rate` and `base_*` totals in the company's base currency. Reports use base currency.
- An amount with too many decimals is rejected, never rounded.
- Quantities are `decimal(15,3)`. Use `Quantity`, `Decimal` or BigDecimal for arithmetic, never floats.

**Online shop** (the website is another project; this one has its API and panel):
- `docs/shop-api/README.md` is the contract, and `docs/shop-api/fixtures` has an example of every answer. Tests compare the API with the fixtures, and `ShopDemoSeeder` and the API docs use them. After 1.0, only add to it, and note it in the changelog.
- The shop never sends a price. `ShopQuotes` prices a cart, and `PlaceShopOrder` builds the order from that same quote and refuses it if the customer saw another total. Prices include tax.
- An online order is a `SalesOrder` (channel `shop`) with a `SalesOrderDelivery`. The customer's details stay there: no `Customer` is made, and the API never returns them.
- `App\Support\Payments\SslCommerz` is the only client for SSLCommerz, for billing and for shops. What a notice or a browser says is a hint: money counts once `validate()` and `pays()` confirm it. Only `ShopPayments` changes a `ShopPayment`.
- `shop.payments` (owner and admin) guards the SSLCommerz store and the shop's address.

**Layout:**
- Domain logic lives in `app/Services` and `app/Actions/{Inventory,Purchasing,Sales,Pos,Team}`. Filament resources and API controllers stay thin.
- Actions and the API must not use Filament, and API controllers must not use the `DB` facade. Arch tests enforce both.
- Business-rule failures extend `UserFacingException`, with translated messages in `lang/*/<group>.php` under `errors`. The panel shows them as notifications.
- Billing lives in `app/Billing`: `BillingGateway` with the Stripe and SSLCommerz drivers. Plans and limits are in `config/plans.php`, and `PlanLimits` enforces them in policies, actions and the API.
- The API is in `app/Http/Controllers/Api/V1`, `app/Http/Resources`, `app/Http/Api`. Outbound HMAC webhooks are in `app/Webhooks`.
- Panels: `app/Filament/App` (tenant) and `app/Filament/Admin` (platform), wired in `app/Providers/Filament`.

**Permissions:**
- `App\Support\Permissions\PermissionRegistry` is the single source of `resource.action` permissions and of what each role gets.
- After changing it, run `php artisan app:sync-permissions` (the seeder runs it too). Policies check these permissions.

**IP blocking:**
- `App\Support\Security\IpBlocklist` is the way to read and write blocks. Settings are in `config/security.php`.
- A manual block refuses every request (`RefuseBlockedIps`, global). An automatic block refuses guests only (`RefuseBlockedGuests` on web and panel routes, `LimitFailedApiTokens` on the API), because many shops share one address. Keep it that way.
- `LimitFailedApiTokens` must stay before authentication in the middleware priority list (`bootstrap/app.php`).

**Activity log:** tenant models use `RecordsActivity`. The exceptions are listed in `tests/Arch/ArchTest.php`.

**Localization (en + bn):**
- Every key in `lang/en/*.php` must exist in `lang/bn/*.php` with the same placeholders. `TranslationParityTest` enforces this.
- `lang/bn.json` holds JSON strings.
- PDFs use mPDF (`App\Support\Pdf\PdfFactory`) with Hind Siliguri for Bangla (`config/pdf.php`; mPDF can't read Noto Sans Bengali's GPOS tables). Don't switch to dompdf, because it can't shape Bangla conjuncts.

**Mobile:** every screen must work at 360px wide. Use responsive table columns (`visibleFrom('md')`), single-column forms on mobile, and `inputMode('decimal')` for quantities and prices.

## Scheduled jobs (`routes/console.php`)

- `inventory:send-digests`: runs hourly and sends each company its low-stock and expiry digest at 08:00 in the company's timezone.
- `inventory:compute-metrics`: runs at 01:30 and rebuilds forecasts and reorder suggestions.
- `billing:renewals`: runs at 06:00 and issues SSLCommerz renewal invoices.
- `shop:expire-orders`: runs every minute. Cancels online orders not paid within 45 minutes, and looks hourly for payments whose notice was lost.
- `app:record-health`: runs every minute. Stores CPU, memory and disk use for `/admin/system-health`, proves the scheduler and a queue worker are alive, and emails super admins about lasting problems (`HealthAlerts`, sent without the queue on purpose).
- `model:prune`: runs daily on webhook deliveries, the activity log, login events, ended IP blocks and health samples.

Other commands: `app:super-admin`, `app:sync-permissions` and `app:unblock-ip`.

## Production (hosting not chosen yet)

Behind a proxy, `TRUSTED_PROXIES` must be set, or every visitor has the proxy's address and one attacker gets everyone blocked.

The code is driver-agnostic. Redis, Horizon, S3 and Supervisor are switched on through `.env` at deploy time.
- The Stripe webhook is `POST /billing/stripe/webhook` and needs `STRIPE_*` keys.
- SSLCommerz needs `SSLCOMMERZ_*` and a public URL for IPN. The shops' IPN is `POST /shop/payments/ipn` under `APP_URL`.
- Outbound webhooks require https on public hosts unless `WEBHOOKS_ALLOW_HTTP` and `WEBHOOKS_ALLOW_PRIVATE_HOSTS` are set.

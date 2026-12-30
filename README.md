# Inventory SaaS

Inventory, purchasing, sales and point of sale for many companies in one application. Each company has its own catalog, warehouses, team, currency and language (English or Bangla), and pays for a plan. Every screen works on a phone.

## What it does

| Area | Features |
|---|---|
| **Catalog** | Products with variants, barcodes and label printing; tracking by batch and expiry date or by serial number |
| **Stock** | Several warehouses, transfers, adjustments and counts; first-expired-first-out picking, weighted average cost, a full movement history |
| **Purchasing** | Suppliers, purchase orders, goods receipts, reorder suggestions from the demand forecast |
| **Sales** | Orders, invoices, payments, returns, several currencies |
| **Point of sale** | Registers and sessions, scanning by camera or scanner, receipts |
| **Reports** | Sales and profit, stock value, expiry; export to Excel and CSV |
| **Online shop** | Storefront settings, banners, pages, coupons and delivery areas; orders paid on delivery or through SSLCommerz, with tracking. The website itself is a separate application that uses the shop API |
| **API and webhooks** | REST API for online shops, signed webhooks |
| **Platform** | Plans and billing (Stripe, SSLCommerz), public site, admin panel with system health and IP blocking |

## Built with

PHP 8.4, Laravel 13, Filament 5 (Livewire 4, Tailwind 4), MySQL 8.4, Pest 4.

## Getting started

You need PHP 8.4 (with `intl`, `gd`, `bcmath`, `zip` and `pdo_mysql`), Composer, Node.js and MySQL 8.4.

1. Create two databases: `inventory_management` and, for the tests, `inventory_management_test`.
2. Set up the app. This installs everything, creates `.env`, migrates and builds the assets:

   ```bash
   composer setup
   ```

   If MySQL needs a password, copy `.env.example` to `.env` and set `DB_USERNAME` and `DB_PASSWORD` first.

3. Load the demo data. This **empties the database**:

   ```bash
   php artisan migrate:fresh --seed
   ```

   For an online shop to build against, add the company Demo Shop. This empties nothing and can be repeated. It prints the shop's API token, once:

   ```bash
   php artisan db:seed --class=ShopDemoSeeder
   ```

4. Start it, and the scheduler in a second terminal:

   ```bash
   composer dev
   php artisan schedule:work
   ```

| Address | What | Demo login (password `password`) |
|---|---|---|
| `http://localhost:8000` | Public site | |
| `http://localhost:8000/app` | The app, per company | `owner@example.com`, `cashier@example.com` |
| `http://localhost:8000/admin` | Platform admin | `admin@example.com` |
| `http://localhost:8000/docs/api` | API documentation | |

Email is written to `storage/logs/laravel.log`. The admin panel asks for a second factor the first time.

## Checks

```bash
php artisan test --parallel --processes=4       # all tests, against the test database
vendor/bin/pint --test                          # code style
vendor/bin/phpstan analyse --memory-limit=2G    # static analysis
composer audit && npm audit                     # known vulnerabilities
```

## Commands

| Command | |
|---|---|
| `php artisan app:super-admin` | Make a user a platform admin |
| `php artisan app:sync-permissions` | Apply changes to roles and permissions |
| `php artisan app:unblock-ip <ip>` | Let a blocked address in again |
| `php artisan shop:expire-orders` | Cancel online orders nobody paid for in time (the scheduler runs it every minute) |
| `php artisan app:record-health` | Take one measurement for the system health page |
| `php artisan scribe:generate` | Rebuild the API documentation |

## The online shop

A company runs its shop under **Online shop** in the app: look, banners, pages, coupons, delivery areas and payment methods. Which products are in it is set on the products. The plan must include the API.

The website is another application, which reads everything through `/api/v1/shop` and sends orders back. The contract is in [docs/shop-api](docs/shop-api/README.md), with an example of every answer.

- **Orders** show up under Sales Orders. Staff ship them and set the delivery status there, and customers see it when they track the order.
- **Paying online** uses the company's own SSLCommerz store, entered in the shop settings by the owner or an admin. An order waits 45 minutes for its payment, then is cancelled and its stock released. That needs the scheduler.
- **Money that comes too late** or twice isn't refunded by itself. The order says so: send the money back in SSLCommerz's panel, then press **Money sent back**.
- **Test mode** takes no real money. It is on until you turn it off, and orders paid that way are marked.

## Running the platform

**System health** (`/admin/system-health`) shows CPU, memory, disk, the database, the queue, the scheduler, failed jobs, the latest errors and risky settings. The scheduler takes the measurements every minute and keeps them for 7 days.

**Email alerts** go to every super admin, or to the addresses in `MONITORING_ALERT_EMAILS`:

- You get one when a check has been critical for 5 minutes (CPU, memory or disk above 90%, a stopped queue worker, a queue that is behind) or a job failed, again every 24 hours while it lasts, and one when it is fixed.
- **Test alert email** on the health page shows who gets them and sends a test.
- They come from the server itself, so they can't tell you that the server, the database or the scheduler is down. Point an outside monitor at `/up` for that.

**Blocked addresses** (`/admin/blocked-ips`):

- An admin can block an address or a range. That shuts out everyone using it.
- An address is blocked automatically for an hour after 20 failed sign-ins, 30 invalid API tokens or 5 vulnerability probes within 10 minutes. That shuts out guests only: people who are signed in and valid API tokens keep working, because many shops can share one address.
- The limits and a list of addresses that are never blocked are in `.env` (`IP_BLOCK_*`).

## Deploying

- Set `APP_ENV=production`, `APP_DEBUG=false` and an `https://` `APP_URL`, and use a real mail service.
- **Behind a load balancer or CDN, set `TRUSTED_PROXIES`.** Otherwise every visitor seems to have the same address, and one attacker can get everyone blocked.
- Run `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan optimize` and `php artisan queue:restart` on each release.
- Keep a queue worker running (`php artisan queue:work`), and run `php artisan schedule:run` every minute.
- Back up the database and `storage/app`.
- Stripe sends its webhook to `/billing/stripe/webhook` (`STRIPE_*`). SSLCommerz needs `SSLCOMMERZ_*` and a public address.
- `APP_URL` must be the address the internet reaches. SSLCommerz reports the shops' payments to `/shop/payments/ipn` there.
- With several servers, use shared storage and set `LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK` to a private shared disk.

The rules the code depends on (tenancy, stock, money, permissions, translations) are in [CLAUDE.md](CLAUDE.md).

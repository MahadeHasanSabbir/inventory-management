# Shop API contract, version 1.3

The API between the inventory system (this repo, which implements it) and an online shop (which uses it). `fixtures/` holds an example of every response. The inventory system's tests check its answers against those fixtures, and a shop can be built against them before the API is ready.

**Changing it.** Only the inventory project changes this contract. After 1.0, fields are only ever added. Shops must ignore fields they don't know.

## Basics

- Base URL: `{INVENTORY_URL}/api/v1/shop`. Locally `http://127.0.0.1:8000/api/v1/shop`.
- `Authorization: Bearer <token>`. The token can place orders, so it stays on the shop's server and never reaches a browser.
- Send `Accept: application/json` and `?locale=en` or `?locale=bn` on every request, POSTs included. Texts come back in that language, falling back to English. Cache per locale.
- Token abilities: `shop:read` (all GETs, `quote`, `orders/track`) and `shop:write` (placing and paying orders).
- **Rate limit: 300 requests a minute for the whole shop**, not per visitor. Cache catalog reads. Over it: `429` with `Retry-After`. `quote` and everything under `orders` count apart, another 300, so browsing can't keep others from ordering.
- **The shop limits its visitors**, because the inventory system sees only the shop: placing and paying orders, tracking, quotes with a coupon or phone number, and searches.
- Texts are plain text, to be escaped like any other. Only a page's `html` may be printed as it is.
- Single results are `{"data": {...}}`. Lists are `{"data": [...]}`; `products` and `pages` also have `links` and `meta` (`current_page`, `last_page`, `per_page`, `total`).
- Times are ISO 8601 in UTC. Unknown or empty values are `null`; the key is always there.

### Money

`{"amount": "120.00", "currency": "BDT", "formatted": "BDT 120.00"}`. `amount` is a decimal string: never do float arithmetic with it. `formatted` is a convenience, and a shop may format `amount` itself. The space in `formatted` is a non-breaking one (U+00A0).

**All prices include tax. The inventory system works out every price, discount and total; a shop only displays them and never sends a price.**

### Quantities

Decimal strings with 3 places, e.g. `"2.000"`. Send whole numbers unless the product's `unit.allows_decimal` is true.

### Images

`image` is `null` or:

```json
{"url": "https://…/800.webp", "srcset": "https://…/400.webp 400w, https://…/800.webp 800w, https://…/1200.webp 1200w", "alt": "Black Tea"}
```

Sizes are made by the inventory system, so the shop needs no image processing. `srcset` can be `null` (just uploaded, or a small picture): then use `url`.

### Errors

```json
{"error": {"code": "insufficient", "message": "Not enough Black Tea…", "fields": {"customer.phone": ["…"]}}}
```

`code` is stable; `message` is for people, in the request's language. `fields` comes only with `validation_failed`.

| Status | Codes |
|---|---|
| 400 | `idempotency_key_missing`, `invalid_query` |
| 401 | `unauthenticated` |
| 403 | `missing_ability`, `company_suspended`, `feature_missing`, `read_only`, `ip_blocked`, `limit_reached` (the company's plan takes no more orders this month) |
| 404 | `not_found`, `moved` (with `slug`: the new address, answer the visitor with a 301), `shop_closed` |
| 409 | `idempotency_key_reused` |
| 422 | `validation_failed`, `insufficient`, `not_sellable`, `price_changed` (with `quote`), `coupon_invalid`, `coupon_expired`, `coupon_used_up`, `coupon_minimum_not_met`, `zone_unavailable`, `payment_unavailable`, `already_paid`, `order_expired`, `too_many_orders` |
| 429 | `too_many_requests` |
| 500, 502, 503 | `server_error`, or no JSON at all |

Every endpoint answers `404 shop_closed` while the shop is switched off in the panel.

## Reading

### `GET /` : the shop

`name`, `tagline`, `logo` (image), `colors` (`primary`, `accent`: hex), `contact` (`phone`, `email`, `address`), `social` (`facebook`, `instagram`, `youtube`, `whatsapp`: URL or null), `currency`, `locales`, `default_locale`, `analytics` (`ga4_id`, `meta_pixel_id`), `payment_methods` (some of `cod`, `sslcommerz`), `banners` (`id`, `title`, `text`, `image`, `link`, `button`; those to show now, in order), `delivery_zones` (`id`, `name`, `charge`, `free_from`: money or null), `menu_pages` (`slug`, `title`), `notice` (a line for the top of every page, or null).

`banners[].link` is a path within the shop (`/category/tea`) or an `https://` URL.

### `GET /categories`

Flat list, parents before children: `id`, `parent_id`, `slug`, `name`, `image`, `layout`, `position`, `product_count` (subcategories included). Categories without products are left out.

`layout` says how to show the category's products: `compact` (groceries: small cards, add to cart from the list), `standard` (electronics: specifications matter), `gallery` (fashion: large pictures).

### `GET /products`

Product cards, 24 per page:

`id`, `slug`, `name`, `brand` (`id`, `name`, or null), `category_id`, `image`, `price_from`, `price_to`, `compare_at_from` (the crossed-out price of the cheapest variant, or null), `in_stock`, `is_featured`, `default_variant_id` (what "add to cart" adds; null when the visitor must choose an option), `unit` (`code`, `name`, `allows_decimal`, or null).

| Query | |
|---|---|
| `filter[search]` | Part of the name (any language) or SKU |
| `filter[category]` | Category id or slug; includes its subcategories |
| `filter[brand]` | Brand ids, comma separated |
| `filter[price_min]`, `filter[price_max]` | Tax included |
| `filter[in_stock]`, `filter[featured]`, `filter[on_sale]` | `1` |
| `filter[option][Size]` | Values, comma separated: `filter[option][Size]=M,L` |
| `filter[ids]` | Product ids, comma separated |
| `filter[updated_since]` | ISO 8601 |
| `sort` | `newest` (default), `price`, `-price`, `name` |
| `page`, `per_page` | `per_page` up to 100 |
| `include` | `details`: each card also has `description`, `images`, `variants` and `category_path`, as in `GET /products/{slug}`. For product feeds; leave it out for pages. |

### `GET /products/{slug}`

A card plus `description` (plain text with line breaks, or null), `images` (list), `specifications` (`name`, `value`), `options` (`name`, `values`: in display order), `variants`, `seo` (`title`, `description`), `related` (up to 8 cards), `category_path` (`id`, `slug`, `name`; top first), `updated_at`.

A variant: `id`, `sku`, `barcode`, `options` (`{"Size": "L"}`, `{}` for a simple product), `price`, `compare_at_price`, `in_stock`, `available` (null: not tracked, always available), `max_quantity` (most that one order can take).

Option names and values are not translated.

### `GET /filters?category=`

What the products of a category (id or slug; all products when left out) can be filtered by: `brands` (`id`, `name`, `count`), `price` (`min`, `max`, or null when there are no products), `options` (`name`, `values`).

### `GET /pages?type=post`, `GET /pages/{slug}`

List: `slug`, `type` (`page`, `post`, `landing`), `title`, `excerpt`, `image`, `published_at`, newest first, 24 per page. One page adds `html` (sanitised by the inventory system: no scripts, styles or forms) and `seo`.

## Ordering

### `POST /quote`

Price a cart. Nothing is reserved. Call it for the cart page and again when the zone or coupon changes.

```json
{"items": [{"variant_id": 201, "quantity": "2"}], "zone_id": 1, "coupon": "EID10", "phone": "01711000000"}
```

Only `items` (1 to 100 lines, a variant once) is required.

Answer: `ok` (can be ordered as is), `lines` (`variant_id`, `product_slug`, `name`, `image`, `quantity`, `unit_price`, `line_total`, `ok`, `reason`: null, `not_found`, `not_sellable`, `insufficient` or `quantity_step`; `available`), `subtotal`, `discount`, `delivery` (null until a zone is given), `tax_included`, `total`, `coupon` (null, or `code`, `ok`, `reason`: a `coupon_…` code, `message`).

`total = subtotal − discount + delivery`. Lines that are not `ok` count for nothing. A coupon's smallest order is compared with `subtotal`; an area's `free_from` with `subtotal − discount`. An area the shop doesn't serve answers `422 zone_unavailable`, a wrong `phone` or a quantity over 100 `422 validation_failed`; a coupon that doesn't apply is only reported in `coupon`, and `ok` is false. `line_total` is authoritative: rounding can make it differ from `unit_price × quantity` by a poisha.

### `POST /orders`

Header `Idempotency-Key`: a UUID made when the checkout form is first shown and kept while retrying. The same key and body gives the order already placed (`200`, header `Idempotent-Replayed: true`) instead of a second one (`201`).

```json
{
  "items": [{"variant_id": 201, "quantity": "2"}],
  "zone_id": 1,
  "coupon": "EID10",
  "payment_method": "cod",
  "customer": {"name": "Rahim Uddin", "phone": "01711000000", "email": null},
  "address": {"line": "House 12, Road 5", "area": "Dhanmondi", "city": "Dhaka"},
  "note": null,
  "expected_total": "276.00",
  "source": "web"
}
```

- `phone`: a Bangladeshi mobile number, in any of the usual ways of writing one (`01711000000`, `+880 1711-000000`).
- `expected_total`: the `total.amount` the customer saw. If the total is different by now nothing is ordered: `422 price_changed`, with the new `quote` in the error. Show it and ask again.
- `source`: `web`, or `agent` when an AI agent prepared the cart.
- The stock is reserved at once. If any line is short, nothing is ordered (`insufficient`).
- `sslcommerz` orders wait 45 minutes for the payment, then are cancelled and their stock is released. SSLCommerz takes 10 to 500,000 BDT at a time: outside that, ordering with it answers `payment_unavailable`.
- A `cod` order that nobody packed is cancelled after the days set in the panel (3 unless changed; it can be switched off), and its stock is released.
- A quantity that isn't a whole number, for an item sold only whole, is `validation_failed` on `items.N.quantity`. An item the shop doesn't have is `not_sellable`.
- One phone number can have 5 orders waiting to be shipped, and only 2 `cod` ones until an order of that number was delivered or paid; then `too_many_orders`.
- `customer.name`, `address.area` and `address.city` are one line each (120, 100 and 100 characters); `address.line` is up to 255 and `note` up to 1000.

### The order

`id`, `number`, `placed_at`, `status`, `payment`, `delivery`, `timeline`, `lines` (`name`, `image`, `product_slug`, `quantity`, `unit_price`, `line_total`), `subtotal`, `discount`, `delivery_charge`, `total`, `coupon` (code or null).

- `status`: `awaiting_payment`, `processing`, `delivered`, `returned`, `cancelled`.
- `payment`: `method` (`cod`, `sslcommerz`), `status` (`unpaid`, `pending`, `paid`, `refund_due`, `refunded`), `expires_at` (while awaiting payment, else null).
- `delivery`: `status` (`pending`, `packed`, `shipped`, `delivered`, `returned`), `zone`, `courier`, `tracking_code`, `tracking_url`, `updated_at`.
- `timeline`: `event` (`placed`, `paid`, `packed`, `shipped`, `delivered`, `returned`, `cancelled`), `at`; oldest first.

It never contains the customer's name, phone or address.

### `GET /orders/{id}`

For the confirmation page. The id is guessable, so the shop shows an order only to the browser that placed it (e.g. the id in a signed cookie); everyone else uses tracking.

### `POST /orders/track`

`{"number": "SO-000123", "phone": "01711000000", "visitor": "k3Jx…"}`. `404 not_found` whether the number or the phone is wrong. The shop must limit attempts per visitor.

`visitor` (optional) tells visitors apart: up to 64 letters, digits, `-` and `_`, the same for every request of one visitor. Don't send an IP address; send an HMAC of it (for IPv6, of its /64) under a secret of the shop.

After 10 wrong numbers for one phone number within 10 minutes, a visitor who sent one of them gets `429`, and so does every request without `visitor`. Others can still track, so a stranger can't keep a customer from their order.

### `POST /orders/{id}/payment`

Start (or restart) paying an `sslcommerz` order: `{"return_url": "https://shop.example/checkout/return"}` gives `redirect_url` and `expires_at`. Send the visitor to `redirect_url`.

`return_url` must be on the shop address set in the panel, with a plain path and no query string or `#` (`validation_failed` otherwise). Afterwards the visitor comes back with a normal GET: `{return_url}?order={id}&result=success|failed|cancelled`. **`result` is only a hint for the message.** Read the order; its `payment.status` is the truth. `success` can come with `pending` when SSLCommerz couldn't be asked yet: use `payment/check`. Money that arrives after the order was cancelled gives `failed`, and `payment.status` `refund_due`: tell the visitor the shop will send it back.

An order can be sent to the payment page 10 times, then `payment_unavailable`. This and `payment/check` together: 12 requests a minute per order, then `429`.

### `POST /orders/{id}/payment/check`

No body. Asks SSLCommerz again and gives the order. For the return page while `payment.status` is `pending`: every few seconds, at most 5 times.

## What changes an order

Staff do, in the panel. `packed` can be skipped, and a step set by mistake can be taken back, so `delivery.status` can move back and its `timeline` event disappear. `returned` comes when all goods came back.

## Webhooks

`POST` to the shop's endpoint, JSON: `{"id": "<uuid>", "event": "product.updated", "created_at": "…", "data": {...}}`.

Header `X-Webhook-Signature: t=<unix time>,v1=<hex>`, where `v1` is HMAC-SHA256 of `"<t>.<raw body>"` with the endpoint's secret. Compare in constant time, refuse times more than 5 minutes off, and answer any 2xx within 10 seconds. A delivery can come twice (same `id`) or out of order, so use it to drop cached data rather than as the data itself.

| Event | `data` | Drop from the cache |
|---|---|---|
| `product.updated` | `product.id`, `deleted`, … | product, lists, filters, categories |
| `stock.changed` | `product_id`, `variant_id`, … | product, lists |
| `shop.updated` | `areas`: some of `shop`, `categories`, `pages` | those |
| `order.status_changed` | `order.id`, `previous_status`, … | nothing (orders are never cached) |
| `order.delivery_changed` | `order_id`, `number`, `delivery` | nothing |

Webhooks can be late or lost, so cached data also expires after 5 minutes.

## Fixtures

`fixtures/{en,bn}/` has `shop`, `categories`, `products`, `products/{slug}`, `filters`, `pages`, `pages/{slug}`, `quote`, `quote-problems`, `order-cod`, `order-awaiting-payment`, `order-shipped`, `order-delivered`, `order-cancelled`, `payment-session`. `fixtures/errors/` has one file per error worth handling, and `fixtures/webhooks/` one body per event. Pictures are in `fixtures/images/`; fixture URLs start with `/fixtures/images/`.

## Changelog

- **1.0** (2026-12-24): first version.
- **1.1** (2026-12-24): `GET /products?include=details`.
- **1.1, clarified** (2026-12-24): limits and errors of placing and paying orders, now that they are built. No field changed.
- **1.3** (2026-12-27): the optional `visitor` of `orders/track`, so that wrong numbers from one visitor don't stop others; a phone number without a delivered or paid order can have 2 `cod` orders waiting (`too_many_orders`).
- **1.3, clarified** (2026-12-27): `cod` orders that nobody packs are cancelled after some days. No field changed.
- **1.2** (2026-12-24): the error `too_many_orders`; limits on tracking and paying (`429`); `quote` and `orders` have a rate limit of their own. No field changed.
- **1.0, clarified** (2026-12-24): how `quote` compares coupon minimums and `free_from`, and which of its problems are errors. A line is `not_sellable` when the item was taken off sale, `not_found` when the shop never had it or no longer shows it. No field changed.
- **1.0, fixtures corrected** (2026-12-24): the space in `formatted` is non-breaking, brands in `filters` are sorted by name, as the API answers, and the demo barcodes have valid check digits. No field changed.

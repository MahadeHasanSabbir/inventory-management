<?php

namespace App\Http\Api;

/**
 * Example values for the API docs (Scribe), shared with the demo seeder.
 *
 * The ids are those of the demo data after `php artisan migrate:fresh --seed`,
 * and DemoApiSeeder creates the example customer and places the example order
 * (same body, same Idempotency-Key). So the generated Postman collection runs
 * as is against a freshly seeded database. "Place an order" replays the seeded
 * order (200), and "Cancel an order" cancels it, which works once per seed.
 *
 * Changing the demo seeders can shift these ids: check them with the Postman
 * collection after `migrate:fresh --seed`. Other values in the response
 * examples (prices, stock, totals) are illustrative, not kept in sync.
 *
 * The SHOP_* values belong to another company, Demo Shop, with a token of its
 * own: run ShopDemoSeeder after `migrate:fresh --seed` for them. Unlike the
 * order above, the shop's is first placed by the collection itself.
 *
 * URL parameter examples are given as strings (''.ApiExamples::PRODUCT_ID):
 * Postman ignores a path variable whose value is a number.
 */
final class ApiExamples
{
    /** Beverages */
    public const int CATEGORY_ID = 3;

    /** Demo Foods */
    public const int BRAND_ID = 1;

    /** Black Tea */
    public const int PRODUCT_ID = 2;

    public const int VARIANT_ID = 2;

    public const string VARIANT_SKU = 'TEA-200G';

    public const string OTHER_SKU = 'TEA-400G';

    public const int WAREHOUSE_ID = 1;

    /** The order placed by DemoApiSeeder (after the six demo sales and till orders). */
    public const int ORDER_ID = 7;

    public const string IDEMPOTENCY_KEY = '3f1c2a9e-8b2d-4d61-a9c4-0b9e5f6d7a10';

    /** After the two demo sales customers. */
    public const int CUSTOMER_ID = 3;

    public const array CUSTOMER = [
        'code' => 'SHOP-881',
        'name' => 'Rahim Store',
        'email' => 'rahim@example.com',
        'phone' => '+8801711000000',
        'currency' => 'BDT',
        'is_active' => true,
    ];

    /**
     * The body of "Place an order". Numbers stay numbers (not strings): the
     * idempotency fingerprint compares them as sent in JSON.
     */
    public const array ORDER = [
        'external_ref' => 'WEB-10042',
        'customer_code' => self::CUSTOMER['code'],
        'currency' => 'USD',
        'note' => 'Gift wrap',
        'items' => [[
            'variant_id' => self::VARIANT_ID,
            'quantity' => 2,
            'unit_price' => 0.98,
            'discount_rate' => 0,
        ]],
    ];

    /** Black Tea · 200 g of Demo Shop */
    public const int SHOP_VARIANT_ID = 5;

    public const string SHOP_PRODUCT = 'black-tea';

    public const string SHOP_CATEGORY = 'tea-coffee';

    /** Inside Dhaka */
    public const int SHOP_ZONE_ID = 1;

    public const string SHOP_COUPON = 'EID10';

    /** The shop order the collection places (after Demo Traders' orders). */
    public const int SHOP_ORDER_ID = 8;

    public const string SHOP_ORDER_NUMBER = 'SO-000001';

    public const string SHOP_PHONE = '01711000000';

    public const string SHOP_IDEMPOTENCY_KEY = 'b6a4f0de-52a7-4c0f-9d0c-6f1d2f7a3c11';

    /** What SHOP_VARIANT_ID ×2 costs with the coupon, delivered to the zone. */
    public const string SHOP_TOTAL = '276.00';

    /**
     * ORDER for the given variant: its id is VARIANT_ID only on a fresh database.
     *
     * @return array<string, mixed>
     */
    public static function orderFor(int $variantId): array
    {
        $order = self::ORDER;
        $order['items'][0]['variant_id'] = $variantId;

        return $order;
    }
}

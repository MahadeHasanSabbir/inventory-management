<?php

/*
|--------------------------------------------------------------------------
| Subscription plans
|--------------------------------------------------------------------------
|
| The source of truth for what each plan costs, what it allows and which
| features it unlocks. Prices are PLACEHOLDERS to revise before launch.
|
| prices:   per billing currency (USD through Stripe, BDT through
|           SSLCommerz) and interval, as decimal strings.
| limits:   null means unlimited. monthly_orders counts sales orders created
|           in the company's calendar month.
| features: pos, batch_serial, forecasting, multi_currency, api, webhooks.
|
*/

return [
    // New companies get this plan, free, for trial_days.
    'trial_plan' => 'business',
    'trial_days' => 14,

    // Days after an unpaid period ends before the company becomes read-only.
    'grace_days' => 7,

    // SSLCommerz renewals: the invoice is issued this many days before the period ends.
    'renewal_notice_days' => 7,

    // API requests a token may make per minute, unless its plan sets its own.
    'api_requests_per_minute' => 60,

    'plans' => [
        'starter' => [
            'prices' => [
                'USD' => ['month' => '19', 'year' => '190'],
                'BDT' => ['month' => '1500', 'year' => '15000'],
            ],
            'limits' => [
                'users' => 3,
                'products' => 500,
                'warehouses' => 1,
                'pos_registers' => 1,
                'monthly_orders' => 1000,
            ],
            'features' => ['pos'],
        ],

        'growth' => [
            'prices' => [
                'USD' => ['month' => '49', 'year' => '490'],
                'BDT' => ['month' => '4000', 'year' => '40000'],
            ],
            'limits' => [
                'users' => 10,
                'products' => 5000,
                'warehouses' => 3,
                'pos_registers' => 3,
                'monthly_orders' => 10000,
            ],
            'features' => ['pos', 'batch_serial', 'forecasting', 'multi_currency'],
        ],

        'business' => [
            'prices' => [
                'USD' => ['month' => '99', 'year' => '990'],
                'BDT' => ['month' => '8000', 'year' => '80000'],
            ],
            'limits' => [
                'users' => null,
                'products' => null,
                'warehouses' => 10,
                'pos_registers' => 10,
                'monthly_orders' => null,
            ],
            'features' => ['pos', 'batch_serial', 'forecasting', 'multi_currency', 'api', 'webhooks'],
            'api_requests_per_minute' => 300,
        ],
    ],
];

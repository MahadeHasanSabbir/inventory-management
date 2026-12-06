<?php

return [
    'exchange_rate' => 'Exchange rate',
    'exchange_rates' => 'Exchange rates',

    'fields' => [
        'currency' => 'Currency',
        'rate' => 'Rate',
        'effective_on' => 'Effective from',
        'created_by' => 'Added by',
    ],

    'help' => [
        'rate' => 'How much 1 :currency is worth in :base.',
        'empty' => 'Add a rate for each currency you buy or sell in. Amounts are converted to :base for reports.',
    ],

    'errors' => [
        'missing_rate' => 'No exchange rate for :currency on or before :date. Add one under Settings → Exchange rates.',
        'duplicate_date' => 'This currency already has a rate for that date.',
    ],
];

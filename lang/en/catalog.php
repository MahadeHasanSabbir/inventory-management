<?php

return [
    'product' => 'Product',
    'products' => 'Products',
    'category' => 'Category',
    'categories' => 'Categories',
    'brand' => 'Brand',
    'brands' => 'Brands',
    'unit' => 'Unit',
    'units' => 'Units',
    'tax_rate' => 'Tax rate',
    'tax_rates' => 'Tax rates',
    'top_level' => 'None (top level)',
    'no_tax' => 'No tax',
    'add_variant' => 'Add variant',
    'generate_barcode' => 'Generate an in-store barcode',
    'variant_count' => '{1} :count variant|[2,*] :count variants',

    'sections' => [
        'details' => 'Details',
        'inventory' => 'Inventory',
        'variants' => 'Variants',
    ],

    'fields' => [
        'name' => 'Name',
        'parent_category' => 'Parent category',
        'slug' => 'URL slug',
        'position' => 'Sort order',
        'active' => 'Active',
        'unit_code' => 'Code',
        'allows_decimal' => 'Allows fractions',
        'tax_rate_percent' => 'Rate',
        'description' => 'Description',
        'image' => 'Image',
        'tracking_mode' => 'Tracking',
        'track_stock' => 'Track stock',
        'sku' => 'SKU',
        'barcode' => 'Barcode',
        'price' => 'Selling price',
        'cost' => 'Purchase cost',
        'options' => 'Options',
        'option_name' => 'Option',
        'option_value' => 'Value',
        'reorder_point' => 'Reorder point',
        'safety_stock' => 'Safety stock',
        'lead_time_days' => 'Lead time (days)',
    ],

    'help' => [
        'safety_stock' => 'Extra stock to keep at each warehouse on top of expected sales. Reorder suggestions include it.',
        'slug' => 'Used in shop links. Leave empty to create it from the name.',
        'delete_category' => 'Products in this category are kept without a category, and its sub-categories move to the top level.',
        'unit_code' => 'Short code shown next to quantities, e.g. pcs, kg, box.',
        'allows_decimal' => 'Allow quantities such as 1.5 (for weight or length).',
        'product_active' => 'Inactive products are hidden from sales, the POS and the shop.',
        'track_stock' => 'Turn off for services and other items that have no stock.',
        'variants' => 'Every product has at least one variant. Add more for sizes, colours and similar options.',
        'cost' => 'Default cost for purchase orders. Average cost is worked out from actual receipts.',
        'options' => 'For example Colour = Red, Size = L. Leave empty for a simple product.',
    ],

    'tracking' => [
        'none' => 'Quantity only',
        'batch' => 'Batches and expiry',
        'serial' => 'Serial numbers',
    ],

    'tracking_help' => [
        'none' => 'Units are interchangeable; only the quantity is tracked.',
        'batch' => 'Stock is received in lots with expiry dates and sold first-expiry-first-out.',
        'serial' => 'Every unit has its own serial number, recorded when received and sold.',
    ],

    'validation' => [
        'barcode_characters' => 'A barcode may contain only letters, digits and symbols, without spaces (up to 64).',
        'barcode_check_digit' => 'This barcode\'s check digit is wrong. Please check the number.',
    ],

    'labels' => [
        'title' => 'Barcode labels',
        'print' => 'Print labels',
        'open' => 'Open labels',
        'format' => 'Label size',
        'copies' => 'Copies of each',
        'show_price' => 'Show price',
        'too_many' => 'Too many labels at once. The limit is :max per sheet run.',
        'none' => 'Choose at least one variant.',
        'formats' => [
            'a4-24' => 'A4 sheet, 24 labels (70 × 37 mm)',
            'a4-40' => 'A4 sheet, 40 labels (52.5 × 29.7 mm)',
            'roll-50x25' => 'Thermal roll, 50 × 25 mm',
        ],
    ],
];

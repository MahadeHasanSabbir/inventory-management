<?php

/*
| PDF defaults (mPDF), used by App\Support\Pdf\PdfFactory for invoices,
| purchase orders, receipts and labels. Documents override page size and
| margins as they need.
*/

return [
    'mode' => 'utf-8',
    'format' => 'A4',
    'orientation' => 'P',
    'default_font' => 'dejavusans',
    'default_font_size' => 10,
    'margin_left' => 10,
    'margin_right' => 10,
    'margin_top' => 10,
    'margin_bottom' => 10,
    'margin_header' => 0,
    'margin_footer' => 0,

    // Hind Siliguri for Bangla (SIL Open Font License 1.1, see resources/fonts/OFL.txt).
    // Noto Sans Bengali was tried first, but mPDF cannot read its GPOS tables (lookup type 5, format 3).
    'font_dir' => resource_path('fonts'),
    'font_data' => [
        'hindsiliguri' => [
            'R' => 'HindSiliguri-Regular.ttf',
            'B' => 'HindSiliguri-Bold.ttf',
            'useOTL' => 0xFF,
        ],
    ],

    'temp_dir' => storage_path('app/mpdf'),
];

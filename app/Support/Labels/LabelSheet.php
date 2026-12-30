<?php

namespace App\Support\Labels;

use App\Models\ProductVariant;
use App\Support\Barcodes\Gtin;
use App\Support\Money\MoneyFormatter;
use App\Support\Pdf\PdfFactory;

/**
 * Renders barcode labels for variants as a PDF. Variants without a barcode
 * get their SKU printed as Code 128.
 */
final class LabelSheet
{
    public const int MAX_LABELS = 2000;

    public function __construct(
        private readonly LabelFormat $format,
        private readonly bool $showPrice = true,
    ) {}

    /**
     * @param  iterable<array{0: ProductVariant, 1: int}>  $items  [variant, copies]
     */
    public function render(iterable $items): string
    {
        $labels = [];

        foreach ($items as [$variant, $copies]) {
            $label = $this->label($variant);

            for ($i = 0; $i < $copies; $i++) {
                $labels[] = $label;
            }
        }

        $html = view('pdf.labels', [
            'format' => $this->format,
            'pages' => array_chunk($labels, $this->format->perPage()),
        ])->render();

        $mpdf = PdfFactory::make([
            'format' => $this->format->page(),
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
        ]);

        $mpdf->SetTitle(__('catalog.labels.title'));
        $mpdf->WriteHTML($html);

        return PdfFactory::output($mpdf);
    }

    /**
     * @return array{name: string, options: string|null, code: string, type: string, text: bool, price: string|null}
     */
    private function label(ProductVariant $variant): array
    {
        $code = $variant->barcode ?? $variant->sku;
        $gtin = Gtin::isValid($code) && strlen($code) !== 14;

        return [
            'name' => $variant->product->name,
            'options' => $variant->optionsLabel(),
            'code' => $code,
            'type' => $gtin ? match (strlen($code)) {
                8 => 'EAN8',
                12 => 'UPCA',
                default => 'EAN13',
            } : 'C128B',
            // GTIN symbols print their digits under the bars; Code 128 does not.
            'text' => ! $gtin,
            'price' => $this->showPrice ? MoneyFormatter::format($variant->price) : null,
        ];
    }
}

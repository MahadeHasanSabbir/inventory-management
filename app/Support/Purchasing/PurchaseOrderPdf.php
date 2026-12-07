<?php

namespace App\Support\Purchasing;

use App\Models\Company;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\TaxRate;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use App\Support\Pdf\PdfFactory;
use Illuminate\Support\Facades\Storage;

/**
 * The purchase order as a printable A4 PDF, in the current language.
 */
final class PurchaseOrderPdf
{
    public function render(PurchaseOrder $order, Company $company): string
    {
        $order->loadMissing(['supplier', 'warehouse', 'items.variant.product']);

        $html = view('pdf.purchase-order', [
            'order' => $order,
            'company' => $company,
            'logo' => $this->logoPath($company),
            'lines' => $order->items->map(fn (PurchaseOrderItem $item): array => [
                'name' => $item->variant->displayName(),
                'sku' => $item->variant->sku,
                'quantity' => Quantity::format($item->quantity),
                'unit_cost' => MoneyFormatter::unitAmount($item->unit_cost, $order->currency),
                'tax_rate' => TaxRate::formatRate($item->tax_rate),
                'total' => MoneyFormatter::format($item->lineTotal()),
            ])->all(),
            'subtotal' => MoneyFormatter::format($order->subtotal),
            'tax' => MoneyFormatter::format($order->tax_total),
            'total' => MoneyFormatter::format($order->total),
        ])->render();

        $mpdf = PdfFactory::make();
        $mpdf->SetTitle(__('purchasing.order').' '.$order->number);
        $mpdf->SetAuthor($company->name);
        $mpdf->SetHTMLFooter('<div style="text-align: right; font-size: 8pt; color: #666;">'.e($order->number).' · {PAGENO}/{nbpg}</div>');
        $mpdf->WriteHTML($html);

        return PdfFactory::output($mpdf);
    }

    private function logoPath(Company $company): ?string
    {
        $path = $company->getAttribute('logo_path');

        if (! is_string($path) || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return Storage::disk('public')->path($path);
    }
}

<?php

namespace App\Support\Purchasing;

use App\Models\Company;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\TaxRate;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use App\Support\Pdf\PdfFactory;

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
            'logo' => $company->logoFile(),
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

        return PdfFactory::document($html, __('purchasing.order'), $order->number, $company);
    }
}

<?php

namespace App\Support\Sales;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\SalesOrderItem;
use App\Models\TaxRate;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use App\Support\Pdf\PdfFactory;

/**
 * The invoice as a printable A4 PDF, in the current language: the order's
 * lines and totals, with what was credited, paid and is still due.
 */
final class InvoicePdf
{
    public function render(Invoice $invoice, Company $company): string
    {
        $invoice->loadMissing(['salesOrder.customer', 'salesOrder.delivery', 'salesOrder.items.variant.product']);
        $order = $invoice->salesOrder;

        $html = view('pdf.invoice', [
            'invoice' => $invoice,
            'order' => $order,
            'company' => $company,
            'logo' => $company->logoFile(),
            'hasDiscount' => ! $order->discount_total->isZero(),
            'lines' => $order->items->map(fn (SalesOrderItem $item): array => [
                'name' => $item->variant->displayName(),
                'sku' => $item->variant->sku,
                'quantity' => Quantity::format($item->quantity),
                'unit_price' => MoneyFormatter::unitAmount($item->unit_price, $order->currency),
                'discount' => TaxRate::formatRate($item->discount_rate),
                'tax_rate' => TaxRate::formatRate($item->tax_rate),
                'total' => MoneyFormatter::format($item->lineTotal()),
            ])->all(),
            'totals' => array_filter([
                __('sales.fields.subtotal') => MoneyFormatter::format($order->subtotal),
                __('sales.fields.discount_total') => $order->discount_total->isZero() ? null : '−'.MoneyFormatter::format($order->discount_total),
                __('sales.fields.tax') => MoneyFormatter::format($order->tax_total),
            ]),
            'total' => MoneyFormatter::format($order->total),
            'settlement' => array_filter([
                __('sales.fields.returned_total') => $order->returned_total->isZero() ? null : '−'.MoneyFormatter::format($order->returned_total),
                __('sales.fields.paid_total') => $order->paid_total->isZero() ? null : '−'.MoneyFormatter::format($order->paid_total),
            ]),
            'balance' => MoneyFormatter::format($order->balance()),
        ])->render();

        return PdfFactory::document($html, __('sales.invoice'), $invoice->number, $company);
    }
}

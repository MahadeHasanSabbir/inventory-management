<?php

namespace App\Support\Pos;

use App\Models\Company;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesPayment;
use App\Models\TaxRate;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use App\Support\Pdf\PdfFactory;
use Brick\Math\BigDecimal;

/**
 * The till receipt of a POS sale, sized for 80mm thermal paper: one page as
 * long as the sale. With $print the viewer opens the print dialog.
 */
final class ReceiptPdf
{
    /** Paper width in mm. */
    private const int WIDTH = 80;

    public function render(SalesOrder $order, Company $company, bool $print = false): string
    {
        $order->loadMissing(['customer', 'items.variant.product', 'payments', 'posSession.register', 'posSession.cashier']);
        $register = $order->posSession?->register;

        $lines = $order->items->map(fn (SalesOrderItem $item): array => [
            'name' => $item->variant->displayName(),
            'detail' => Quantity::format($item->quantity).' × '.MoneyFormatter::unitAmount($item->unit_price, $order->currency)
                .(BigDecimal::of($item->discount_rate)->isPositive() ? ' − '.TaxRate::formatRate($item->discount_rate) : ''),
            'total' => MoneyFormatter::format($item->lineTotal()),
        ])->all();

        $payments = $order->payments->map(fn (SalesPayment $payment): array => [
            'method' => $payment->method->getLabel(),
            'amount' => MoneyFormatter::format($payment->amount),
            'tendered' => $payment->tendered === null ? null : MoneyFormatter::format($payment->tendered),
            'change' => ($change = $payment->change()) === null ? null : MoneyFormatter::format($change),
            'reference' => $payment->reference,
        ])->all();

        $footer = $register?->receipt_footer;
        $logo = $company->logoFile();

        $html = view('pdf.receipt', [
            'order' => $order,
            'company' => $company,
            'logo' => $logo,
            'register' => $register?->name,
            'cashier' => $order->posSession?->cashier->name,
            'soldAt' => ($order->fulfilled_at ?? $order->created_at)?->setTimezone($company->timezone)->format('Y-m-d H:i'),
            'lines' => $lines,
            'totals' => array_filter([
                __('sales.fields.subtotal') => MoneyFormatter::format($order->subtotal),
                __('sales.fields.discount_total') => $order->discount_total->isZero() ? null : '−'.MoneyFormatter::format($order->discount_total),
                __('sales.fields.tax') => $order->tax_total->isZero() ? null : MoneyFormatter::format($order->tax_total),
            ]),
            'total' => MoneyFormatter::format($order->total),
            'payments' => $payments,
            'footer' => $footer,
        ])->render();

        $mpdf = PdfFactory::make([
            'format' => [self::WIDTH, $this->height(count($lines), count($payments), $footer, $logo !== null)],
            'default_font_size' => 8,
            'margin_left' => 3,
            'margin_right' => 3,
            'margin_top' => 3,
            'margin_bottom' => 3,
            'margin_header' => 0,
            'margin_footer' => 0,
        ]);
        $mpdf->SetTitle(__('pos.receipt').' '.$order->number);
        $mpdf->SetAuthor($company->name);

        if ($print) {
            $mpdf->SetJS('this.print();');
        }

        $mpdf->WriteHTML($html);

        return PdfFactory::output($mpdf);
    }

    /**
     * Thermal paper is a roll, so the page is cut to fit: a generous
     * estimate of the content's height in mm.
     */
    private function height(int $lines, int $payments, ?string $footer, bool $logo): int
    {
        $footerLines = $footer === null ? 0 : substr_count(wordwrap($footer, 40), "\n") + 1;

        return 95 + ($logo ? 20 : 0) + $lines * 10 + $payments * 12 + $footerLines * 4;
    }
}

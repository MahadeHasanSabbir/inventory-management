<?php

namespace App\Http\Controllers;

use App\Filament\App\Support\Tenant;
use App\Models\SalesOrder;
use App\Support\Pdf\PdfFactory;
use App\Support\Pos\ReceiptPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * GET /app/{company}/pos/receipts/{order}[?print=1]
 *
 * Runs inside the tenant panel, so other companies' sales are simply not found.
 */
final class PosReceiptController
{
    public function __invoke(Request $request, ReceiptPdf $pdf): Response
    {
        // Looked up here, not by route model binding: bindings are substituted
        // before the tenant middleware sets the current company.
        $order = SalesOrder::query()->findOrFail($request->route('order'));

        Gate::authorize('printReceipt', $order);

        return PdfFactory::response($pdf->render($order, Tenant::company(), $request->boolean('print')), $order->number.'.pdf');
    }

    public static function url(SalesOrder $order, bool $print = false): string
    {
        return route('filament.app.pos.receipt', array_filter([
            'tenant' => Tenant::company(),
            'order' => $order->getKey(),
            'print' => $print ? 1 : null,
        ]));
    }
}

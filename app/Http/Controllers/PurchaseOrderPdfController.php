<?php

namespace App\Http\Controllers;

use App\Filament\App\Support\Tenant;
use App\Models\PurchaseOrder;
use App\Support\Purchasing\PurchaseOrderPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * GET /app/{company}/purchase-orders/{id}/pdf[?download=1]
 *
 * Streams the order inline, so phones open it in their viewer. Runs inside
 * the tenant panel, so other companies' orders are simply not found.
 */
final class PurchaseOrderPdfController
{
    public function __invoke(Request $request, PurchaseOrderPdf $pdf): Response
    {
        // Looked up here, not by route model binding: bindings are substituted
        // before the tenant middleware sets the current company.
        $order = PurchaseOrder::query()->findOrFail($request->route('purchaseOrder'));

        Gate::authorize('view', $order);

        $filename = $order->number.'.pdf';
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($pdf->render($order, Tenant::company()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
        ]);
    }

    public static function url(PurchaseOrder $order, bool $download = false): string
    {
        return route('filament.app.purchase-orders.pdf', array_filter([
            'tenant' => Tenant::company(),
            'purchaseOrder' => $order->getKey(),
            'download' => $download ? 1 : null,
        ]));
    }
}

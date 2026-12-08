<?php

namespace App\Http\Controllers;

use App\Filament\App\Support\Tenant;
use App\Models\Invoice;
use App\Support\Pdf\PdfFactory;
use App\Support\Sales\InvoicePdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * GET /app/{company}/invoices/{id}/pdf[?download=1]
 *
 * Runs inside the tenant panel, so other companies' invoices are simply not found.
 */
final class InvoicePdfController
{
    public function __invoke(Request $request, InvoicePdf $pdf): Response
    {
        // Looked up here, not by route model binding: bindings are substituted
        // before the tenant middleware sets the current company.
        $invoice = Invoice::query()->findOrFail($request->route('invoice'));

        Gate::authorize('view', $invoice);

        return PdfFactory::response($pdf->render($invoice, Tenant::company()), $invoice->number.'.pdf', $request->boolean('download'));
    }

    public static function url(Invoice $invoice, bool $download = false): string
    {
        return route('filament.app.invoices.pdf', array_filter([
            'tenant' => Tenant::company(),
            'invoice' => $invoice->getKey(),
            'download' => $download ? 1 : null,
        ]));
    }
}

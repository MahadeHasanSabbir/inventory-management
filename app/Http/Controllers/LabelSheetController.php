<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Labels\LabelFormat;
use App\Support\Labels\LabelSheet;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * GET /app/{company}/labels?format=a4-24&price=1&copies[<variant id>]=<n>
 *
 * Streams a label PDF inline, so phones open it in their viewer. Runs inside
 * the tenant panel, so variants of other companies are simply not found.
 */
final class LabelSheetController
{
    public function __invoke(Request $request): Response
    {
        Gate::authorize('viewAny', Product::class);

        $data = $request->validate([
            'format' => ['required', Rule::enum(LabelFormat::class)],
            'price' => ['boolean'],
            'copies' => ['required', 'array', 'min:1', 'max:500'],
            'copies.*' => ['required', 'integer', 'min:1', 'max:500'],
        ]);

        /** @var array<int, int> $copies */
        $copies = [];

        foreach ($data['copies'] as $id => $count) {
            $copies[(int) $id] = (int) $count;
        }

        abort_if(array_sum($copies) > LabelSheet::MAX_LABELS, 422, __('catalog.labels.too_many', ['max' => LabelSheet::MAX_LABELS]));

        $variants = ProductVariant::query()->with('product')->whereIn('id', array_keys($copies))->get()->keyBy('id');

        abort_if($variants->count() !== count($copies), 404);

        $items = [];

        foreach ($copies as $id => $count) {
            $items[] = [$variants[$id], $count];
        }

        $pdf = (new LabelSheet(LabelFormat::from($data['format']), (bool) ($data['price'] ?? false)))->render($items);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="labels.pdf"',
        ]);
    }

    /**
     * @param  array<int, int>  $copies  variant id => number of labels
     */
    public static function url(Company $company, array $copies, LabelFormat $format, bool $showPrice): string
    {
        return route('filament.app.labels', [
            'tenant' => $company,
            'format' => $format->value,
            'price' => (int) $showPrice,
            'copies' => $copies,
        ]);
    }
}

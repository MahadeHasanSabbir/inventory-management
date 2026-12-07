{{-- Purchase order, rendered by mPDF (App\Support\Purchasing\PurchaseOrderPdf). --}}
@php
    /** @var \App\Models\PurchaseOrder $order */
    /** @var \App\Models\Company $company */
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: dejavusans; font-size: 9pt; color: #222; }
        h1 { font-size: 18pt; margin: 0; }
        .muted { color: #666; }
        .small { font-size: 8pt; }
        table { border-collapse: collapse; width: 100%; }
        .header td { vertical-align: top; }
        .parties td { vertical-align: top; width: 50%; padding: 6pt 0; }
        .label { font-size: 7.5pt; text-transform: uppercase; color: #666; letter-spacing: 0.5pt; }
        .lines th { background: #f1f1f4; font-size: 8pt; text-align: left; padding: 5pt 4pt; border-bottom: 1px solid #ccc; }
        .lines td { padding: 5pt 4pt; border-bottom: 1px solid #e5e5e5; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        .totals td { padding: 3pt 4pt; }
        .grand td { font-weight: bold; font-size: 11pt; border-top: 1px solid #222; }
        .note { margin-top: 14pt; padding: 6pt; background: #f7f7f9; }
    </style>
</head>
<body>
<table class="header">
    <tr>
        <td style="width: 60%;">
            @if ($logo)
                <img src="{{ $logo }}" style="max-height: 18mm; max-width: 60mm;" /><br>
            @endif
            <strong style="font-size: 12pt;">{{ $company->name }}</strong><br>
            @if ($company->getAttribute('address'))
                <span class="small">{!! nl2br(e($company->getAttribute('address'))) !!}</span><br>
            @endif
            <span class="small muted">
                {{ collect([$company->getAttribute('phone'), $company->getAttribute('email')])->filter()->implode(' · ') }}
                @if ($company->getAttribute('tax_number'))
                    <br>{{ __('purchasing.fields.tax_number') }}: {{ $company->getAttribute('tax_number') }}
                @endif
            </span>
        </td>
        <td style="width: 40%; text-align: right;">
            <h1>{{ __('purchasing.pdf.title') }}</h1>
            <div style="font-size: 11pt; margin-top: 2pt;"><strong>{{ $order->number }}</strong></div>
            <div class="small" style="margin-top: 4pt;">
                {{ __('purchasing.fields.ordered_on') }}: {{ $order->ordered_on->translatedFormat('j M Y') }}<br>
                @if ($order->expected_on)
                    {{ __('purchasing.fields.expected_on') }}: {{ $order->expected_on->translatedFormat('j M Y') }}<br>
                @endif
                @if ($order->supplier_reference)
                    {{ __('purchasing.fields.supplier_reference') }}: {{ $order->supplier_reference }}<br>
                @endif
                {{ __('purchasing.fields.status') }}: {{ $order->status->getLabel() }}
            </div>
        </td>
    </tr>
</table>

<table class="parties" style="margin-top: 10pt;">
    <tr>
        <td>
            <div class="label">{{ __('purchasing.supplier') }}</div>
            <strong>{{ $order->supplier->name }}</strong><br>
            @if ($order->supplier->contact_name)
                {{ $order->supplier->contact_name }}<br>
            @endif
            @if ($order->supplier->address)
                <span class="small">{!! nl2br(e($order->supplier->address)) !!}</span><br>
            @endif
            <span class="small muted">{{ collect([$order->supplier->phone, $order->supplier->email])->filter()->implode(' · ') }}</span>
        </td>
        <td>
            <div class="label">{{ __('purchasing.fields.deliver_to') }}</div>
            <strong>{{ $order->warehouse->name }}</strong><br>
            @if ($order->warehouse->address)
                <span class="small">{!! nl2br(e($order->warehouse->address)) !!}</span>
            @endif
        </td>
    </tr>
</table>

<table class="lines" style="margin-top: 8pt;">
    <thead>
        <tr>
            <th style="width: 5%;">#</th>
            <th>{{ __('purchasing.fields.item') }}</th>
            <th class="num">{{ __('purchasing.fields.quantity') }}</th>
            <th class="num">{{ __('purchasing.fields.unit_cost') }}</th>
            <th class="num">{{ __('purchasing.fields.tax_rate') }}</th>
            <th class="num">{{ __('purchasing.fields.line_total') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $line['name'] }}<br><span class="small muted">{{ $line['sku'] }}</span></td>
                <td class="num">{{ $line['quantity'] }}</td>
                <td class="num">{{ $line['unit_cost'] }}</td>
                <td class="num">{{ $line['tax_rate'] }}</td>
                <td class="num">{{ $line['total'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals" style="margin-top: 6pt;">
    <tr><td style="width: 60%;"></td><td>{{ __('purchasing.fields.subtotal') }}</td><td class="num">{{ $subtotal }}</td></tr>
    <tr><td></td><td>{{ __('purchasing.fields.tax') }}</td><td class="num">{{ $tax }}</td></tr>
    <tr class="grand"><td></td><td>{{ __('purchasing.fields.total') }} ({{ $order->currency }})</td><td class="num">{{ $total }}</td></tr>
</table>

@if ($order->note)
    <div class="note">
        <div class="label">{{ __('purchasing.fields.note') }}</div>
        {!! nl2br(e($order->note)) !!}
    </div>
@endif
</body>
</html>

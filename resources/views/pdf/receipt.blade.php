{{--
    80mm till receipt (mPDF). Built by App\Support\Pos\ReceiptPdf.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: dejavusans; font-size: 8pt; color: #000; }
        table { border-collapse: collapse; width: 100%; }
        td { padding: 1pt 0; vertical-align: top; }
        .center { text-align: center; }
        .num { text-align: right; white-space: nowrap; }
        .small { font-size: 7pt; }
        .rule { border-top: 1px dashed #000; margin: 4pt 0; }
        .grand td { font-weight: bold; font-size: 10pt; }
    </style>
</head>
<body>
<div class="center">
    @if ($logo)
        <img src="{{ $logo }}" style="max-height: 16mm; max-width: 50mm;" /><br>
    @endif
    <strong style="font-size: 10pt;">{{ $company->name }}</strong><br>
    @if ($company->getAttribute('address'))
        <span class="small">{!! nl2br(e($company->getAttribute('address'))) !!}</span><br>
    @endif
    @if ($company->getAttribute('phone'))
        <span class="small">{{ $company->getAttribute('phone') }}</span><br>
    @endif
    @if ($company->getAttribute('tax_number'))
        <span class="small">{{ __('purchasing.fields.tax_number') }}: {{ $company->getAttribute('tax_number') }}</span><br>
    @endif
</div>

<div class="rule"></div>
<table class="small">
    <tr><td>{{ __('pos.receipt') }}</td><td class="num"><strong>{{ $order->number }}</strong></td></tr>
    <tr><td>{{ __('pos.fields.date') }}</td><td class="num">{{ $soldAt }}</td></tr>
    @if ($register)
        <tr><td>{{ __('pos.register') }}</td><td class="num">{{ $register }}</td></tr>
    @endif
    @if ($cashier)
        <tr><td>{{ __('pos.fields.cashier') }}</td><td class="num">{{ $cashier }}</td></tr>
    @endif
    @if ($order->customer)
        <tr><td>{{ __('sales.customer') }}</td><td class="num">{{ $order->customer->name }}</td></tr>
    @endif
</table>
<div class="rule"></div>

<table>
    @foreach ($lines as $line)
        <tr><td colspan="2">{{ $line['name'] }}</td></tr>
        <tr>
            <td class="small">&nbsp;&nbsp;{{ $line['detail'] }}</td>
            <td class="num">{{ $line['total'] }}</td>
        </tr>
    @endforeach
</table>

<div class="rule"></div>
<table>
    @foreach ($totals as $label => $amount)
        <tr><td>{{ $label }}</td><td class="num">{{ $amount }}</td></tr>
    @endforeach
    <tr class="grand"><td>{{ __('sales.fields.total') }}</td><td class="num">{{ $total }}</td></tr>
</table>

@if ($payments !== [])
    <div class="rule"></div>
    <table>
        @foreach ($payments as $payment)
            <tr>
                <td>{{ $payment['method'] }}@if ($payment['reference']) <span class="small">({{ $payment['reference'] }})</span>@endif</td>
                <td class="num">{{ $payment['amount'] }}</td>
            </tr>
            @if ($payment['tendered'] !== null)
                <tr class="small"><td>&nbsp;&nbsp;{{ __('pos.fields.tendered') }}</td><td class="num">{{ $payment['tendered'] }}</td></tr>
                <tr class="small"><td>&nbsp;&nbsp;{{ __('pos.fields.change') }}</td><td class="num">{{ $payment['change'] }}</td></tr>
            @endif
        @endforeach
    </table>
@endif

<div class="rule"></div>
<div class="center small">
    @if ($footer)
        {!! nl2br(e($footer)) !!}<br>
    @endif
    {{ __('pos.thank_you') }}
</div>
</body>
</html>

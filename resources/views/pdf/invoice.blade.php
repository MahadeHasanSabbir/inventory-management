{{-- Invoice, rendered by mPDF (App\Support\Sales\InvoicePdf). --}}
@php
    /** @var \App\Models\Invoice $invoice */
    /** @var \App\Models\SalesOrder $order */
@endphp
@extends('pdf.layouts.document')

@section('title', __('sales.pdf.title'))
@section('number', $invoice->number)

@section('details')
    {{ __('sales.fields.issued_on') }}: {{ $invoice->issued_on->translatedFormat('j M Y') }}<br>
    {{ __('sales.fields.due_on') }}: {{ $invoice->due_on->translatedFormat('j M Y') }}<br>
    {{ __('sales.pdf.order') }}: {{ $order->number }}
    @if ($order->customer_reference)
        <br>{{ __('sales.fields.customer_reference') }}: {{ $order->customer_reference }}
    @endif
@endsection

@section('content')
<table class="parties" style="margin-top: 10pt;">
    <tr>
        <td>
            <div class="label">{{ __('sales.pdf.bill_to') }}</div>
            @if ($order->customer)
                <strong>{{ $order->customer->name }}</strong><br>
                @if ($order->customer->contact_name)
                    {{ $order->customer->contact_name }}<br>
                @endif
                @if ($order->customer->address)
                    <span class="small">{!! nl2br(e($order->customer->address)) !!}</span><br>
                @endif
                <span class="small muted">{{ collect([$order->customer->phone, $order->customer->email])->filter()->implode(' · ') }}</span>
                @if ($order->customer->tax_number)
                    <br><span class="small">{{ __('sales.fields.tax_number') }}: {{ $order->customer->tax_number }}</span>
                @endif
            @elseif ($order->delivery)
                <strong>{{ $order->delivery->name }}</strong><br>
                <span class="small">{!! nl2br(e($order->delivery->fullAddress())) !!}</span><br>
                <span class="small muted">{{ collect([$order->delivery->phone, $order->delivery->email])->filter()->implode(' · ') }}</span>
            @else
                <strong>{{ __('sales.walk_in') }}</strong>
            @endif
        </td>
        <td></td>
    </tr>
</table>

<table class="lines" style="margin-top: 8pt;">
    <thead>
        <tr>
            <th style="width: 5%;">#</th>
            <th>{{ __('sales.fields.item') }}</th>
            <th class="num">{{ __('sales.fields.quantity') }}</th>
            <th class="num">{{ __('sales.fields.unit_price') }}</th>
            @if ($hasDiscount)
                <th class="num">{{ __('sales.fields.discount') }}</th>
            @endif
            <th class="num">{{ __('sales.fields.tax_rate') }}</th>
            <th class="num">{{ __('sales.fields.line_total') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>{{ $line['name'] }}<br><span class="small muted">{{ $line['sku'] }}</span></td>
                <td class="num">{{ $line['quantity'] }}</td>
                <td class="num">{{ $line['unit_price'] }}</td>
                @if ($hasDiscount)
                    <td class="num">{{ $line['discount'] }}</td>
                @endif
                <td class="num">{{ $line['tax_rate'] }}</td>
                <td class="num">{{ $line['total'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals" style="margin-top: 6pt;">
    @foreach ($totals as $label => $amount)
        <tr><td style="width: 60%;"></td><td>{{ $label }}</td><td class="num">{{ $amount }}</td></tr>
    @endforeach
    <tr class="grand"><td></td><td>{{ __('sales.fields.total') }} ({{ $order->currency }})</td><td class="num">{{ $total }}</td></tr>
    @foreach ($settlement as $label => $amount)
        <tr><td></td><td>{{ $label }}</td><td class="num">{{ $amount }}</td></tr>
    @endforeach
    @if ($settlement !== [])
        <tr class="grand"><td></td><td>{{ __('sales.fields.balance') }}</td><td class="num">{{ $balance }}</td></tr>
    @endif
</table>

@if ($order->note)
    <div class="note">
        <div class="label">{{ __('sales.fields.note') }}</div>
        {!! nl2br(e($order->note)) !!}
    </div>
@endif

<p class="small muted" style="margin-top: 16pt;">{{ __('sales.pdf.thanks') }}</p>
@endsection

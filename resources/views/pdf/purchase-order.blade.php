{{-- Purchase order, rendered by mPDF (App\Support\Purchasing\PurchaseOrderPdf). --}}
@php
    /** @var \App\Models\PurchaseOrder $order */
@endphp
@extends('pdf.layouts.document')

@section('title', __('purchasing.pdf.title'))
@section('number', $order->number)

@section('details')
    {{ __('purchasing.fields.ordered_on') }}: {{ $order->ordered_on->translatedFormat('j M Y') }}<br>
    @if ($order->expected_on)
        {{ __('purchasing.fields.expected_on') }}: {{ $order->expected_on->translatedFormat('j M Y') }}<br>
    @endif
    @if ($order->supplier_reference)
        {{ __('purchasing.fields.supplier_reference') }}: {{ $order->supplier_reference }}<br>
    @endif
    {{ __('purchasing.fields.status') }}: {{ $order->status->getLabel() }}
@endsection

@section('content')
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
@endsection

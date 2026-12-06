{{-- Barcode label sheet, rendered by mPDF (App\Support\Labels\LabelSheet). --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: dejavusans; font-size: 7pt; }
        .label { text-align: center; overflow: auto; }
        .name { font-weight: bold; font-size: 8pt; }
        .options { font-size: 7pt; color: #444; }
        .code { font-size: 7pt; letter-spacing: 0.5pt; }
        .price { font-weight: bold; font-size: 9pt; }
        barcode { margin: 0; padding: 0; }
    </style>
</head>
<body>
@foreach ($pages as $page)
    @if (! $loop->first)
        <pagebreak />
    @endif
    @foreach ($page as $index => $label)
        @php
            $column = $index % $format->columns();
            $row = intdiv($index, $format->columns());
        @endphp
        <div class="label" style="position: absolute; left: {{ $column * $format->width() }}mm; top: {{ $row * $format->height() }}mm; width: {{ $format->width() - 4 }}mm; height: {{ $format->height() - 4 }}mm; padding: 2mm;">
            <div class="name">{{ \Illuminate\Support\Str::limit($label['name'], 60) }}</div>
            @if ($label['options'])
                <div class="options">{{ $label['options'] }}</div>
            @endif
            <barcode code="{{ $label['code'] }}" type="{{ $label['type'] }}" size="{{ $format->barcodeSize() }}" height="0.5" />
            @if ($label['text'])
                <div class="code">{{ $label['code'] }}</div>
            @endif
            @if ($label['price'])
                <div class="price">{{ $label['price'] }}</div>
            @endif
        </div>
    @endforeach
@endforeach
</body>
</html>

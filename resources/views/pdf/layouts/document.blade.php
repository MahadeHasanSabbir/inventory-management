{{--
    Frame for A4 business documents rendered by mPDF: styles, and a header
    with the company on the left and the document title and details on the right.
    Expects $company (App\Models\Company) and $logo (a file path or null).
--}}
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
            <h1>@yield('title')</h1>
            <div style="font-size: 11pt; margin-top: 2pt;"><strong>@yield('number')</strong></div>
            <div class="small" style="margin-top: 4pt;">@yield('details')</div>
        </td>
    </tr>
</table>

@yield('content')
</body>
</html>

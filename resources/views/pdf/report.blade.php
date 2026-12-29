{{--
    Report of an estimation user or project engineer (landscape), in the same design as the purchase order.
    Needs $report (title, filters, summary and one or more tables, built by ReportService) and $user.
--}}
@php
    $letterheadImage = public_path('images/letterhead.png');
    // Helvetica has no Arabic letters, so text outside its character set is printed in DejaVu Sans
    $fontClass = fn (mixed $value): string => preg_match('/[^\x{0000}-\x{00FF}\x{2013}-\x{2026}]/u', (string) $value) ? 'uni' : '';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { margin: 30px 40px 76px 40px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #121418; line-height: 1.35; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        .uni { font-family: 'DejaVu Sans', sans-serif; }

        /* the shared letterhead image is drawn for portrait pages: its logo and address halves are placed at each side */
        .letterhead { border-bottom: 1.5px solid #111; }
        .letterhead td { padding: 0 0 6px; vertical-align: top; }
        .crop { position: relative; overflow: hidden; height: 100px; }
        .crop img { position: absolute; top: 0; width: 487px; height: 105px; }

        /* address band at the bottom of every page, inside the page margin; the page number is printed under it */
        .page-footer { position: fixed; left: 0; right: 0; bottom: -50px; height: 44px; }

        .header-table { margin: 12px 0; }
        .header-table td { vertical-align: bottom; }
        .header-table h1 { margin: 0; font-size: 20px; line-height: 1.1; color: #941C3C; text-transform: uppercase; }
        .header-table .info { text-align: right; font-size: 11px; color: #555; }
        .header-table .info b { color: #121418; }

        .meta-table { margin-bottom: 14px; background: #fafafa; border: 1px solid #eee; }
        .meta-table td { padding: 9px 12px; vertical-align: top; }
        .meta-table small { display: block; color: #777; text-transform: uppercase; font-size: 9px; margin-bottom: 3px; }
        .meta-table b { font-size: 14px; color: #000; }

        .section-title { margin: 4px 0 6px; font-size: 12px; font-weight: bold; color: #941C3C; text-transform: uppercase; page-break-after: avoid; }
        .items-table { margin-bottom: 14px; }
        .items-table th { background: #F4F5F7; text-align: left; padding: 7px 6px; border-bottom: 2px solid #ddd; font-size: 9.5px; text-transform: uppercase; vertical-align: bottom; }
        .items-table td { padding: 7px 6px; border-bottom: 1px solid #eee; vertical-align: top; font-size: 10.5px; }
        .items-table tr { page-break-inside: avoid; }
        .items-table .num { text-align: right; white-space: nowrap; }
        .items-table .nowrap { white-space: nowrap; }
        .items-table .empty { text-align: center; color: #777; padding: 18px; }
    </style>
</head>
<body>
    {{-- first in the body so dompdf repeats it on every page --}}
    <div class="page-footer">@include('pdf.partials.address-band')</div>

    @if(is_file($letterheadImage))
        <table class="letterhead">
            <tr>
                <td><div class="crop" style="width: 134px;"><img src="{{ $letterheadImage }}" alt="Rich Mount" style="left: 0;"></div></td>
                <td style="width: 251px;"><div class="crop" style="width: 251px;"><img src="{{ $letterheadImage }}" alt="Rich Mount Contracting &amp; Interiors L.L.C" style="left: -236px;"></div></td>
            </tr>
        </table>
    @else
        @include('pdf.partials.letterhead')
    @endif

    <table class="header-table">
        <tr>
            <td><h1>{{ $report['title'] }}</h1></td>
            <td class="info">
                Prepared for: <b class="{{ $fontClass($user->name) }}">{{ $user->name }}</b> &bull; Generated: <b>{{ now()->format('d M Y, h:i A') }}</b>
                @if($report['filters'])<br><span class="{{ $fontClass(implode($report['filters'])) }}">{{ implode(' | ', $report['filters']) }}</span>@endif
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            @foreach($report['summary'] as $label => $value)
                <td style="width: {{ round(100 / count($report['summary']), 2) }}%;"><small>{{ $label }}</small><b>{{ $value }}</b></td>
            @endforeach
        </tr>
    </table>

    @foreach($report['tables'] as $table)
        @if(count($report['tables']) > 1)
            <div class="section-title">{{ $table['title'] }} ({{ count($table['rows']) }})</div>
        @endif
        <table class="items-table">
            <thead>
                <tr>
                    @foreach($table['columns'] as $column)
                        <th class="{{ in_array($column['type'], ['money', 'count'], true) ? 'num' : '' }}">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($table['rows'] as $row)
                    <tr>
                        @foreach($row as $index => $value)
                            @php $type = $table['columns'][$index]['type']; @endphp
                            <td class="{{ ['money' => 'num', 'count' => 'num', 'date' => 'nowrap', 'code' => 'nowrap'][$type] ?? $fontClass($value) }}">{{ match (true) {
                                $value === null => $type === 'code' ? '-' : '',
                                $type === 'money' => number_format($value, 2),
                                $type === 'date' => $value->format('d M Y'),
                                default => $value,
                            } }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td class="empty" colspan="{{ count($table['columns']) }}">No records match this report.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach
</body>
</html>

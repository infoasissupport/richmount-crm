{{--
    Downloaded report (landscape): title on the left, company logo on the right, then the tables; no letterhead or footer.
    Needs $report (title, filters, summary and one or more tables, built by ReportService) and $user.
--}}
@php
    $logo = public_path('images/rich-mount-logo.png');

    // Helvetica has no Arabic letters, so text outside its character set is printed in DejaVu Sans
    $fontClass = fn (mixed $value): string => preg_match('/[^\x{0000}-\x{00FF}\x{2013}-\x{2026}]/u', (string) $value) ? 'uni' : '';

    // the page's label colours [text, background] and icons (public/css/style.css, public/js/icons.js)
    $tones = [
        'green' => ['#1E8E4E', '#E5F5EB'], 'blue' => ['#2B69CF', '#E7EFFC'], 'amber' => ['#B97508', '#FDF1DC'],
        'purple' => ['#6A3EBF', '#EFE9FB'], 'red' => ['#CF3434', '#FCEBEB'], 'pink' => ['#C2305A', '#FCE7EE'],
        'teal' => ['#0B7485', '#D9F2F5'], 'primary' => ['#951A3B', '#FBEEF1'], 'gray' => ['#5D636C', '#EEF0F3'],
    ];
    $tones += ['info' => $tones['blue'], 'success' => $tones['green'], 'warning' => $tones['amber'], 'danger' => $tones['red']];
    $shapes = [
        'arrow-down' => '<path d="M12 5v14M19 12l-7 7-7-7"/>',
        'arrow-up' => '<path d="m5 12 7-7 7 7M12 19V5"/>',
        'receipt' => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8M12 17.5v-11"/>',
        'calendar' => '<rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'credit-card' => '<rect width="20" height="14" x="2" y="5" rx="2"/><path d="M2 10h20"/>',
        'file-text' => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4M10 9H8M16 13H8M16 17H8"/>',
        'wallet' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
    ];
    $icon = fn (string $name, string $color): string => 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="'.$color.'" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'.$shapes[$name].'</svg>');
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] }}</title>
    <style>
        @page { margin: 30px 40px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #121418; line-height: 1.35; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        .uni { font-family: 'DejaVu Sans', sans-serif; }

        .header-table { margin: 0 0 12px; }
        .header-table td { vertical-align: middle; }
        .header-table .logo { width: 150px; text-align: right; }
        .header-table .logo img { height: 92px; margin: -12px -11px -10px 0; } /* the image has empty space around the logo */
        .header-table h1 { margin: 0; font-size: 20px; line-height: 1.1; color: #941C3C; text-transform: uppercase; }
        .header-table .info { margin-top: 7px; font-size: 11px; color: #555; }
        .header-table .info b { color: #121418; }

        .meta-table { margin-bottom: 14px; background: #fafafa; border: 1px solid #eee; }
        .meta-table td { padding: 9px 12px; vertical-align: top; }
        .meta-table small { display: block; color: #777; text-transform: uppercase; font-size: 9px; margin-bottom: 3px; }
        .meta-table b { font-size: 14px; color: #000; }

        .section-title { margin: 4px 0 6px; font-size: 12px; font-weight: bold; color: #941C3C; text-transform: uppercase; page-break-after: avoid; }
        /* same header, lines, labels and amount colours as the tables on the page */
        .items-table { margin-bottom: 14px; border: 1px solid #E6E8EC; }
        .items-table th { background: #F7F8FA; text-align: left; padding: 9px 7px; border-bottom: 1px solid #E6E8EC; font-size: 10.5px; color: #121418; vertical-align: middle; }
        .items-table td { padding: 8px 7px; border-bottom: 1px solid #F0F1F4; vertical-align: middle; font-size: 10.5px; color: #454A53; }
        .items-table tr { page-break-inside: avoid; }
        .items-table .sl { text-align: center; width: 34px; }
        .items-table .nowrap { white-space: nowrap; }
        .items-table .strong { font-weight: bold; color: #121418; }
        .items-table .capital { text-transform: capitalize; }
        .items-table .small { font-size: 9px; font-weight: normal; color: #7A808A; }
        .items-table .cell-icon { width: 10px; height: 10px; margin-right: 5px; vertical-align: middle; }
        /* a table inside the cell keeps the initials and a long name side by side */
        .items-table .person { width: auto; }
        .items-table .person td { padding: 0; border: 0; background: transparent; font-weight: bold; color: #121418; }
        .avatar { width: 22px; height: 22px; line-height: 18px; margin-right: 6px; border-radius: 11px; text-align: center; font-size: 8.5px; font-weight: bold; }
        .pill { display: inline-block; padding: 4px 9px; border-radius: 10px; font-size: 9.5px; font-weight: bold; white-space: nowrap; }
        .pill.square { padding: 4px 8px; border-radius: 5px; }
        .pill.long { white-space: normal; border-radius: 6px; }
        .pill .dot { display: inline-block; width: 5px; height: 5px; margin-right: 5px; border-radius: 3px; vertical-align: middle; }
        /* totals in one line on the right, the last one in a box */
        .totals-table { width: auto; margin: 0 0 14px auto; page-break-inside: avoid; }
        .totals-table td { padding: 0 0 0 22px; text-align: right; vertical-align: middle; white-space: nowrap; }
        .totals-table small { display: block; margin-bottom: 4px; font-size: 9.5px; letter-spacing: .4px; text-transform: uppercase; color: #7A808A; }
        .totals-table b { font-size: 12.5px; }
        .totals-table .closing { padding: 9px 14px; background: #F7F8FA; border: 1px solid #E6E8EC; border-radius: 8px; }
        .totals-table .closing b { font-size: 15px; }
        .items-table .empty { text-align: center; color: #777; padding: 18px; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            <td>
                <h1>{{ $report['title'] }}</h1>
                <div class="info">
                    Prepared for: <b class="{{ $fontClass($user->name) }}">{{ $user->name }}</b> &bull; Generated: <b>{{ now()->format('d M Y, h:i A') }}</b>
                    @if($report['filters'])<br><span class="{{ $fontClass(implode($report['filters'])) }}">{{ implode(' | ', $report['filters']) }}</span>@endif
                </div>
            </td>
            <td class="logo">@if(is_file($logo))<img src="{{ $logo }}" alt="Rich Mount">@endif</td>
        </tr>
    </table>

    @if($report['summary'])
    <table class="meta-table">
        <tr>
            @foreach($report['summary'] as $label => $value)
                <td style="width: {{ round(100 / count($report['summary']), 2) }}%;"><small>{{ $label }}</small><b>{{ $value }}</b></td>
            @endforeach
        </tr>
    </table>
    @endif

    @foreach($report['tables'] as $table)
        @if(count($report['tables']) > 1)
            <div class="section-title">{{ $table['title'] }} ({{ count($table['rows']) }})</div>
        @endif
        <table class="items-table">
            <thead>
                <tr>
                    @foreach($table['columns'] as $column)
                        @continue($column['under'] ?? false)
                        <th class="{{ $column['label'] === 'Sl No' ? 'sl' : '' }}">{{ $column['pdf_label'] ?? $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($table['rows'] as $row)
                    @php $rowColor = $table['row_colors'][$loop->index] ?? null; @endphp
                    <tr @if($rowColor) style="background: {{ $rowColor }};" @endif>
                        @foreach($row as $index => $value)
                            @continue($table['columns'][$index]['under'] ?? false)
                            @php
                                // a column marked "under" is printed as the small second line of the column before it
                                $under = ($table['columns'][$index + 1]['under'] ?? false) ? $row[$index + 1] : null;
                            @endphp
                            @include('pdf.partials.report-cell', ['column' => $table['columns'][$index]])
                        @endforeach
                    </tr>
                @empty
                    <tr><td class="empty" colspan="{{ count(array_filter($table['columns'], fn (array $column): bool => ! ($column['under'] ?? false))) }}">No records match this report.</td></tr>
                @endforelse
            </tbody>
        </table>
        @isset($table['totals'])
        <table class="totals-table">
            <tr>
                @foreach($table['totals'] as $total)
                    @php $totalColor = ['money_in' => $tones['green'][0], 'money_out' => $tones['red'][0]][$total['type']] ?? $tones['primary'][0]; @endphp
                    <td>
                        <div class="{{ $loop->last ? 'closing' : '' }}">
                            <small>{{ $total['label'] }}</small>
                            <b style="color: {{ $totalColor }};">AED {{ number_format($total['value'], 2) }}</b>
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>
        @endisset
    @endforeach
</body>
</html>

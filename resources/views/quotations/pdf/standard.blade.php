@php
    /*
     * Rich Mount quotation (company format, rendered by dompdf) for the three quotation types:
     *  - simple:   subject line, item rows, photos in a "REFERENCE" row under their item (reference format 3);
     *  - multiple: project line, item rows with their photos inside the description (reference format 2);
     *  - section:  project line, red section headings (PRELIMINARIES, SCOPE OF WORK...) with numbering restarting
     *              in each section, Included / description-only rows, section subtotals (reference format 1).
     * All three: letterhead, client / quote details, green total band with the amount in words, Terms and
     * Conditions, Payment Terms, Point of Contact and the burgundy address band at the bottom of the last page.
     * Needs: $quote, $lead, $branch, $items, $outputMode (tax | notax | tech), $quoteType.
     * Optional: $onScreen, for the builder's preview on phones: the same content as a web page instead of a PDF.
     */
    use App\Models\Quotation;
    use App\Support\RichText;

    $onScreen ??= false;
    // hooks for the phone layout (partials.screen-css); the PDF prints without them
    $label = fn (string $text): string => $onScreen ? ' data-label="' . $text . '"' : '';
    $rowClass = fn (string $class): string => $onScreen ? ' class="' . $class . '"' : '';
    $priced = $outputMode !== 'tech';
    $cols = $priced ? 6 : 4;
    $money = fn ($value) => number_format((float) $value, 2);
    $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, '.', ','), '0'), '.');
    $vatPercent = rtrim(rtrim(number_format((float) $quote->vat_rate * 100, 2), '0'), '.');
    $totalDue = $outputMode === 'tax' ? $quote->grand_total : $quote->taxable_amount;

    $client = $quote->client_company ?: $lead?->company_name;
    $project = $quote->project_title ?: $lead?->subject;
    $projectLabel = $quoteType === 'simple' ? 'SUBJECT' : 'PROJECT';

    // photo inside a fixed box without distortion (dompdf has no object-fit)
    $fit = function (string $path, int $maxW, int $maxH) use ($onScreen): ?array {
        $file = storage_path('app/public/' . $path);
        if (! is_file($file)) {
            return null;
        }
        [$w, $h] = @getimagesize($file) ?: [0, 0];
        if (! $w || ! $h) {
            return null;
        }
        $scale = min($maxW / $w, $maxH / $h, 1);

        return ['src' => $onScreen ? asset('storage/' . $path) : $file, 'w' => (int) floor($w * $scale), 'h' => (int) floor($h * $scale)];
    };

    // group rows: each item / note keeps the sub-descriptions that follow it; section rows stay on their own
    $rows = [];
    foreach ($items as $line) {
        if ($line->isSubDesc()) {
            if ($rows && in_array(end($rows)['kind'], ['item', 'note'], true)) {
                $rows[array_key_last($rows)]['subdescs'][] = $line;
            }
            continue;
        }
        $rows[] = ['kind' => $line->isSection() ? 'section' : ($line->isNote() ? 'note' : 'item'), 'line' => $line, 'subdescs' => []];
    }

    // column widths of the items table, in percent: SL. No., Description, Qty, Unit (, Rate, Price)
    $widths = $priced ? [7, 40, 9, 10, 12, 22] : [7, 63, 9, 21];

    // dompdf cannot continue a table row on the next page: a tall one jumps there whole, leaving a gap behind it, and
    // is cut off when it is taller than a page. Rows about this tall (px) print as a block instead, which can continue.
    $tallRow = 200;
    $isTall = function (array $row) use ($quoteType, $fit, $widths, $tallRow): bool {
        if ($row['kind'] === 'section') {
            return false;
        }
        $charsPerLine = $widths[1] * 1.35;
        $height = 0;
        foreach ([$row['line'], ...$row['subdescs']] as $part) {
            foreach (explode("\n", RichText::toPlain($part->description)) as $textLine) {
                $height += 13 * max(1, ceil(mb_strlen($textLine) / $charsPerLine));
            }
        }
        if ($quoteType !== 'simple') {
            foreach ($row['line']->photos ?? [] as $path) {
                $height += ($fit($path, 175, 135)['h'] ?? 0) + 5;
            }
        }

        return $height > $tallRow;
    };
    $tallRows = array_map(fn (array $row) => ! $onScreen && $isTall($row), $rows);

    // rows with nothing in Qty / Unit / Rate / Price (description-only rows, items left blank) join the item above
    // column by column: that item's figure cells span down over them, and they print no figure cells of their own
    $hasNoFigures = fn (array $row) => $row['kind'] === 'note' || ($row['kind'] === 'item' && ! $row['line']->isUnpriced()
        && (float) $row['line']->quantity <= 0 && trim((string) $row['line']->unit) === ''
        && (float) $row['line']->unit_price <= 0 && (float) $row['line']->total_amount <= 0);
    $figureSpan = [];   // row index => how many rows its figure cells cover
    $spannedRows = [];  // row index => true when an item above already covers its figure cells
    $spanOwner = null;
    foreach ($rows as $i => $row) {
        if ($row['kind'] === 'section') {
            $spanOwner = null;
        } elseif ($tallRows[$i]) {
            $spanOwner = null; // printed outside the table, which a span cannot cross
        } elseif ($hasNoFigures($row) && $spanOwner !== null) {
            $figureSpan[$spanOwner]++;
            $spannedRows[$i] = true;
        } elseif ($hasNoFigures($row)) {
            $figureSpan[$i] = 1;
        } else {
            $figureSpan[$i] = 1;
            // a "simple" quotation prints photos in a row of their own under the item, which a span cannot cross
            $spanOwner = ($quoteType === 'simple' && ! empty($row['line']->photos)) ? null : $i;
        }
    }

    // section subtotals (section type, when more than one section has priced items)
    $sectionTotals = [];
    $current = null;
    foreach ($rows as $i => $row) {
        if ($row['kind'] === 'section') {
            $current = $i;
            $sectionTotals[$i] = 0;
        } elseif ($current !== null && $row['kind'] === 'item' && ! $row['line']->isUnpriced()) {
            $sectionTotals[$current] += (float) $row['line']->total_amount;
        }
    }
    $showSectionTotals = $priced && $quoteType === 'section' && count(array_filter($sectionTotals)) > 1;

    // "Label: text" clauses print the label in bold red, like the company's standard terms
    $clauseLines = fn (?string $text) => array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text)), fn ($l) => $l !== ''));
    $clause = function (string $line): string {
        if (preg_match('/^(\d+[.)]?\s*)?([^:]{2,40}):\s+(.+)$/u', $line, $m) && ! preg_match('/https?$/i', $m[2])) {
            return e($m[1]) . '<b class="hl">' . e($m[2]) . ':</b> ' . e($m[3]);
        }

        return e($line);
    };
    $paymentClause = function (string $line, int $index): string {
        $html = preg_replace('/(RICH MOUNT CONTRACTING &amp; INTERIORS L\.L\.C\.?)/', '<b>$1</b>', e($line));
        if ($index === 0 && preg_match('/^(\d+[.)]?\s*)(.+)$/u', $line, $m)) {
            return e($m[1]) . '<b class="hl">' . e($m[2]) . '</b>';
        }

        return $html;
    };
    $terms = $clauseLines($quote->terms_conditions);
    $payment = $clauseLines($quote->payment_terms);
    $hasContact = $quote->poc_name || $quote->poc_position || $quote->poc_phone;
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    @if($onScreen)<meta name="viewport" content="width=device-width, initial-scale=1">@endif

    <title>{{ $quote->quote_number ?: 'DRAFT' }} - Quotation</title>
    <style>
        /* the bottom margin leaves room for the address band when the last page is full (App\Services\PdfService) */
        @page { margin: 26px 44px 20px 44px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #111; line-height: 1.3; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; }

        h1 { text-align: center; font-size: 24px; margin: 12px 0 12px; letter-spacing: 0.5px; }

        .grid td { border: 1px solid #111; padding: 4px 5px; font-size: 10.5px; overflow-wrap: anywhere; }
        .grid .head { background: #f2f2f2; font-weight: bold; }
        .grid .lbl { background: #f2f2f2; font-weight: bold; width: 27%; }
        .grid .lbl-r { background: #f2f2f2; font-weight: bold; width: 21%; }

        .project { border: 1px solid #111; padding: 5px 6px; margin: 10px 0; font-weight: bold; font-size: 10.5px; min-height: 26px; text-transform: uppercase; overflow-wrap: anywhere; }

        .items th { border: 1px solid #111; padding: 6px 4px; font-size: 10.5px; text-align: center; background: #fff; }
        .items td { border: 1px solid #111; padding: 5px 4px; font-size: 10px; }
        .items .no, .items .c { text-align: center; vertical-align: middle; }
        .items .r { text-align: right; vertical-align: middle; font-weight: bold; white-space: nowrap; }
        .items .sec { color: #c00000; font-weight: bold; font-size: 11px; text-transform: uppercase; padding: 6px 4px; }
        .items .sub-t td { background: #f7f7f7; font-weight: bold; text-align: right; }
        .items td.desc { overflow-wrap: anywhere; } /* a long word with no spaces wraps inside the column instead of widening the table off the page */
        .items .desc ul, .items .desc ol { margin: 2px 0 2px 14px; padding: 0; }
        .items .subdesc { margin-top: 4px; }
        .items .ref-label { color: #c00000; font-weight: bold; font-size: 11px; text-align: center; vertical-align: middle; line-height: 1.25; }
        .photo { display: inline-block; margin: 5px 6px 0 0; text-align: center; vertical-align: top; }
        .photo img { border: 1px solid #ccc; }
        .photo small { display: block; font-size: 8.5px; color: #444; font-style: italic; margin-top: 2px; }

        /* a tall item row, printed as a block that can continue on the next page (see $tallRows) */
        .items .cols td { border: none; padding: 0; height: 0; line-height: 0; font-size: 0; }
        .tall { position: relative; border: 1px solid #111; border-top: none; font-size: 10px; }
        .tall .rule { border-right: 1px solid #111; }
        .tall .desc { border-left: 1px solid #111; padding: 5px 4px; overflow-wrap: anywhere; }
        .tall .desc ul, .tall .desc ol { margin: 2px 0 2px 14px; padding: 0; }
        .tall .subdesc { margin-top: 4px; }
        .tall .fig { position: absolute; top: 5px; text-align: center; }
        .tall .fig.r { text-align: right; font-weight: bold; }

        .total td { background: #d5efd9; border: 1px solid #111; padding: 5px 6px; font-weight: bold; font-size: 10.5px; }
        .total .amt { text-align: right; white-space: nowrap; }
        .words td { background: #d5efd9; border: 1px solid #111; padding: 7px 6px; text-align: center; font-weight: bold; font-size: 10.5px; }

        .box { margin-top: 8px; page-break-inside: avoid; }
        /* clause and scope boxes may continue on the next page instead of leaving a gap at the bottom of this one */
        .box.flow { page-break-inside: auto; }
        .box.flow .bh { page-break-after: avoid; }
        .box .bh { background: #dae8fc; border: 1px solid #111; padding: 5px 5px; font-weight: bold; font-size: 10.5px; }
        .box .bb { border: 1px solid #111; border-top: none; padding: 4px 5px; font-size: 10px; }
        .box .bb div { margin: 1.5px 0; }
        .hl { color: #c00000; }
        .poc tr { page-break-inside: avoid; }
        .poc td { border: 1px solid #111; padding: 3px 5px; font-size: 10.5px; }
        .poc .k { font-weight: bold; width: 56%; }

        @if($compact ?? false)
            /* tighter spacing, used when it keeps a little spill-over off a page of its own (App\Services\PdfService) */
            body { line-height: 1.2; }
            h1 { font-size: 21px; margin: 6px 0 8px; }
            .grid td { padding: 3px 5px; }
            .project { margin: 6px 0; padding: 4px 6px; min-height: 0; }
            .items th { padding: 4px 4px; }
            .items td { padding: 3px 4px; }
            .items .sec { padding: 4px 4px; }
            .total td { padding: 3px 6px; }
            .words td { padding: 4px 6px; }
            .box { margin-top: 6px; }
            .box .bh { padding: 3px 5px; }
            .box .bb { padding: 3px 5px; }
            .box .bb div { margin: 0.5px 0; }
            .poc td { padding: 2px 5px; }
        @endif
    </style>
    @includeWhen($onScreen, 'quotations.pdf.partials.screen-css')
</head>
<body>
    @if($onScreen)
        @include('quotations.partials.document-letterhead')
    @else
        @include('pdf.partials.letterhead')
    @endif

    <h1>QUOTATION</h1>

    <table class="grid">
        <tr>
            <td class="head" colspan="2">CLIENT DETAILS:</td>
            <td class="head" colspan="2">QUOTE DETAILS:</td>
        </tr>
        <tr>
            <td class="lbl">Company Name:</td><td>{{ $client ?: '—' }}</td>
            <td class="lbl-r">Date:</td><td>{{ ($quote->quote_date ?? now())->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td class="lbl">Address:</td><td>{{ $quote->client_address ?: '—' }}</td>
            <td class="lbl-r">Quote Number:</td><td>{{ $quote->quote_number ?: 'DRAFT' }}</td>
        </tr>
        <tr>
            <td class="lbl">PR Number:</td><td>{{ $quote->pr_number ?: 'N/A' }}</td>
            <td class="lbl-r">Site Visited By:</td><td>{{ $quote->site_visited_by ? strtoupper($quote->site_visited_by) : '—' }}</td>
        </tr>
    </table>

    <div class="project">{{ $projectLabel }}: {{ $project }}</div>

    <table class="items">
        <tr>
            @foreach(array_slice(['SL. No.', 'Description', 'Qty', 'Unit', 'Rate', 'Price'], 0, $cols) as $column => $heading)
                <th style="width: {{ $widths[$column] }}%;">{{ $heading }}</th>
            @endforeach
        </tr>

        @php $number = 0; @endphp
        @foreach($rows as $index => $row)
            @php $line = $row['line']; @endphp

            @if($row['kind'] === 'section')
                @if($showSectionTotals && $loop->index > 0)
                    @include('quotations.pdf.partials.section-subtotal', ['rows' => $rows, 'sectionTotals' => $sectionTotals, 'before' => $index, 'cols' => $cols, 'money' => $money])
                @endif
                <tr><td class="sec" colspan="{{ $cols }}">{{ $line->description }}</td></tr>
                @php if ($quoteType === 'section') { $number = 0; } @endphp
                @continue
            @endif

            @php
                $number++;
                $photos = collect($line->photos ?? [])->map(fn ($path, $i) => ($img = $fit($path, $quoteType === 'simple' ? 190 : 175, $quoteType === 'simple' ? 150 : 135)) ? $img + ['caption' => $line->photoCaption($i)] : null)->filter();
                $photosInCell = $quoteType !== 'simple';
            @endphp
            @if($tallRows[$index])
                </table>
                @include('quotations.pdf.partials.tall-row')
                <table class="items">
                    <tr class="cols">@foreach($widths as $width)<td style="width: {{ $width }}%;"></td>@endforeach</tr>
            @else
            <tr{!! $rowClass('item') !!}>
                <td class="no">{{ $number }}</td>
                <td class="desc">
                    @include('quotations.pdf.partials.item-description')
                </td>
                @php
                    $span = $figureSpan[$index] ?? 1;
                    $rowspan = $span > 1 ? ' rowspan=' . $span : '';
                @endphp
                @if(isset($spannedRows[$index]))
                    {{-- the item above covers Qty, Unit, Rate and Price for this row --}}
                @elseif($hasNoFigures($row))
                    {{-- nothing to show in Qty, Unit, Rate or Price: one blank cell --}}
                    <td colspan="{{ $cols - 2 }}"{{ $rowspan }}></td>
                @elseif($line->isUnpriced() && $line->hide_pricing)
                    <td class="c" colspan="{{ $cols - 2 }}"{{ $rowspan }}><b>{{ ucfirst($line->pricing) }}</b></td>
                @else
                    <td class="c"{!! $label('Qty') !!}{{ $rowspan }}>{{ (float) $line->quantity > 0 ? $qty($line->quantity) : '' }}</td>
                    <td class="c"{!! $label('Unit') !!}{{ $rowspan }}>{{ $line->unit }}</td>
                    @if($priced)
                        @if($line->isUnpriced())
                            <td class="c"{{ $rowspan }}></td>
                            <td class="c"{!! $label('Price') !!}{{ $rowspan }}><b>{{ ucfirst($line->pricing) }}</b></td>
                        @else
                            <td class="c"{!! $label('Rate') !!}{{ $rowspan }}>{{ (float) $line->unit_price > 0 ? $qty($line->unit_price) : '' }}</td>
                            <td class="r"{!! $label('Price') !!}{{ $rowspan }}>{{ (float) $line->total_amount > 0 ? $money($line->total_amount) : '' }}</td>
                        @endif
                    @endif
                @endif
            </tr>
            @endif

            @if(! $photosInCell && $photos->isNotEmpty())
                <tr{!! $rowClass('ref') !!}>
                    <td class="ref-label">@foreach(str_split('REFERENCE') as $letter){{ $letter }}<br>@endforeach</td>
                    <td colspan="{{ $cols - 1 }}">
                        @foreach($photos as $photo)
                            <span class="photo"><img src="{{ $photo['src'] }}" width="{{ $photo['w'] }}" height="{{ $photo['h'] }}" alt="">@if($photo['caption'])<small>{{ $photo['caption'] }}</small>@endif</span>
                        @endforeach
                    </td>
                </tr>
            @endif
        @endforeach

        @if($showSectionTotals)
            @include('quotations.pdf.partials.section-subtotal', ['rows' => $rows, 'sectionTotals' => $sectionTotals, 'before' => count($rows), 'cols' => $cols, 'money' => $money])
        @endif

        @if($priced)
            @if($outputMode === 'tax')
                <tr class="total"><td colspan="4" class="amt">SUBTOTAL</td><td>AED</td><td class="amt">{{ $money($quote->subtotal) }}</td></tr>
                @if((float) $quote->discount_amount > 0)
                    <tr class="total"><td colspan="4" class="amt">DISCOUNT</td><td>AED</td><td class="amt">- {{ $money($quote->discount_amount) }}</td></tr>
                @endif
                <tr class="total"><td colspan="4" class="amt">VAT {{ $vatPercent }}%</td><td>AED</td><td class="amt">{{ $money($quote->vat_amount) }}</td></tr>
            @elseif((float) $quote->discount_amount > 0)
                <tr class="total"><td colspan="4" class="amt">SUBTOTAL</td><td>AED</td><td class="amt">{{ $money($quote->subtotal) }}</td></tr>
                <tr class="total"><td colspan="4" class="amt">DISCOUNT</td><td>AED</td><td class="amt">- {{ $money($quote->discount_amount) }}</td></tr>
            @endif
            <tr class="total"><td colspan="4" class="amt">TOTAL AMOUNT</td><td>AED</td><td class="amt">{{ $money($totalDue) }}</td></tr>
            <tr class="words"><td colspan="6">{{ Quotation::amountInWords((float) $totalDue) }}</td></tr>
        @endif
    </table>

    @if(trim((string) $quote->technical_description) !== '')
        {{-- a long scope may run onto the next page (.box.flow) --}}
        <div class="box flow">
            <div class="bh">TECHNICAL DESCRIPTION &amp; SCOPE OF WORK:</div>
            <div class="bb" style="line-height: 1.45;">{!! nl2br(e(trim($quote->technical_description))) !!}</div>
        </div>
    @endif

    @if($terms)
        <div class="box flow">
            <div class="bh">TERMS AND CONDITIONS:</div>
            <div class="bb">
                @foreach($terms as $line)<div>{!! $clause($line) !!}</div>@endforeach
            </div>
        </div>
    @endif

    @if($payment)
        <div class="box flow">
            <div class="bh">PAYMENT TERMS:</div>
            <div class="bb">
                @foreach($payment as $i => $line)<div>{!! $paymentClause($line, $i) !!}</div>@endforeach
            </div>
        </div>
    @endif

    @if($hasContact)
        {{-- may continue on the next page between rows, rather than jumping whole and leaving a gap --}}
        <div class="box flow">
            <table class="poc">
                <tr style="page-break-after: avoid;"><td colspan="2" style="background: #dae8fc; font-weight: bold;">POINT OF CONTACT</td></tr>
                <tr><td class="k">Engineer Name:</td><td>{{ $quote->poc_name }}</td></tr>
                <tr><td class="k">Position:</td><td>{{ $quote->poc_position }}</td></tr>
                <tr><td class="k">Contact Number:</td><td>{{ $quote->poc_phone }}</td></tr>
            </table>
        </div>
    @endif

    {{-- end of the content: the address band is drawn at the bottom of the page this lands on (App\Services\PdfService) --}}
    <div id="pdf-end" style="height: 0;"></div>
    @includeWhen($onScreen, 'quotations.partials.document-footer')
</body>
</html>

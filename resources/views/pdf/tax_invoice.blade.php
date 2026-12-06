@php
    /*
     * Tax Invoice (UAE FTA), rendered by dompdf.
     * Layout follows the company's Zoho-style invoice: letterhead, invoice meta,
     * Bill To, line items with per-line VAT, totals + bank details, tax summary.
     */
    $logo = public_path('images/rich-mount-logo.png');
    $vatRate = (float) $invoice->vat_rate;
    $vatPercent = $vatRate * 100;
    $money = fn ($value) => number_format((float) $value, 2);
    $termsDays = $invoice->invoice_date && $invoice->due_date
        ? (int) $invoice->invoice_date->diffInDays($invoice->due_date)
        : null;
    $quoteNumber = $invoice->quotation?->quote_number ?? $project?->quotation?->quote_number;
    $projectName = trim(($project->project_number ?? '') . ' - ' . ($project->name ?? ''), ' -');
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_number }} - Tax Invoice</title>
    <style>
        @page { margin: 28px 34px 50px 34px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #222; line-height: 1.35; margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; }

        #page-foot { position: fixed; bottom: -32px; left: 0; right: 0; text-align: center; font-size: 8.5px; color: #777; }

        .sheet { border: 1px solid #a9a9a9; }
        .section { border-bottom: 1px solid #a9a9a9; }

        .head td { padding: 12px 10px; }
        .head .logo { width: 30%; text-align: center; }
        .head .logo img { width: 150px; }
        .head .company { width: 38%; font-size: 9.5px; color: #333; }
        .head .company strong { display: block; font-size: 13px; color: #111; line-height: 1.15; margin-bottom: 3px; }
        .head .title { width: 32%; text-align: right; vertical-align: middle; }
        .head .title h1 { margin: 0 0 14px; font-size: 24px; font-weight: normal; color: #111; letter-spacing: 0.3px; }
        .head .title span { font-size: 9.5px; color: #555; }

        .meta > tbody > tr > td { width: 50%; padding: 8px 10px; }
        .meta .divider { border-left: 1px solid #a9a9a9; }
        .kv td { padding: 1px 0; font-size: 9.5px; }
        .kv .k { width: 46%; color: #444; }
        .kv .v { font-weight: bold; color: #111; }

        .band { background: #f0f0f0; padding: 4px 8px; font-weight: bold; font-size: 9.5px; border-bottom: 1px solid #a9a9a9; }
        .bill-to { padding: 6px 8px 8px; font-size: 9.5px; }
        .bill-to strong { font-size: 11px; color: #111; }

        .items th { background: #f0f0f0; font-size: 9.5px; padding: 4px 6px; border-bottom: 1px solid #a9a9a9; border-right: 1px solid #a9a9a9; text-align: left; }
        .items td { padding: 4px 6px; font-size: 9.5px; border-right: 1px solid #a9a9a9; border-bottom: 1px solid #a9a9a9; }
        .items th:last-child, .items td:last-child { border-right: none; }
        .items .num { text-align: right; white-space: nowrap; }
        .items .idx { text-align: center; }
        .spacer { height: 70px; }

        .summary > tbody > tr > td { padding: 10px; }
        .summary .left { width: 50%; border-right: 1px solid #a9a9a9; }
        .words { font-weight: bold; font-style: italic; font-size: 10px; margin: 2px 0 14px; }
        .bank b { display: block; font-size: 10px; margin-bottom: 2px; }
        .bank td { padding: 0; font-size: 9.5px; }
        .bank .k { width: 112px; }
        .totals td { padding: 3px 0; font-size: 9.5px; text-align: right; }
        .totals .label { width: 62%; padding-right: 18px; }
        .totals .strong td { font-weight: bold; font-size: 10px; }
        .totals .due td { font-weight: bold; font-size: 11.5px; }

        .notes { padding: 8px 10px; font-size: 9px; color: #444; }
        .tax-title { padding: 34px 8px 6px; font-size: 12px; color: #333; }
        .tax-summary th, .tax-summary td { padding: 6px 8px; font-size: 9.5px; border-top: 1px solid #a9a9a9; border-right: 1px solid #a9a9a9; }
        .tax-summary th { background: #f0f0f0; font-weight: normal; text-align: center; }
        .tax-summary th:first-child { text-align: left; }
        .tax-summary th:last-child, .tax-summary td:last-child { border-right: none; }
        .tax-summary .num { text-align: right; }
        .tax-summary .total td { font-weight: bold; border-bottom: 1px solid #a9a9a9; }
        .filler { height: 300px; }
    </style>
</head>
<body>
    <div id="page-foot">THIS IS A COMPUTER-GENERATED DOCUMENT AND BEARS NO SIGNATURE</div>

    <div class="sheet">
        {{-- Letterhead --}}
        <table class="head section">
            <tr>
                <td class="logo">
                    @if(is_file($logo))<img src="{{ $logo }}" alt="Rich Mount">@else<strong>RICH MOUNT</strong>@endif
                </td>
                <td class="company">
                    <strong>RICH MOUNT CONTRACTING &amp; INTERIORS L.L.C</strong>
                    AL WASL BUILDING, OFFICE NO. 05,<br>
                    WAREHOUSE STREET 47, ROAD 34B,<br>
                    RAS AL KHOR INDUSTRIAL AREA 2 - 97921<br>
                    Dubai U.A.E<br>
                    TRN 100448941300003
                </td>
                <td class="title">
                    <h1>TAX INVOICE</h1>
                    <span>Invoice# <b style="color:#111;">{{ $invoice->invoice_number }}</b></span>
                </td>
            </tr>
        </table>

        {{-- Invoice meta --}}
        <table class="meta section">
            <tr>
                <td>
                    <table class="kv">
                        <tr><td class="k">Invoice Date</td><td class="v">: {{ $invoice->invoice_date?->format('d M Y') }}</td></tr>
                        @if($termsDays !== null)
                            <tr><td class="k">Terms</td><td class="v">: Net {{ $termsDays }}</td></tr>
                        @endif
                        <tr><td class="k">Due Date</td><td class="v">: {{ $invoice->due_date?->format('d M Y') }}</td></tr>
                        @if($invoice->client_po_number)
                            <tr><td class="k">P.O Number</td><td class="v">: {{ $invoice->client_po_number }}</td></tr>
                        @endif
                    </table>
                </td>
                <td class="divider">
                    <table class="kv">
                        @if($projectName)
                            <tr><td class="k" style="width:38%;">Project Name</td><td class="v">: {{ $projectName }}</td></tr>
                        @endif
                        @if($quoteNumber)
                            <tr><td class="k" style="width:38%;">Quote Number</td><td class="v">: {{ $quoteNumber }}</td></tr>
                        @endif
                    </table>
                </td>
            </tr>
        </table>

        {{-- Bill To --}}
        <div class="band">Bill To</div>
        <div class="bill-to section">
            <strong>{{ $invoice->client_name }}</strong><br>
            @if($invoice->client_address)
                {!! nl2br(e($invoice->client_address)) !!}<br>
            @else
                U.A.E<br>
            @endif
            @if($invoice->client_trn)
                TRN {{ $invoice->client_trn }}
            @endif
        </div>

        {{-- Line items --}}
        <table class="items">
            <thead>
                <tr>
                    <th class="idx" style="width:4%;">#</th>
                    <th style="width:40%;">Item &amp; Description</th>
                    <th class="num" style="width:10%;">Qty</th>
                    <th class="num" style="width:12%;">Rate</th>
                    <th class="num" style="width:10%;">Tax %</th>
                    <th class="num" style="width:11%;">Tax</th>
                    <th class="num" style="width:13%;">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($items as $idx => $it)
                    <tr>
                        <td class="idx">{{ $idx + 1 }}</td>
                        <td>{!! nl2br(e($it->description)) !!}</td>
                        <td class="num">{{ $money($it->quantity) }}@if($it->unit)<br><span style="color:#666;">{{ $it->unit }}</span>@endif</td>
                        <td class="num">{{ $money($it->unit_price) }}</td>
                        <td class="num">{{ $money($vatPercent) }}</td>
                        <td class="num">{{ $money(round((float) $it->total_amount * $vatRate, 2)) }}</td>
                        <td class="num">{{ $money($it->total_amount) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="spacer section"></div>

        {{-- Amount in words, bank details and totals --}}
        <table class="summary section">
            <tr>
                <td class="left">
                    Total In Words
                    <div class="words">{{ \App\Models\Quotation::amountInWords((float) $invoice->grand_total) }}</div>

                    <div class="bank">
                        <b>Company's Bank Details</b>
                        <table>
                            <tr><td class="k">Bank Name</td><td>: ADCB Bank Current Account</td></tr>
                            <tr><td class="k">A/c No.</td><td>: 13872566820001</td></tr>
                            <tr><td class="k">IBAN</td><td>: AE930030013872566820001</td></tr>
                            <tr><td class="k">Branch &amp; SWIFT Code</td><td>: AL BUSTAN CENTER &amp; ADCBAEAA</td></tr>
                        </table>
                    </div>
                </td>
                <td>
                    <table class="totals">
                        @if((float) $invoice->discount_amount > 0)
                            <tr><td class="label">Sub Total</td><td>{{ $money($invoice->subtotal) }}</td></tr>
                            <tr><td class="label">Discount</td><td>(-) {{ $money($invoice->discount_amount) }}</td></tr>
                        @endif
                        <tr><td class="label">Total Taxable Amount</td><td>{{ $money($invoice->taxable_amount) }}</td></tr>
                        <tr><td class="label">Standard Rate ({{ rtrim(rtrim(number_format($vatPercent, 2), '0'), '.') }}%)</td><td>{{ $money($invoice->vat_amount) }}</td></tr>
                        <tr class="strong"><td class="label">Total Amount</td><td>AED {{ $money($invoice->grand_total) }}</td></tr>
                        @if((float) $invoice->paid_amount > 0)
                            <tr><td class="label">Payment Made</td><td style="color:#b00020;">(-) {{ $money($invoice->paid_amount) }}</td></tr>
                        @endif
                        <tr class="due"><td class="label">Balance Due</td><td>AED {{ $money($invoice->balance_due) }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>

        @if($invoice->payment_terms)
            <div class="notes section"><b>Terms &amp; Conditions:</b> {{ $invoice->payment_terms }}</div>
        @endif

        {{-- Tax summary --}}
        <div class="tax-title">Tax Summary</div>
        <table class="tax-summary">
            <tr>
                <th style="width:40%;">Tax Details</th>
                <th style="width:22%;">Taxable Amount (AED)</th>
                <th style="width:17%;">Tax Amount (AED)</th>
                <th style="width:21%;">Total Amount (AED)</th>
            </tr>
            <tr>
                <td>Standard Rate ({{ rtrim(rtrim(number_format($vatPercent, 2), '0'), '.') }}%)</td>
                <td class="num">{{ $money($invoice->taxable_amount) }}</td>
                <td class="num">{{ $money($invoice->vat_amount) }}</td>
                <td class="num">{{ $money($invoice->grand_total) }}</td>
            </tr>
            <tr class="total">
                <td>Total</td>
                <td class="num">AED {{ $money($invoice->taxable_amount) }}</td>
                <td class="num">AED {{ $money($invoice->vat_amount) }}</td>
                <td class="num">AED {{ $money($invoice->grand_total) }}</td>
            </tr>
        </table>
        <div class="filler"></div>
    </div>
</body>
</html>

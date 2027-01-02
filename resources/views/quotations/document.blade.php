{{--
    Standalone quotation document (same design as the builder's on-screen preview), built from the saved quotation.
    Shown inside the lead page's preview popup; $mode is tax | notax | tech.
--}}
@php
    $priced = $mode !== 'tech';
    $lead = $quote->lead;
    $engineer = $lead?->assignedEngineer;
    $engineerName = strtoupper($engineer?->name ?? '—');
    $vatPct = round((float) $quote->vat_rate * 100);
    $discount = (float) $quote->discount_amount;
    $total = $mode === 'tax' ? (float) $quote->grand_total : (float) $quote->taxable_amount;
    $money = fn ($v) => number_format((float) $v, 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $quote->quote_number ?: 'DRAFT' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    @include('quotations.partials.document-css')
    <style>
        html, body { margin: 0; background: #F7F8FA; }
        body { padding: 16px; }
        .qdoc { box-shadow: 0 1px 3px rgba(16, 24, 40, .08); border: 1px solid #E2E8F0; border-radius: 4px; }
        /* phones, on screen only: the A4 tables reflow into readable blocks. Print and the PDF keep the A4 layout */
        @media screen and (max-width: 600px) {
            html, body { background: #fff; }
            body { padding: 0; }
            .qdoc { max-width: none; padding: 14px 14px 18px; border: 0; border-radius: 0; box-shadow: none; font-size: 13px; }
            .qd-title { margin: 14px 0 12px; font-size: 17px; }

            /* client details, then quote details: one label / value pair per line */
            .qd-info { display: block; }
            .qd-info tbody { display: grid; grid-template-columns: 118px minmax(0, 1fr); border: 1px solid #D9DDE3; border-radius: 5px; overflow: hidden; }
            .qd-info tr { display: contents; }
            .qd-info th, .qd-info td { width: auto; padding: 8px 10px; border: 0; border-top: 1px solid #E8EBEF; font-size: 13px; line-height: 1.35; }
            .qd-info th { grid-column: 1 / -1; font-size: 11.5px; letter-spacing: .3px; }
            .qd-info th:first-child { order: 0; border-top: 0; }
            .qd-info td:nth-child(-n+2) { order: 1; }
            .qd-info th:last-child { order: 2; }
            .qd-info td:nth-child(n+3) { order: 3; }
            .qd-info td.k { color: #5B6472; font-size: 12.5px; font-weight: 600; }

            .qd-proj { margin: 12px 0; padding: 10px; border-color: #D9DDE3; border-radius: 5px; font-size: 13px; line-height: 1.4; }

            /* line items: number and description, with quantity, unit, rate and price underneath */
            .qd-items, .qd-items tbody { display: block; }
            .qd-items thead { display: none; }
            .qd-items tbody { border: 1px solid #D9DDE3; border-radius: 5px; overflow: hidden; }
            .qd-items tr, .qd-items td { display: block; }
            .qd-items td, .qd-items td.d { width: auto; padding: 0; border: 0; font-size: 13px; line-height: 1.45; }
            .qd-items tr { padding: 10px; }
            .qd-items tr + tr { border-top: 1px solid #D9DDE3; }
            .qd-items tr.sect { background: #FAFAFB; }
            .qd-items tr.sect td { padding: 0; background: none; }
            .qd-items tr.item { display: flex; flex-wrap: wrap; gap: 8px 6px; }
            .qd-items tr.item > td:first-child { flex: 0 0 22px; font-weight: 700; text-align: left; }
            .qd-items tr.item > td.d { flex: 1 1 calc(100% - 28px); min-width: 0; }
            .qd-items td[data-label] { flex: 1 1 auto; text-align: left; white-space: nowrap; font-weight: 600; }
            .qd-items td[data-label]:empty { display: none; }
            .qd-items td[data-label]::before { content: attr(data-label); display: block; color: #5B6472; font-size: 11px; font-weight: 500; }
            .qd-items td[data-label="Qty"] { margin-left: 28px; }
            .qd-items td[data-label="Price"] { text-align: right; font-weight: 700; }
            .qd-items tr.sub { padding-top: 0; padding-left: 38px; border-top: 0; }
            .qd-photos img { width: 84px; height: 64px; }

            /* totals */
            .qd-items :is(.sum, .grand) { display: flex; gap: 6px; }
            .qd-items :is(.sum, .grand) td { background: none; white-space: nowrap; }
            .qd-items :is(.sum, .grand) td:first-child { flex: 1; text-align: left !important; white-space: normal; }
            .qd-items :is(.sum, .words) { background: #DDF3E3; }
            .qd-items .grand { background: #C9EDD3; }
            .qd-items .grand td { font-size: 14px; }
            .qd-items .words td { background: none; font-size: 12px; }

            .qd-box { margin-top: 12px; }
            .qd-box th, .qd-box td { padding: 8px 10px; border-color: #D9DDE3; font-size: 12.5px; overflow-wrap: anywhere; }
            .qd-box td.k { width: 118px; color: #5B6472; font-weight: 600; }
            .qd-foot { margin-top: 18px; padding: 8px 12px; border-radius: 5px; }
        }
        @media print {
            html, body { background: #fff; padding: 0; }
            .qdoc { box-shadow: none; border: 0; max-width: none; }
        }
    </style>
</head>
<body>
<div class="qdoc">
    @include('quotations.partials.document-letterhead')


    <div class="qd-title">{{ $mode === 'tech' ? 'TECHNICAL QUOTATION' : 'QUOTATION' }}</div>

    <table class="qd-info">
        <tr><th colspan="2">CLIENT DETAILS:</th><th colspan="2">QUOTE DETAILS:</th></tr>
        <tr><td class="k">Company / Client:</td><td>{{ $lead?->company_name ?: ($lead?->customer_name ?: '—') }}</td><td class="k">Date:</td><td>{{ $quote->quote_date?->format('d M Y') }}</td></tr>
        <tr><td class="k">Contact Person:</td><td>{{ $lead?->contact_person ?: ($lead?->customer_name ?: '—') }}</td><td class="k">Quote Number:</td><td>{{ $quote->quote_number ?: 'DRAFT' }}</td></tr>
        <tr><td class="k">Phone / Email:</td><td>{{ $lead?->phone ? $lead->phone . ($lead->email ? ' • ' . $lead->email : '') : ($lead?->email ?: '—') }}</td><td class="k">Validity:</td><td>{{ $quote->validity_days ?? 30 }} Days</td></tr>
        <tr><td class="k">PR / RFQ Number:</td><td>{{ $lead?->rfq_number ?: 'N/A' }}</td><td class="k">Site Visited By:</td><td>{{ $engineerName }}</td></tr>
    </table>

    <div class="qd-proj">PROJECT: {{ $lead?->subject }}</div>

    <table class="qd-items">
        <thead>
            <tr>
                <th>Sl. No.</th>
                <th>Description</th>
                <th>Qty</th>
                <th>Unit</th>
                @if($priced)
                    <th>Rate</th>
                    <th>Price</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @php $itemNo = 0; @endphp
            @forelse($quote->lineItems as $item)
                @if($item->isSection())
                    {{-- section heading (e.g. PRELIMINARIES) across the table; items keep counting 1, 2, 3… --}}
                    <tr class="sect"><td colspan="{{ $priced ? 6 : 4 }}">{{ $item->description }}</td></tr>
                    @continue
                @endif
                @if($item->isSubDesc())
                    @continue
                @endif
                @php $itemNo++; @endphp
                @php
                    $subdescs = $quote->lineItems->slice($loop->index + 1)->takeWhile(fn ($next) => $next->isSubDesc());
                    $groupRowspan = 1 + $subdescs->count();
                @endphp
                <tr class="item">
                    <td class="c" rowspan="{{ $groupRowspan }}" style="vertical-align: middle;">{{ $itemNo }}</td>
                    <td class="d">
                        {!! \App\Support\RichText::toHtml($item->description) ?: e('Item ' . $itemNo) !!}
                        @if(!empty($item->photos))
                            <div class="qd-photos">
                                @foreach($item->photos as $n => $photo)
                                    <img src="{{ asset('storage/' . $photo) }}" alt="Item {{ $itemNo }} image {{ $n + 1 }}">
                                @endforeach
                            </div>
                        @endif
                    </td>
                    <td class="c" rowspan="{{ $groupRowspan }}" data-label="Qty" style="vertical-align: middle;">{{ (float) $item->quantity > 0 ? (float) $item->quantity : '' }}</td>
                    <td class="c" rowspan="{{ $groupRowspan }}" data-label="Unit" style="vertical-align: middle;">{{ $item->unit }}</td>
                    @if($priced)
                        <td class="c" rowspan="{{ $groupRowspan }}" data-label="Rate" style="vertical-align: middle;">{{ $money($item->unit_price) }}</td>
                        <td class="r" rowspan="{{ $groupRowspan }}" data-label="Price" style="vertical-align: middle;">{{ $money($item->total_amount) }}</td>
                    @endif
                </tr>
                @foreach($subdescs as $subdesc)
                    <tr class="sub"><td class="d">{!! \App\Support\RichText::toHtml($subdesc->description) !!}</td></tr>
                @endforeach
            @empty
                <tr><td colspan="{{ $priced ? 6 : 4 }}" class="c" style="padding: 16px;">No line items added yet.</td></tr>
            @endforelse

            @if($priced)
                @if($discount > 0 || $mode === 'tax')
                    <tr class="sum"><td colspan="4" style="text-align:right">SUB TOTAL</td><td class="c">AED</td><td class="r">{{ $money($quote->subtotal) }}</td></tr>
                @endif
                @if($discount > 0)
                    <tr class="sum"><td colspan="4" style="text-align:right">DISCOUNT</td><td class="c">AED</td><td class="r">− {{ $money($discount) }}</td></tr>
                @endif
                @if($mode === 'tax')
                    <tr class="sum"><td colspan="4" style="text-align:right">VAT {{ $vatPct }}%</td><td class="c">AED</td><td class="r">{{ $money($quote->vat_amount) }}</td></tr>
                @endif
                <tr class="grand"><td colspan="4" style="text-align:right">{{ $mode === 'tax' ? 'TOTAL AMOUNT (INCL. VAT)' : 'TOTAL AMOUNT' }}</td><td class="c">AED</td><td class="r">{{ $money($total) }}</td></tr>
                <tr class="words"><td colspan="6">{{ \App\Models\Quotation::amountInWords($total) }}</td></tr>
            @endif
        </tbody>
    </table>

    @if($quote->technical_description)
        <table class="qd-box">
            <tr><th>TECHNICAL DESCRIPTION &amp; SCOPE OF WORK:</th></tr>
            <tr><td><p style="white-space: pre-line; margin: 0; line-height: 1.6;">{{ $quote->technical_description }}</p></td></tr>
        </table>
    @endif

    @if($quote->terms_conditions)
        <table class="qd-box">
            <tr><th>TERMS AND CONDITIONS:</th></tr>
            <tr><td><p style="white-space: pre-line; margin: 0; line-height: 1.6;">{{ $quote->terms_conditions }}</p></td></tr>
        </table>
    @endif

    @if($priced)
        <table class="qd-box">
            <tr><th>PAYMENT TERMS:</th></tr>
            <tr>
                <td>
                    <p><span class="red">1. 50% Advance against security cheque and balance after completion of work.</span>
2. All invoices will be charged {{ $vatPct }}% VAT as per UAE law.
3. Payment Cheque or Bank Payee to: <b>RICH MOUNT CONTRACTING &amp; INTERIORS L.L.C.</b></p>
                </td>
            </tr>
        </table>
    @endif

    <table class="qd-box">
        <tr><th colspan="2">POINT OF CONTACT</th></tr>
        <tr><td class="k">Engineer Name:</td><td>{{ $engineer?->name ?? '—' }}</td></tr>
        <tr><td class="k">Position:</td><td>Project Engineer</td></tr>
        <tr><td class="k">Email:</td><td>{{ $engineer?->email ?? '—' }}</td></tr>
    </table>

    @include('quotations.partials.document-footer')
</div>
</body>
</html>

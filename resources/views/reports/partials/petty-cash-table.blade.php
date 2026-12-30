{{--
    Petty cash table, the same for every user and in the PDF download.
    Needs $history (paginated ledger rows), $sortKey, $sortPage and $emptyText.
    Optional: $sortAnchor, $withNotes (adds the Notes column) and $tableId.
--}}
@php $withNotes ??= false; @endphp
<div class="table-wrap page">
    <table class="table ledger-table eng-report-table" @isset($tableId) id="{{ $tableId }}" @endisset>
        <thead>
            <tr>
                <th class="rl-no">Sl No</th>
                @include('partials.date-sort')
                @include('partials.column-sort', [
                    'sortColumns' => ['reference' => 'Reference No', 'type_label' => 'Entry', 'description' => 'Particulars']
                        + ($withNotes ? ['notes' => 'Notes'] : [])
                        + ['in' => 'Dr. In (AED)', 'out' => 'Cr. Out (AED)', 'balance' => 'Balance (AED)'],
                    'sortNumbers' => ['in', 'out', 'balance'],
                ])
            </tr>
        </thead>
        <tbody>
            @forelse($history as $entry)
                @php
                    [$entryTone, $entryIcon] = \App\Services\ReportService::ledgerEntryStyle($entry['type']);
                    $entryNotes = \App\Services\ReportService::ledgerEntryNotes($entry);
                @endphp
                <tr>
                    <td data-label="Sl No" class="rl-no">{{ $history->firstItem() + $loop->index }}</td>
                    <td data-label="Date">
                        <span class="cell-date">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                            {{ \Carbon\Carbon::parse($entry['date'])->format('d M Y') }}
                        </span>
                    </td>
                    <td data-label="Reference No" class="strong">{{ $entry['reference'] }}</td>
                    <td data-label="Entry">
                        <span class="pill pill-{{ $entryTone }} src-pill">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $entryIcon }}"/></svg>
                            {{ $entry['type_label'] }}
                        </span>
                    </td>
                    <td data-label="Particulars" title="{{ $entry['description'] }}"><span class="cell-text">{{ $entry['description'] }}</span></td>
                    @if($withNotes)<td data-label="Notes" title="{{ $entryNotes }}">@if($entryNotes)<span class="cell-text">{{ $entryNotes }}</span>@endif</td>@endif
                    <td data-label="Dr. In (AED)" class="num rep-pos">{{ $entry['in'] > 0 ? number_format($entry['in'], 2) : '' }}</td>
                    <td data-label="Cr. Out (AED)" class="num rep-neg">{{ $entry['out'] > 0 ? number_format($entry['out'], 2) : '' }}</td>
                    <td data-label="Balance (AED)" @class(['num', 'rep-neg' => $entry['balance'] < 0])><b>{{ number_format($entry['balance'], 2) }}</b></td>
                </tr>
            @empty
                <tr><td colspan="{{ $withNotes ? 9 : 8 }}" class="ta-c empty">{{ $emptyText }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $history->links() }}

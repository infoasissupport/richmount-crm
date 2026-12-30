@extends('layouts.app')

{{--
    Reports page for estimation users: work flow, their leads & quotations, and only their own petty cash.
    No project profit, VAT or other users' figures. Needs $reportType (work|leads|cash) and either the
    reports.partials.work-flow data (work), $filters, $leadView, $counts + $leads (leads) or $ledger (cash),
    from ReportController::estimationReport.
--}}

@section('title', 'Reports')
@section('page_id', 'reports')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Reports</span>
@endsection

@section('content')
<section class="page-head rep-head rep-head-lined" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Reports</h1>
    </div>
    {{-- exports every row of the open tab, with the same figure, search and dates --}}
    @include('reports.partials.export-buttons', ['exportQuery' => match ($reportType) {
        'work' => array_merge(array_filter(request()->only(\App\Services\ReportService::WORK_FLOW_FILTERS)), ['type' => 'work']),
        'leads' => array_merge(array_filter($filters), ['type' => 'leads', 'view' => $leadView]),
        default => ['type' => 'cash'],
    }])
    <nav class="rep-tabs" aria-label="Report type">
        @foreach(['work' => 'Work Flow', 'leads' => 'Leads & Quotations', 'cash' => 'My Petty Cash'] as $tabKey => $tabLabel)
            <a href="{{ route('reports.index', ['type' => $tabKey]) }}" class="rep-tab {{ $reportType === $tabKey ? 'active' : '' }}" @if($reportType === $tabKey) aria-current="page" @endif>
                {{ $tabLabel }}
            </a>
        @endforeach
    </nav>
</section>

<div class="dash-scroll">

    @if($reportType === 'work')
        @include('reports.partials.work-flow')

    @elseif($reportType === 'leads')
        @php
            $figures = \App\Services\ReportService::ESTIMATION_LEAD_VIEW_LABELS;
            $searchLabel = \App\Services\ReportService::ESTIMATION_LEAD_SEARCH_LABELS[$leadView];
            // names the table columns the search looks in
            $searchHint = in_array($leadView, ['sent', 'awarded', 'pending'], true) ? 'Search by quote no, client, project...' : 'Search by lead no, client, project...';
            $keepFilters = array_filter($filters);
        @endphp

        <section class="kpi-grid five value-colored rep-kpis est-kpis" aria-label="Lead and quotation figures">
            @foreach($figures as $key => $label)
                <a class="kpi {{ $leadView === $key ? 'is-active' : '' }}" href="{{ route('reports.index', array_merge($keepFilters, ['type' => 'leads', 'view' => $key])) }}" @if($leadView === $key) aria-current="true" @endif>
                    <span class="kpi-value">{{ number_format($counts[$key]) }}</span>
                    <span class="kpi-label">{{ $label }}</span>
                </a>
            @endforeach
        </section>

        <section class="card fill">
            <header class="card-head recent-head">
                <h2>{{ $leadView === 'all' ? 'Detailed Lead Report' : $figures[$leadView] }} ({{ $leads->total() }})</h2>
                <form class="recent-filters est-filters" method="GET" action="{{ route('reports.index') }}">
                    <input type="hidden" name="type" value="leads">
                    <input type="hidden" name="view" value="{{ $leadView }}">
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ $searchHint }}" aria-label="{{ $searchLabel }}">
                    </label>
                    @php
                        // preset ranges fill date_from / date_to; the one matching the current dates shows as selected
                        $today = now()->startOfDay();
                        $rangePresets = [
                            'all' => ['All Time', null, null],
                            'today' => ['Today', $today, $today],
                            '7' => ['Last 7 Days', $today->copy()->subDays(6), $today],
                            '30' => ['Last 30 Days', $today->copy()->subDays(29), $today],
                            'month' => ['This Month', $today->copy()->startOfMonth(), $today],
                            'last_month' => ['Last Month', $today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
                            'year' => ['This Year', $today->copy()->startOfYear(), $today],
                        ];
                        $activeRange = 'custom';
                        foreach ($rangePresets as $rangeKey => [, $rangeFrom, $rangeTo]) {
                            if (($filters['date_from'] ?: null) === $rangeFrom?->toDateString() && ($filters['date_to'] ?: null) === $rangeTo?->toDateString()) {
                                $activeRange = $rangeKey;
                                break;
                            }
                        }
                    @endphp
                    <span class="select-wrap with-icon est-range">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                        <select aria-label="Date range" onchange="applyEstRange(this)">
                            @foreach($rangePresets as $rangeKey => [$rangeLabel, $rangeFrom, $rangeTo])
                                <option value="{{ $rangeKey }}" data-from="{{ $rangeFrom?->toDateString() }}" data-to="{{ $rangeTo?->toDateString() }}" @selected($activeRange === $rangeKey)>{{ $rangeLabel }}</option>
                            @endforeach
                            <option value="custom" @selected($activeRange === 'custom')>Custom Range</option>
                        </select>
                    </span>
                    <span class="est-custom-range" id="estCustomRange" @if($activeRange !== 'custom') hidden @endif>
                        <input type="date" name="date_from" value="{{ $filters['date_from'] }}" aria-label="Lead date from">
                        <span class="est-range-sep" aria-hidden="true">to</span>
                        <input type="date" name="date_to" value="{{ $filters['date_to'] }}" aria-label="Lead date to">
                    </span>
                    <button class="btn btn-primary btn-sm" type="submit">Apply</button>
                    @if($keepFilters)
                        <a class="btn btn-ghost btn-sm" href="{{ route('reports.index', ['type' => 'leads', 'view' => $leadView]) }}">Clear</a>
                    @endif
                </form>
            </header>

            <div class="table-wrap page">
                <table class="table" id="estLeadReport">
                    <thead>
                        <tr>
                            <th class="rl-no">Sl No</th>
                            <th>Lead No</th>
                            <th>
                                Date
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-down"/></svg>
                            </th>
                            <th>Client Name</th>
                            <th>Project</th>
                            <th>Assigned Engineer</th>
                            <th>Estimation User</th>
                            <th>Quotation</th>
                            <th>Quote Status</th>
                            <th class="num">Quote Value (AED)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($leads as $lead)
                            @php
                                $quote = $lead->latestQuotation;
                                $quoteTone = match ($quote?->status) {
                                    'draft' => 'amber', 'pending' => 'purple', 'approved' => 'blue', 'rejected' => 'red',
                                    'sent' => 'pink', 'awarded' => 'primary', default => 'gray',
                                };
                                $quoteLabel = $quote?->statusLabel() ?? 'Not Quoted';
                            @endphp
                            <tr>
                                <td class="rl-no">{{ $leads->firstItem() + $loop->index }}</td>
                                <td class="rl-leadno">{{ $lead->lead_number }}</td>
                                <td>
                                    <span class="cell-date">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                        {{ $lead->lead_date?->format('d M Y') ?? '—' }}
                                    </span>
                                </td>
                                @php $reportClient = $lead->customer_name ?: $lead->company_name; @endphp
                                <td class="strong" title="{{ $reportClient }}">
                                    <span class="cell-who">
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($reportClient) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($reportClient) }}</span>
                                        <span class="cell-text">
                                            <a href="{{ route('leads.show', $lead) }}" class="rl-link">{{ $reportClient }}</a>
                                        </span>
                                    </span>
                                </td>
                                <td title="{{ $lead->subject }}">
                                    <span class="cell-text">
                                        {{ $lead->subject ?: '—' }}
                                        <small>{{ $lead->departmentLabel() }}</small>
                                    </span>
                                </td>
                                <td>
                                    @if($lead->assignedEngineer)
                                    <span class="cell-who">
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($lead->assignedEngineer->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($lead->assignedEngineer->name) }}</span>
                                        <span class="cell-text">
                                            {{ $lead->assignedEngineer->name }}
                                            <small>Project Engineer</small>
                                        </span>
                                    </span>
                                    @else
                                        <span class="pill pill-red"><i></i>Not Assigned</span>
                                    @endif
                                </td>
                                <td>
                                    @if($lead->createdBy)
                                    <span class="cell-who">
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($lead->createdBy->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($lead->createdBy->name) }}</span>
                                        <span class="cell-text">
                                            {{ $lead->createdBy->name }}
                                        </span>
                                    </span>
                                    @else
                                        <span style="color: var(--muted); font-size: 11px;">—</span>
                                    @endif
                                </td>
                                <td>{{ $quote?->quote_number ?? '—' }}</td>
                                <td><span class="pill pill-{{ $quoteTone }}"><i></i>{{ $quoteLabel }}</span></td>
                                <td class="num"><b>{{ $quote ? number_format($quote->grand_total, 2) : '—' }}</b></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="ta-c empty">No leads match this report.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $leads->links() }}
        </section>

    @else
        {{-- only the signed-in estimation user's own cash: where it came from and where it went --}}
        <section class="card fill">
            <header class="card-head ledger-head">
                <div class="ledger-name">
                    <h2>My Petty Cash</h2>
                </div>
                <div class="ledger-stats">
                    <div class="ledger-stat">
                        <small>Cash Received</small>
                        <b class="rep-pos">+ AED {{ number_format($ledger['total_credited'], 2) }}</b>
                    </div>
                    <div class="ledger-stat">
                        <small>Cash Spent</small>
                        <b class="rep-neg">- AED {{ number_format($ledger['total_spent'], 2) }}</b>
                    </div>
                    <div class="ledger-stat is-balance">
                        <small>Cash in Hand</small>
                        <b>AED {{ number_format($ledger['current_cash_balance'], 2) }}</b>
                    </div>
                </div>
            </header>

            <div class="table-wrap page">
                <table class="table ledger-table" id="estCashLedger">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Entry</th>
                            <th>Reference No</th>
                            <th>From / Where Spent</th>
                            <th>Notes</th>
                            <th class="num">In (AED)</th>
                            <th class="num">Out (AED)</th>
                            <th class="num">Balance (AED)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($ledger['history'] as $entry)
                            <tr>
                                <td class="l-date">{{ \Carbon\Carbon::parse($entry['date'])->format('d M Y') }}</td>
                                <td class="l-type">
                                    <span class="pill pill-{{ $entry['type'] === 'transfer_in' ? 'success' : ($entry['type'] === 'transfer_out' ? 'info' : 'warning') }}">{{ $entry['type_label'] }}</span>
                                </td>
                                <td class="strong l-ref">{{ $entry['reference'] }}</td>
                                <td class="l-desc">{{ $entry['description'] }}</td>
                                {{-- notes that only repeat the description are left out --}}
                                <td class="l-notes">{{ trim((string) $entry['notes']) !== trim((string) $entry['description']) ? $entry['notes'] : '' }}</td>
                                <td class="num rep-pos l-in">{{ $entry['in'] > 0 ? number_format($entry['in'], 2) : '' }}</td>
                                <td class="num rep-neg l-out">{{ $entry['out'] > 0 ? number_format($entry['out'], 2) : '' }}</td>
                                <td class="num l-bal {{ $entry['balance'] < 0 ? 'rep-neg' : '' }}"><b>{{ number_format($entry['balance'], 2) }}</b></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="ta-c empty">No petty cash received or spent yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $ledger['history']->links() }}
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
    // Date range dropdown: a preset fills the dates and applies at once; Custom Range shows the two date fields
    function applyEstRange(select) {
        var option = select.options[select.selectedIndex];
        var custom = document.getElementById('estCustomRange');
        var from = select.form.elements['date_from'];
        var to = select.form.elements['date_to'];

        if (option.value === 'custom') {
            custom.hidden = false;
            from.focus();
            return;
        }

        custom.hidden = true;
        from.value = option.dataset.from || '';
        to.value = option.dataset.to || '';
        select.form.submit();
    }
</script>
@endpush

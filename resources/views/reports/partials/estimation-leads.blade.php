{{--
    Detailed Lead Report table on the estimation Work Flow tab: every lead with its current quotation, narrowed by the
    chosen quote stage ($leadView). Needs $filters, $leadView and $leads, from ReportController::estimationLeads.
--}}
@php
    $searchLabel = \App\Services\ReportService::ESTIMATION_LEAD_SEARCH_LABELS[$leadView];
    // names the table columns the search looks in
    $searchHint = in_array($leadView, ['sent', 'awarded', 'pending'], true) ? 'Search by quote no, client, project...' : 'Search by lead no, client, project...';
    $keepFilters = array_filter($filters);
@endphp

<section class="card" id="detailedLeads">
    <header class="card-head recent-head">
        <h2>{{ $leadView === 'all' ? 'Detailed Lead Report' : \App\Services\ReportService::ESTIMATION_LEAD_VIEW_LABELS[$leadView] }} ({{ $leads->total() }})</h2>
        <form class="recent-filters est-filters" method="GET" action="{{ url()->current() }}#detailedLeads">
            @include('reports.partials.keep-query', ['except' => ['search', 'view', 'date_from', 'date_to', 'lead_page']])
            <label class="search-input recent-search">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ $searchHint }}" aria-label="{{ $searchLabel }}">
            </label>
            <span class="select-wrap with-icon est-range">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                <select name="view" aria-label="Filter leads by quote stage" onchange="this.form.submit()">
                    @foreach(\App\Services\ReportService::ESTIMATION_LEAD_VIEW_LABELS as $viewKey => $viewLabel)
                        <option value="{{ $viewKey }}" @selected($leadView === $viewKey)>{{ $viewKey === 'all' ? 'All Leads' : $viewLabel }}</option>
                    @endforeach
                </select>
            </span>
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
                <a class="btn btn-ghost btn-sm" href="{{ route('reports.index', request()->except(['search', 'date_from', 'date_to', 'lead_page'])) }}#detailedLeads">Clear</a>
            @endif
        </form>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter($filters + request()->only('lead_sort')) + ['type' => 'leads', 'view' => $leadView]])
    </header>

    <div class="table-wrap page">
        <table class="table eng-report-table" id="estLeadReport">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    @include('partials.column-sort', ['sortKey' => 'lead_sort', 'sortPage' => 'lead_page', 'sortAnchor' => 'detailedLeads', 'sortColumns' => ['number' => 'Lead No']])
                    @include('partials.date-sort', ['sortKey' => 'lead_sort', 'sortPage' => 'lead_page', 'sortAnchor' => 'detailedLeads'])
                    @include('partials.column-sort', ['sortKey' => 'lead_sort', 'sortPage' => 'lead_page', 'sortAnchor' => 'detailedLeads', 'sortColumns' => ['client' => 'Client Name', 'project' => 'Project', 'engineer' => 'Assigned Engineer', 'estimator' => 'Estimation User', 'quote' => 'Quotation', 'quote_status' => 'Quote Status', 'quote_value' => 'Quote Value (AED)'], 'sortNumbers' => ['quote_value']])
                </tr>
            </thead>
            <tbody>
                @forelse($leads as $lead)
                    @php
                        $quote = $lead->latestQuotation;
                        $quoteTone = $quote?->statusTone() ?? 'gray';
                        $quoteLabel = $quote?->statusLabel() ?? 'Not Quoted';
                    @endphp
                    <tr>
                        <td data-label="Sl No" class="rl-no">{{ $leads->firstItem() + $loop->index }}</td>
                        <td data-label="Lead No" class="rl-leadno">{{ $lead->lead_number }}</td>
                        <td data-label="Date">
                            <span class="cell-date">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                {{ $lead->lead_date?->format('d M Y') ?? '—' }}
                            </span>
                        </td>
                        @php $reportClient = $lead->customer_name ?: $lead->company_name; @endphp
                        <td data-label="Client Name" class="strong" title="{{ $reportClient }}">
                            <span class="cell-who">
                                <span class="avatar sm av-{{ \App\Support\Avatar::tone($reportClient) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($reportClient) }}</span>
                                <span class="cell-text">
                                    <a href="{{ route('leads.show', $lead) }}" class="rl-link">{{ $reportClient }}</a>
                                </span>
                            </span>
                        </td>
                        <td data-label="Project" title="{{ $lead->subject }}">
                            <span class="cell-text">
                                {{ $lead->subject ?: '—' }}
                                <small>{{ $lead->departmentLabel() }}</small>
                            </span>
                        </td>
                        <td data-label="Engineer">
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
                        <td data-label="Estimation User">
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
                        <td data-label="Quotation">{{ $quote?->quote_number ?? '—' }}</td>
                        <td data-label="Quote Status"><span class="pill pill-{{ $quoteTone }}"><i></i>{{ $quoteLabel }}</span></td>
                        <td data-label="Quote Value (AED)" class="num"><b>{{ $quote ? number_format($quote->grand_total, 2) : '—' }}</b></td>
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

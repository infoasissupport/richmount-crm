@extends('layouts.app')

{{--
    Reports page for estimation users: their leads & quotations, and only their own petty cash.
    No project profit, VAT or other users' figures. Needs $reportType (leads|cash), $filters, $leadView and either
    $counts + $leads (leads) or $ledger (cash), from ReportController::estimationReport.
--}}

@section('title', 'Reports')
@section('page_id', 'reports')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Reports</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Reports</h1>
    </div>
    <nav class="rep-tabs" aria-label="Report type">
        @foreach(['leads' => 'Leads & Quotations', 'cash' => 'My Petty Cash'] as $tabKey => $tabLabel)
            <a href="{{ route('reports.index', ['type' => $tabKey]) }}" class="rep-tab {{ $reportType === $tabKey ? 'active' : '' }}" @if($reportType === $tabKey) aria-current="page" @endif>
                {{ $tabLabel }}
            </a>
        @endforeach
    </nav>
</section>

<div class="dash-scroll">

    @if($reportType === 'leads')
        @php
            $figures = [
                'all' => ['Number of Leads', 'All leads in the period'],
                'open' => ['Not Assigned / Not Quoted', 'No engineer or no quotation yet'],
                'sent' => ['Quotes Sent', 'Sent to the client'],
                'awarded' => ['Quotes Awarded', 'Won by the client'],
                'pending' => ['Quotes Pending to Send', 'Draft, approval or revision'],
            ];
            $keepFilters = array_filter($filters);
        @endphp

        <section class="kpi-grid five value-colored rep-kpis est-kpis" aria-label="Lead and quotation figures">
            @foreach($figures as $key => [$label, $note])
                <a class="kpi {{ $leadView === $key ? 'is-active' : '' }}" href="{{ route('reports.index', array_merge($keepFilters, ['type' => 'leads', 'view' => $key])) }}" @if($leadView === $key) aria-current="true" @endif>
                    <span class="kpi-value">{{ number_format($counts[$key]) }}</span>
                    <span class="kpi-label">{{ $label }}</span>
                    <span class="kpi-note">{{ $note }}</span>
                </a>
            @endforeach
        </section>

        <section class="card">
            <header class="card-head recent-head">
                <h2>{{ $figures[$leadView][0] === 'Number of Leads' ? 'Detailed Lead Report' : $figures[$leadView][0] }} ({{ $leads->total() }})</h2>
                <form class="recent-filters est-filters" method="GET" action="{{ route('reports.index') }}">
                    <input type="hidden" name="type" value="leads">
                    <input type="hidden" name="view" value="{{ $leadView }}">
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="search" value="{{ $filters['search'] }}" placeholder="Search leads…" aria-label="Search leads">
                    </label>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] }}" aria-label="Lead date from">
                    <input type="date" name="date_to" value="{{ $filters['date_to'] }}" aria-label="Lead date to">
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
                            <th>Lead No</th>
                            <th>Date</th>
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
                                $quoteLabel = match ($quote?->status) {
                                    'pending' => 'Pending Approval', 'rejected' => 'Revision Req.', null => 'Not Quoted',
                                    default => ucfirst($quote->status),
                                };
                            @endphp
                            <tr>
                                <td class="strong"><a href="{{ route('leads.show', $lead) }}">{{ $lead->lead_number }}</a></td>
                                <td>{{ $lead->lead_date?->format('d M Y') ?? '—' }}</td>
                                <td>{{ $lead->customer_name ?: $lead->company_name }}</td>
                                <td>{{ $lead->subject ?: '—' }}</td>
                                <td>
                                    @if($lead->assignedEngineer)
                                        {{ $lead->assignedEngineer->name }}
                                    @else
                                        <span class="pill pill-red"><i></i>Not Assigned</span>
                                    @endif
                                </td>
                                <td>{{ $lead->createdBy?->name ?? '—' }}</td>
                                <td>{{ $quote?->quote_number ?? '—' }}</td>
                                <td><span class="pill pill-{{ $quoteTone }}"><i></i>{{ $quoteLabel }}</span></td>
                                <td class="num">{{ $quote ? number_format($quote->grand_total, 2) : '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="ta-c empty">No leads match this report.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($leads->total() > 0)
                {{ $leads->links() }}
            @endif
        </section>

    @else
        {{-- only the signed-in estimation user's own cash: where it came from and where it went --}}
        <section class="card">
            <header class="card-head ledger-head">
                <div class="ledger-name">
                    <h2>My Petty Cash</h2>
                    <small>Cash received and where it was spent</small>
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
                                <td>{{ \Carbon\Carbon::parse($entry['date'])->format('d M Y') }}</td>
                                <td>
                                    <span class="pill pill-{{ $entry['type'] === 'transfer_in' ? 'success' : ($entry['type'] === 'transfer_out' ? 'info' : 'warning') }}">{{ $entry['type_label'] }}</span>
                                </td>
                                <td class="strong">{{ $entry['reference'] }}</td>
                                <td>{{ $entry['description'] }}</td>
                                <td>{{ $entry['notes'] }}</td>
                                <td class="num rep-pos">{{ $entry['in'] > 0 ? number_format($entry['in'], 2) : '' }}</td>
                                <td class="num rep-neg">{{ $entry['out'] > 0 ? number_format($entry['out'], 2) : '' }}</td>
                                <td class="num"><b>{{ number_format($entry['balance'], 2) }}</b></td>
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

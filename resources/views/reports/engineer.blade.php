@extends('layouts.app')

{{--
    Reports page for project engineers: only their own work flow, petty cash and recorded spend.
    No project profit, VAT or other users' figures. Needs $reportType (work|cashbook|spend) and, per tab,
    $counts + $pendingToQuote + $pendingTransfers + $rejectedExpenses (work), $ledger (cashbook) or $spend + $expenses (spend),
    from ReportController::engineerReport.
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
    {{-- exports every row of the open tab, with the same search and filters --}}
    @include('reports.partials.export-buttons', ['exportQuery' => array_merge(array_filter(request()->only(match ($reportType) {
        'work' => \App\Services\ReportService::WORK_FLOW_FILTERS,
        'spend' => ['project_search', 'project_paid_by', 'bill_search', 'bill_status'],
        default => [],
    })), ['type' => $reportType])])
    <nav class="rep-tabs" aria-label="Report type">
        @foreach(['work' => 'Work Flow', 'cashbook' => 'My Petty Cash', 'spend' => 'Spend by Project'] as $tabKey => $tabLabel)
            <a href="{{ route('reports.index', ['type' => $tabKey]) }}" class="rep-tab {{ $reportType === $tabKey ? 'active' : '' }}" @if($reportType === $tabKey) aria-current="page" @endif>
                {{ $tabLabel }}
            </a>
        @endforeach
    </nav>
</section>

<div class="dash-scroll">

    @if($reportType === 'work')
        @include('reports.partials.work-flow')

    @elseif($reportType === 'cashbook')
        {{-- petty cash book: Dr = cash coming in, Cr = cash going out; balance runs oldest-first; the card fills the page height --}}
        <section class="card fill">
            <header class="card-head ledger-head">
                <div class="ledger-name">
                    <h2>My Petty Cash</h2>
                </div>
                <div class="ledger-stats">
                    <div class="ledger-stat">
                        <small>Total In (Dr.)</small>
                        <b class="rep-pos">AED {{ number_format($ledger['total_credited'], 2) }}</b>
                    </div>
                    <div class="ledger-stat">
                        <small>Total Out (Cr.)</small>
                        <b class="rep-neg">AED {{ number_format($ledger['total_spent'], 2) }}</b>
                    </div>
                    <div class="ledger-stat is-balance">
                        <small>Cash in Hand</small>
                        <b>AED {{ number_format($ledger['current_cash_balance'], 2) }}</b>
                    </div>
                </div>
            </header>

            <div class="table-wrap page">
                <table class="table ledger-table eng-report-table" id="engCashBook">
                    <thead>
                        <tr>
                            <th class="rl-no">Sl No</th>
                            <th>
                                Date
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-down"/></svg>
                            </th>
                            <th>Reference No</th>
                            <th>Entry</th>
                            <th>Particulars</th>
                            <th class="num">Dr. In (AED)</th>
                            <th class="num">Cr. Out (AED)</th>
                            <th class="num">Balance (AED)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($ledger['history'] as $entry)
                            @php
                                [$entryTone, $entryIcon] = match ($entry['type']) {
                                    'transfer_in' => ['green', 'arrow-down'],
                                    'transfer_out' => ['blue', 'arrow-up'],
                                    default => ['amber', 'receipt'],
                                };
                            @endphp
                            <tr>
                                <td data-label="Sl No" class="rl-no">{{ $ledger['history']->firstItem() + $loop->index }}</td>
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
                                <td data-label="Dr. In (AED)" class="num rep-pos">{{ $entry['in'] > 0 ? number_format($entry['in'], 2) : '' }}</td>
                                <td data-label="Cr. Out (AED)" class="num rep-neg">{{ $entry['out'] > 0 ? number_format($entry['out'], 2) : '' }}</td>
                                <td data-label="Balance (AED)" @class(['num', 'rep-neg' => $entry['balance'] < 0])><b>{{ number_format($entry['balance'], 2) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="ta-c empty">No cash received or spent yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $ledger['history']->links() }}
        </section>

    @else
        <section class="kpi-grid five value-colored rep-kpis" aria-label="Spend recorded">
            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($spend['total'], 2) }}</span>
                <span class="kpi-label">Total Spend Recorded</span>
            </div>
            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($spend['cash'], 2) }}</span>
                <span class="kpi-label">Cash Spend</span>
            </div>
            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($spend['card'], 2) }}</span>
                <span class="kpi-label">Card Spend</span>
            </div>
            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($spend['credit'], 2) }}</span>
                <span class="kpi-label">Credit Bills</span>
            </div>
            <div class="kpi static">
                <span class="kpi-value">{{ number_format($spend['count']) }}</span>
                <span class="kpi-label">Bills Recorded</span>
            </div>
        </section>

        <section class="card" id="spendByProject">
            <header class="card-head recent-head">
                <h2>Spend by Project ({{ $spendProjects->total() }})</h2>
                <div class="head-actions">
                    <form method="GET" action="{{ url()->current() }}#spendByProject" class="recent-filters table-filters">
                        @include('reports.partials.keep-query', ['except' => ['project_search', 'project_paid_by', 'project_page']])
                        <label class="search-input recent-search">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                            <input type="search" name="project_search" placeholder="Search by project no, name, client..." aria-label="Search spend by project" value="{{ request('project_search') }}" onchange="this.form.submit()">
                        </label>
                        <span class="select-wrap mini with-icon">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                            <select name="project_paid_by" aria-label="Filter projects by payment" onchange="this.form.submit()">
                                <option value="">All Payments</option>
                                <option value="cash" @selected(request('project_paid_by') === 'cash')>With Cash Spend</option>
                                <option value="card" @selected(request('project_paid_by') === 'card')>With Card Spend</option>
                                <option value="credit" @selected(request('project_paid_by') === 'credit')>With Credit Bills</option>
                            </select>
                        </span>
                    </form>
                </div>
            </header>
            <div class="table-wrap recent-wrap">
                <table class="table eng-report-table" id="engSpendByProject">
                    <thead>
                        <tr>
                            <th class="rl-no">Sl No</th>
                            <th>Project No</th>
                            <th>Project</th>
                            <th>Client</th>
                            <th class="num">Bills</th>
                            <th class="num">Cash (AED)</th>
                            <th class="num">Card (AED)</th>
                            <th class="num">Credit Bill (AED)</th>
                            <th class="num">Total (AED)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($spendProjects as $row)
                            <tr>
                                <td data-label="Sl No" class="rl-no">{{ $spendProjects->firstItem() + $loop->index }}</td>
                                <td data-label="Project No" class="strong">{{ $row['project_number'] }}</td>
                                <td data-label="Project" title="{{ $row['name'] }}"><span class="cell-text">{{ $row['name'] }}</span></td>
                                <td data-label="Client" class="strong" title="{{ $row['client'] }}">
                                    @if($row['client'])
                                        <span class="cell-who">
                                            <span class="avatar sm av-{{ \App\Support\Avatar::tone($row['client']) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($row['client']) }}</span>
                                            <span class="cell-text">{{ $row['client'] }}</span>
                                        </span>
                                    @else
                                        <span style="color: var(--muted); font-size: 11px;">—</span>
                                    @endif
                                </td>
                                <td data-label="Bills" class="num"><span class="pill pill-gray">{{ $row['count'] }}</span></td>
                                <td data-label="Cash (AED)" class="num">{{ number_format($row['cash'], 2) }}</td>
                                <td data-label="Card (AED)" class="num">{{ number_format($row['card'], 2) }}</td>
                                <td data-label="Credit Bill (AED)" class="num">{{ number_format($row['credit'], 2) }}</td>
                                <td data-label="Total (AED)" class="num"><b>{{ number_format($row['total'], 2) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="ta-c empty">{{ request()->filled('project_search') || request()->filled('project_paid_by') ? 'No projects match your search.' : 'No spend recorded yet.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $spendProjects->links() }}
        </section>

        <section class="card" id="recordedBills">
            <header class="card-head recent-head">
                <h2>Recorded Bills ({{ $expenses->total() }})</h2>
                <div class="head-actions">
                    <form method="GET" action="{{ url()->current() }}#recordedBills" class="recent-filters table-filters">
                        @include('reports.partials.keep-query', ['except' => ['bill_search', 'bill_status', 'spend_page']])
                        <label class="search-input recent-search">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                            <input type="search" name="bill_search" placeholder="Search by expense no, vendor, project..." aria-label="Search recorded bills" value="{{ request('bill_search') }}" onchange="this.form.submit()">
                        </label>
                        <span class="select-wrap mini with-icon">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                            <select name="bill_status" aria-label="Filter bills by status" onchange="this.form.submit()">
                                <option value="">All Status</option>
                                <option value="pending" @selected(request('bill_status') === 'pending')>Pending</option>
                                <option value="approved" @selected(request('bill_status') === 'approved')>Approved</option>
                            </select>
                        </span>
                    </form>
                </div>
            </header>
            <div class="table-wrap recent-wrap">
                <table class="table eng-report-table" id="engSpendBills">
                    <thead>
                        <tr>
                            <th class="rl-no">Sl No</th>
                            <th>Expense No</th>
                            <th>
                                Date
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-down"/></svg>
                            </th>
                            <th>Project</th>
                            <th>Category</th>
                            <th>Vendor</th>
                            <th>Paid By</th>
                            <th class="num">Amount (AED)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($expenses as $expense)
                            <tr>
                                <td data-label="Sl No" class="rl-no">{{ $expenses->firstItem() + $loop->index }}</td>
                                <td data-label="Expense No" class="strong">{{ $expense->expense_number }}</td>
                                <td data-label="Date"><span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $expense->date?->format('d M Y') }}</span></td>
                                <td data-label="Project" title="{{ $expense->project?->name }}">
                                    <span class="cell-text">
                                        @if($expense->project)
                                            {{ $expense->project->project_number }}
                                            <small>{{ $expense->project->name }}</small>
                                        @else
                                            <span style="color: var(--muted);">General / Overhead</span>
                                        @endif
                                    </span>
                                </td>
                                <td data-label="Category">{{ $expense->categoryLabel() }}</td>
                                <td data-label="Vendor" title="{{ $expense->vendor_name }}"><span class="cell-text">{{ $expense->vendor_name ?: '—' }}</span></td>
                                <td data-label="Paid By">
                                    @php [$payTone, $payIcon] = $expense->paymentStyle(); @endphp
                                    <span class="pill pill-{{ $payTone }} src-pill" title="{{ $expense->companyCard?->card_name }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $payIcon }}"/></svg>
                                        {{ $expense->paymentLabel() }}
                                    </span>
                                </td>
                                <td data-label="Amount (AED)" class="num"><b>{{ number_format($expense->grand_total, 2) }}</b></td>
                                <td data-label="Status"><span class="pill pill-{{ $expense->statusTone() }}"><i></i>{{ ucfirst($expense->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="ta-c empty">{{ request()->filled('bill_search') || request()->filled('bill_status') ? 'No bills match your search.' : 'No spend recorded yet.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $expenses->links() }}
        </section>
    @endif
</div>
@endsection

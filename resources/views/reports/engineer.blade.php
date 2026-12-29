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
<section class="page-head rep-head-lined" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Reports</h1>
    </div>
    {{-- exports every row of the open tab, with the same search and filters --}}
    @include('reports.partials.export-buttons', ['exportQuery' => array_merge(array_filter(request()->only(match ($reportType) {
        'work' => ['quote_search', 'quote_status', 'transfer_search', 'transfer_status', 'rejected_search', 'rejected_category'],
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
        <section class="kpi-grid five value-colored rep-kpis" aria-label="Work flow figures">
            <a class="kpi" href="{{ route('leads.index') }}">
                <span class="kpi-value">{{ number_format($counts['leads']) }}</span>
                <span class="kpi-label">Leads Assigned</span>
            </a>
            <a class="kpi" href="{{ route('quotations.index') }}">
                <span class="kpi-value">{{ number_format($counts['quotes']) }}</span>
                <span class="kpi-label">Quotes Prepared</span>
            </a>
            <a class="kpi" href="#pendingQuote">
                <span class="kpi-value">{{ number_format($counts['pending_quote']) }}</span>
                <span class="kpi-label">Pending to Quote</span>
            </a>
            <a class="kpi" href="#pendingTransfers">
                <span class="kpi-value">{{ number_format($counts['transfers_pending']) }}</span>
                <span class="kpi-label">Transfers Pending</span>
            </a>
            <a class="kpi" href="#rejectedExpenses">
                <span class="kpi-value">{{ number_format($counts['expenses_rejected']) }}</span>
                <span class="kpi-label">Rejected Expenses</span>
            </a>
        </section>

        <section class="card" id="pendingQuote">
            <header class="card-head recent-head">
                <h2>Leads Pending to Quote ({{ $pendingToQuote->total() }})</h2>
                <div class="head-actions">
                    <form method="GET" action="{{ url()->current() }}#pendingQuote" class="recent-filters table-filters">
                        @include('reports.partials.keep-query', ['except' => ['quote_search', 'quote_status', 'quote_page']])
                        <label class="search-input recent-search">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                            <input type="search" name="quote_search" placeholder="Search by lead no, client, project..." aria-label="Search leads pending to quote" value="{{ request('quote_search') }}" onchange="this.form.submit()">
                        </label>
                        <span class="select-wrap mini with-icon">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                            <select name="quote_status" aria-label="Filter leads by status" onchange="this.form.submit()">
                                <option value="">All Status</option>
                                @foreach($quoteStatuses as $leadStatus)
                                    <option value="{{ $leadStatus }}" @selected(request('quote_status') === $leadStatus)>{{ (new \App\Models\Lead(['status' => $leadStatus]))->statusLabel() }}</option>
                                @endforeach
                            </select>
                        </span>
                    </form>
                </div>
            </header>
            <div class="table-wrap recent-wrap">
                <table class="table eng-report-table">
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
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pendingToQuote as $lead)
                            <tr>
                                @php $pendingClient = $lead->customer_name ?: $lead->company_name; @endphp
                                <td data-label="Sl No" class="rl-no">{{ $pendingToQuote->firstItem() + $loop->index }}</td>
                                <td data-label="Lead No">{{ $lead->lead_number }}</td>
                                <td data-label="Date"><span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $lead->lead_date?->format('d M Y') ?? '—' }}</span></td>
                                <td data-label="Client Name" class="strong" title="{{ $pendingClient }}">
                                    <span class="cell-who">
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($pendingClient) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($pendingClient) }}</span>
                                        <span class="cell-text"><a href="{{ route('leads.show', $lead) }}" class="rl-link">{{ $pendingClient }}</a></span>
                                    </span>
                                </td>
                                <td data-label="Project" title="{{ $lead->subject }}">
                                    <span class="cell-text">
                                        {{ $lead->subject ?: '—' }}
                                        <small>{{ $lead->departmentLabel() }}</small>
                                    </span>
                                </td>
                                <td data-label="Status"><span class="pill pill-{{ $lead->statusTone() }}"><i></i>{{ $lead->statusLabel() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="ta-c empty">{{ request()->filled('quote_search') || request()->filled('quote_status') ? 'No leads match your search.' : 'Every assigned lead has a quotation.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $pendingToQuote->links() }}
        </section>

        <section class="card" id="pendingTransfers">
            <header class="card-head recent-head">
                <h2>Transfers Pending ({{ $pendingTransfers->total() }})</h2>
                <div class="head-actions">
                    <form method="GET" action="{{ url()->current() }}#pendingTransfers" class="recent-filters table-filters">
                        @include('reports.partials.keep-query', ['except' => ['transfer_search', 'transfer_status', 'transfer_page']])
                        <label class="search-input recent-search">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                            <input type="search" name="transfer_search" placeholder="Search by transfer no, sender, receiver..." aria-label="Search pending transfers" value="{{ request('transfer_search') }}" onchange="this.form.submit()">
                        </label>
                        <span class="select-wrap mini with-icon">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                            <select name="transfer_status" aria-label="Filter transfers by status" onchange="this.form.submit()">
                                <option value="">All Status</option>
                                <option value="pending" @selected(request('transfer_status') === 'pending')>Pending Receiver Approval</option>
                                <option value="{{ \App\Models\Transfer::STATUS_RECEIVER_APPROVED }}" @selected(request('transfer_status') === \App\Models\Transfer::STATUS_RECEIVER_APPROVED)>Pending Accountant Verification</option>
                            </select>
                        </span>
                    </form>
                </div>
            </header>
            <div class="table-wrap recent-wrap">
                <table class="table eng-report-table">
                    <thead>
                        <tr>
                            <th class="rl-no">Sl No</th>
                            <th>Transfer No</th>
                            <th>
                                Date
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-down"/></svg>
                            </th>
                            <th>From</th>
                            <th>To</th>
                            <th class="num">Amount (AED)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pendingTransfers as $transfer)
                            <tr>
                                <td data-label="Sl No" class="rl-no">{{ $pendingTransfers->firstItem() + $loop->index }}</td>
                                <td data-label="Transfer No" class="strong">{{ $transfer->transfer_number }}</td>
                                <td data-label="Date"><span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $transfer->date?->format('d M Y') }}</span></td>
                                <td data-label="From">
                                    <span class="cell-who">
                                        @if($transfer->fromUser)
                                            <span class="avatar sm av-{{ \App\Support\Avatar::tone($transfer->fromUser->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($transfer->fromUser->name) }}</span>
                                            <span class="cell-text">{{ $transfer->fromUser->name }}</span>
                                        @else
                                            <span class="avatar sm t-company" aria-hidden="true"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-building"/></svg></span>
                                            <span class="cell-text">Main Float / Company</span>
                                        @endif
                                    </span>
                                </td>
                                <td data-label="To" class="strong">
                                    @if($transfer->toUser)
                                        <span class="cell-who">
                                            <span class="avatar sm av-{{ \App\Support\Avatar::tone($transfer->toUser->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($transfer->toUser->name) }}</span>
                                            <span class="cell-text">{{ $transfer->toUser->name }}</span>
                                        </span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td data-label="Amount (AED)" class="num"><b>{{ number_format($transfer->amount, 2) }}</b></td>
                                <td data-label="Status"><span class="pill pill-{{ $transfer->statusTone() }}"><i></i>{{ $transfer->statusLabel() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="ta-c empty">{{ request()->filled('transfer_search') || request()->filled('transfer_status') ? 'No transfers match your search.' : 'No transfers waiting.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $pendingTransfers->links() }}
        </section>

        <section class="card" id="rejectedExpenses">
            <header class="card-head recent-head">
                <h2>Rejected Expenses - Pending to Resubmit ({{ $rejectedExpenses->total() }})</h2>
                <div class="head-actions">
                    <form method="GET" action="{{ url()->current() }}#rejectedExpenses" class="recent-filters table-filters">
                        @include('reports.partials.keep-query', ['except' => ['rejected_search', 'rejected_category', 'rejected_page']])
                        <label class="search-input recent-search">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                            <input type="search" name="rejected_search" placeholder="Search by expense no, vendor, project..." aria-label="Search rejected expenses" value="{{ request('rejected_search') }}" onchange="this.form.submit()">
                        </label>
                        <span class="select-wrap mini with-icon">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                            <select name="rejected_category" aria-label="Filter rejected expenses by category" onchange="this.form.submit()">
                                <option value="">All Categories</option>
                                @foreach(\App\Support\ExpenseCategory::options() as $categoryKey => $categoryLabel)
                                    <option value="{{ $categoryKey }}" @selected(request('rejected_category') === $categoryKey)>{{ $categoryLabel }}</option>
                                @endforeach
                            </select>
                        </span>
                    </form>
                    @if($rejectedExpenses->total() > 0)
                        <a class="btn btn-ghost btn-sm" href="{{ route('expenses.index', ['tab' => 'rejected']) }}">Open in Expenses</a>
                    @endif
                </div>
            </header>
            <div class="table-wrap recent-wrap">
                <table class="table eng-report-table">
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
                            <th class="num">Amount (AED)</th>
                            <th>Rejection Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rejectedExpenses as $expense)
                            <tr>
                                <td data-label="Sl No" class="rl-no">{{ $rejectedExpenses->firstItem() + $loop->index }}</td>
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
                                <td data-label="Amount (AED)" class="num"><b>{{ number_format($expense->grand_total, 2) }}</b></td>
                                <td data-label="Rejection Reason" title="{{ $expense->rejection_reason }}">
                                    @if($expense->rejection_reason)
                                        <span class="pill pill-red eng-reject-reason"><i></i>{{ $expense->rejection_reason }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="ta-c empty">{{ request()->filled('rejected_search') || request()->filled('rejected_category') ? 'No rejected expenses match your search.' : 'No rejected expenses.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $rejectedExpenses->links() }}
        </section>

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
        <section class="kpi-grid four value-colored rep-kpis" aria-label="Spend recorded">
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
                                <td data-label="Total (AED)" class="num"><b>{{ number_format($row['total'], 2) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="ta-c empty">{{ request()->filled('project_search') || request()->filled('project_paid_by') ? 'No projects match your search.' : 'No spend recorded yet.' }}</td></tr>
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
                                    <span class="pill pill-{{ $expense->type === 'card' ? 'purple' : 'blue' }} src-pill" title="{{ $expense->companyCard?->card_name }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $expense->type === 'card' ? 'credit-card' : 'wallet' }}"/></svg>
                                        {{ $expense->type === 'card' ? 'Card' : 'Cash' }}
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

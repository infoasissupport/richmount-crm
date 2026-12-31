@extends('layouts.app')

{{--
    Reports page for project engineers: only their own work flow, petty cash and recorded spend.
    Site in charge users share this page without the spend tab. No project profit, VAT or other users' figures. Needs $reportType (work|cashbook|spend) and, per tab,
    $pendingToQuote + $pendingTransfers + $rejectedExpenses (work), $ledger (cashbook) or $spend + $expenses (spend),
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
    <nav class="rep-tabs" aria-label="Report type">
        @foreach(['work' => 'Work Flow', 'cashbook' => 'My Petty Cash'] + (auth()->user()->isSiteInCharge() ? [] : ['spend' => 'Spend by Project']) as $tabKey => $tabLabel)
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
                    <h2>{{ auth()->user()->name }}_Petty Cash</h2>
                </div>
                @include('reports.partials.petty-cash-totals')
                @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only('cash_sort')) + ['type' => 'cashbook']])
            </header>

            @include('reports.partials.petty-cash-table', ['history' => $ledger['history'], 'sortKey' => 'cash_sort', 'sortPage' => 'cash_page', 'tableId' => 'engCashBook', 'emptyText' => 'No cash received or spent yet.'])
        </section>

    @else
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
                @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['project_search', 'project_paid_by', 'project_sort'])) + ['type' => 'spend', 'table' => 'spend-by-project']])
            </header>
            <div class="table-wrap recent-wrap">
                <table class="table eng-report-table" id="engSpendByProject">
                    <thead>
                        <tr>
                            <th class="rl-no">Sl No</th>
                            @include('partials.column-sort', ['sortKey' => 'project_sort', 'sortPage' => 'project_page', 'sortAnchor' => 'spendByProject', 'sortColumns' => ['project_number' => 'Project No', 'name' => 'Project', 'client' => 'Client', 'count' => 'Bills', 'cash' => 'Cash (AED)', 'card' => 'Card (AED)', 'credit' => 'Credit Bill (AED)', 'total' => 'Total (AED)'], 'sortNumbers' => ['count', 'cash', 'card', 'credit', 'total']])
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
                @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['bill_search', 'bill_status', 'bill_sort'])) + ['type' => 'spend', 'table' => 'recorded-bills']])
            </header>
            <div class="table-wrap recent-wrap">
                <table class="table eng-report-table" id="engSpendBills">
                    <thead>
                        <tr>
                            <th class="rl-no">Sl No</th>
                            @include('partials.column-sort', ['sortKey' => 'bill_sort', 'sortPage' => 'spend_page', 'sortAnchor' => 'recordedBills', 'sortColumns' => ['number' => 'Expense No']])
                            @include('partials.date-sort', ['sortKey' => 'bill_sort', 'sortPage' => 'spend_page', 'sortAnchor' => 'recordedBills'])
                            @include('partials.column-sort', ['sortKey' => 'bill_sort', 'sortPage' => 'spend_page', 'sortAnchor' => 'recordedBills', 'sortColumns' => ['project' => 'Project', 'category' => 'Category', 'vendor' => 'Vendor', 'paid_by' => 'Paid By', 'amount' => 'Amount (AED)', 'status' => 'Status'], 'sortNumbers' => ['amount']])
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

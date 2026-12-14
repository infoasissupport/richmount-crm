@extends('layouts.app')

{{--
    Reports page for project engineers: only their own work, cash book and recorded spend.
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
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Reports</h1>
    </div>
    <nav class="rep-tabs" aria-label="Report type">
        @foreach(['work' => 'My Work', 'cashbook' => 'Cash Book Ledger', 'spend' => 'Spend by Project'] as $tabKey => $tabLabel)
            <a href="{{ route('reports.index', ['type' => $tabKey]) }}" class="rep-tab {{ $reportType === $tabKey ? 'active' : '' }}" @if($reportType === $tabKey) aria-current="page" @endif>
                {{ $tabLabel }}
            </a>
        @endforeach
    </nav>
</section>

<div class="dash-scroll">

    @if($reportType === 'work')
        <section class="kpi-grid five value-colored rep-kpis" aria-label="My work figures">
            <a class="kpi" href="{{ route('leads.index') }}">
                <span class="kpi-value">{{ number_format($counts['leads']) }}</span>
                <span class="kpi-label">Leads Assigned</span>
                <span class="kpi-note">All leads assigned to you</span>
            </a>
            <a class="kpi" href="{{ route('quotations.index') }}">
                <span class="kpi-value">{{ number_format($counts['quotes']) }}</span>
                <span class="kpi-label">Quotes Prepared</span>
                <span class="kpi-note">Quotations you prepared</span>
            </a>
            <a class="kpi" href="#pendingQuote">
                <span class="kpi-value">{{ number_format($counts['pending_quote']) }}</span>
                <span class="kpi-label">Pending to Quote</span>
                <span class="kpi-note">Open leads with no quotation</span>
            </a>
            <a class="kpi" href="#pendingTransfers">
                <span class="kpi-value">{{ number_format($counts['transfers_pending']) }}</span>
                <span class="kpi-label">Transfers Pending</span>
                <span class="kpi-note">Awaiting receiver or Accounts</span>
            </a>
            <a class="kpi" href="#rejectedExpenses">
                <span class="kpi-value">{{ number_format($counts['expenses_rejected']) }}</span>
                <span class="kpi-label">Rejected Expenses</span>
                <span class="kpi-note">Pending to resubmit</span>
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
            <div class="table-wrap page">
                <table class="table eng-report-table">
                    <thead>
                        <tr>
                            <th>Lead No</th>
                            <th>Date</th>
                            <th>Client Name</th>
                            <th>Project</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pendingToQuote as $lead)
                            <tr>
                                <td class="strong"><a href="{{ route('leads.show', $lead) }}">{{ $lead->lead_number }}</a></td>
                                <td>{{ $lead->lead_date?->format('d M Y') ?? '—' }}</td>
                                <td>{{ $lead->customer_name ?: $lead->company_name }}</td>
                                <td>{{ $lead->subject ?: '—' }}</td>
                                <td><span class="pill pill-{{ $lead->statusTone() }}"><i></i>{{ $lead->statusLabel() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="ta-c empty">{{ request()->filled('quote_search') || request()->filled('quote_status') ? 'No leads match your search.' : 'Every assigned lead has a quotation.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($pendingToQuote->total() > 0)
                {{ $pendingToQuote->links() }}
            @endif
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
            <div class="table-wrap page">
                <table class="table eng-report-table">
                    <thead>
                        <tr>
                            <th>Transfer No</th>
                            <th>Date</th>
                            <th>From</th>
                            <th>To</th>
                            <th class="num">Amount (AED)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pendingTransfers as $transfer)
                            <tr>
                                <td class="strong">{{ $transfer->transfer_number }}</td>
                                <td>{{ $transfer->date?->format('d M Y') }}</td>
                                <td>{{ $transfer->fromUser?->name ?? 'Main Float / Company' }}</td>
                                <td>{{ $transfer->toUser?->name ?? '—' }}</td>
                                <td class="num">{{ number_format($transfer->amount, 2) }}</td>
                                <td><span class="pill pill-{{ $transfer->statusTone() }}">{{ $transfer->statusLabel() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="ta-c empty">{{ request()->filled('transfer_search') || request()->filled('transfer_status') ? 'No transfers match your search.' : 'No transfers waiting.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($pendingTransfers->total() > 0)
                {{ $pendingTransfers->links() }}
            @endif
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
            <div class="table-wrap page">
                <table class="table eng-report-table">
                    <thead>
                        <tr>
                            <th>Expense No</th>
                            <th>Date</th>
                            <th>Project</th>
                            <th>Category</th>
                            <th class="num">Amount (AED)</th>
                            <th>Rejection Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rejectedExpenses as $expense)
                            <tr>
                                <td class="strong">{{ $expense->expense_number }}</td>
                                <td>{{ $expense->date?->format('d M Y') }}</td>
                                <td>{{ $expense->project ? $expense->project->project_number.' · '.$expense->project->name : 'General / Overhead' }}</td>
                                <td>{{ $expense->categoryLabel() }}</td>
                                <td class="num">{{ number_format($expense->grand_total, 2) }}</td>
                                <td>{{ $expense->rejection_reason ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="ta-c empty">{{ request()->filled('rejected_search') || request()->filled('rejected_category') ? 'No rejected expenses match your search.' : 'No rejected expenses.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($rejectedExpenses->total() > 0)
                {{ $rejectedExpenses->links() }}
            @endif
        </section>

    @elseif($reportType === 'cashbook')
        {{-- cash book: Dr = cash coming in, Cr = cash going out; balance runs oldest-first --}}
        <section class="card">
            <header class="card-head ledger-head">
                <div class="ledger-name">
                    <h2>Cash Book Ledger</h2>
                    <small>Cash in (Dr.) and cash out (Cr.)</small>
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
                            <th>Date</th>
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
                            <tr>
                                <td>{{ \Carbon\Carbon::parse($entry['date'])->format('d M Y') }}</td>
                                <td class="strong">{{ $entry['reference'] }}</td>
                                <td>
                                    <span class="pill pill-{{ $entry['type'] === 'transfer_in' ? 'success' : ($entry['type'] === 'transfer_out' ? 'info' : 'warning') }}">{{ $entry['type_label'] }}</span>
                                </td>
                                <td>{{ $entry['description'] }}</td>
                                <td class="num rep-pos">{{ $entry['in'] > 0 ? number_format($entry['in'], 2) : '' }}</td>
                                <td class="num rep-neg">{{ $entry['out'] > 0 ? number_format($entry['out'], 2) : '' }}</td>
                                <td class="num"><b>{{ number_format($entry['balance'], 2) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="ta-c empty">No cash received or spent yet.</td></tr>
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
                <span class="kpi-note">Cash and card, rejected bills left out</span>
            </div>
            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($spend['cash'], 2) }}</span>
                <span class="kpi-label">Cash Spend</span>
                <span class="kpi-note">Paid from your petty cash</span>
            </div>
            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($spend['card'], 2) }}</span>
                <span class="kpi-label">Card Spend</span>
                <span class="kpi-note">Paid with a company card</span>
            </div>
            <div class="kpi static">
                <span class="kpi-value">{{ number_format($spend['count']) }}</span>
                <span class="kpi-label">Bills Recorded</span>
                <span class="kpi-note">Across {{ $spend['projects']->count() }} {{ Str::plural('project', $spend['projects']->count()) }}</span>
            </div>
        </section>

        <section class="card">
            <header class="card-head">
                <h2>Spend by Project</h2>
            </header>
            <div class="table-wrap page">
                <table class="table eng-report-table" id="engSpendByProject">
                    <thead>
                        <tr>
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
                        @forelse($spend['projects'] as $row)
                            <tr>
                                <td class="strong">{{ $row['project_number'] }}</td>
                                <td>{{ $row['name'] }}</td>
                                <td>{{ $row['client'] ?: '—' }}</td>
                                <td class="num">{{ $row['count'] }}</td>
                                <td class="num">{{ number_format($row['cash'], 2) }}</td>
                                <td class="num">{{ number_format($row['card'], 2) }}</td>
                                <td class="num"><b>{{ number_format($row['total'], 2) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="ta-c empty">No spend recorded yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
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
            <div class="table-wrap page">
                <table class="table eng-report-table" id="engSpendBills">
                    <thead>
                        <tr>
                            <th>Expense No</th>
                            <th>Date</th>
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
                                <td class="strong">{{ $expense->expense_number }}</td>
                                <td>{{ $expense->date?->format('d M Y') }}</td>
                                <td>{{ $expense->project ? $expense->project->project_number.' · '.$expense->project->name : 'General / Overhead' }}</td>
                                <td>{{ $expense->categoryLabel() }}</td>
                                <td>{{ $expense->vendor_name ?: '—' }}</td>
                                <td>{{ $expense->type === 'card' ? 'Card'.($expense->companyCard ? ' · '.$expense->companyCard->card_name : '') : 'Cash' }}</td>
                                <td class="num">{{ number_format($expense->grand_total, 2) }}</td>
                                <td><span class="pill pill-{{ $expense->statusTone() }}"><i></i>{{ ucfirst($expense->status) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="ta-c empty">{{ request()->filled('bill_search') || request()->filled('bill_status') ? 'No bills match your search.' : 'No spend recorded yet.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($expenses->total() > 0)
                {{ $expenses->links() }}
            @endif
        </section>
    @endif
</div>
@endsection

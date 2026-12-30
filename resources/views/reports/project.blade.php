@extends('layouts.app')

@section('title', 'Project Financial Report')
@section('page_id', 'reports-project')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <a class="crumb" href="{{ route('reports.index') }}">Reports</a>
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">{{ $project->project_number }}</span>
@endsection

@section('content')
<section class="page-head rep-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>{{ $project->project_number }}</h1>
     
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="{{ route('reports.index') }}">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-left"/></svg>
            <span>Back<span class="lbl-wide"> to Reports</span></span>
        </a>
        <button class="btn btn-primary" type="button" onclick="window.print()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-printer"/></svg>
            <span>Print<span class="lbl-wide"> Report</span></span>
        </button>
    </div>
</section>

<div class="dash-scroll">
    @php
        $summary = $detail['summary'];
        $detailProject = $detail['project'];
        $categoryTotals = $detail['category_totals'];
        $incomeRows = $detail['income_rows'];
        $paymentRows = $detail['payment_rows'];
        $expenseRows = $detail['expense_rows'];
    @endphp



    <section class="card">
        <header class="card-head">
            <h2>
                Project Financial Overview
            </h2>
            <span class="pill pill-{{ $detailProject->statusTone() }}">{{ $detailProject->statusLabel() }}</span>
        </header>

        <div class="table-wrap page">
            <table class="table project-overview-table" style="font-size: 12px;">
                <tbody>
                    <tr><th style="width: 220px;">Project Number</th><td>{{ $detailProject->project_number }}</td></tr>
                    <tr><th>Project Title</th><td>{{ $detailProject->name }}</td></tr>
                    <tr><th>Client</th><td>{{ $detailProject->client_name }}</td></tr>
                    <tr><th>Branch</th><td>{{ $detailProject->branch?->name ?? '—' }}</td></tr>
                    <tr><th>Contract Amount</th><td>AED {{ number_format($summary['contract_amount'], 2) }}</td></tr>
                    <tr><th>Total Invoiced</th><td>AED {{ number_format($summary['total_invoiced'], 2) }}</td></tr>
                    <tr><th>Total Received</th><td>AED {{ number_format($summary['total_received'], 2) }}</td></tr>
                    <tr><th>Total Expenses</th><td>AED {{ number_format($summary['total_expenses'], 2) }}</td></tr>
                    <tr><th>Outstanding Amount</th><td>AED {{ number_format($summary['outstanding_amount'], 2) }}</td></tr>
                    <tr><th>Contract Profit</th><td style="color: {{ $summary['contract_profit'] >= 0 ? '#10b981' : '#ef4444' }}; font-weight:700;">AED {{ number_format($summary['contract_profit'], 2) }}</td></tr>
                    <tr><th>Cash Position</th><td style="color: {{ $summary['cash_position'] >= 0 ? '#10b981' : '#ef4444' }}; font-weight:700;">AED {{ number_format($summary['cash_position'], 2) }}</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card" id="projectIncome">
        <header class="card-head recent-head">
            <h2>Project Income Details ({{ $incomeRows->total() }})</h2>
            <div class="head-actions">
                <form method="GET" action="{{ url()->current() }}#projectIncome" class="recent-filters table-filters">
                    @include('reports.partials.keep-query', ['except' => ['income_search', 'income_payment', 'income_page']])
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="income_search" placeholder="Search by invoice no, client, description..." aria-label="Search project income" value="{{ request('income_search') }}" onchange="this.form.submit()">
                    </label>
                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="income_payment" aria-label="Filter by payment status" onchange="this.form.submit()">
                            <option value="">All Payments</option>
                            @foreach(['Received', 'Partially Received', 'Unpaid'] as $paymentOption)
                                <option value="{{ $paymentOption }}" @selected(request('income_payment') === $paymentOption)>{{ $paymentOption }}</option>
                            @endforeach
                        </select>
                    </span>
                </form>
            </div>
        </header>

        <div class="table-wrap recent-wrap">
            <table class="table cards" id="projIncomeReport">
                <thead>
                    <tr>
                        <th class="rl-no dt-no">Sl No</th>
                        @include('partials.date-sort', ['sortKey' => 'income_sort', 'sortPage' => 'income_page', 'sortAnchor' => 'projectIncome'])
                        @include('partials.column-sort', ['sortKey' => 'income_sort', 'sortPage' => 'income_page', 'sortAnchor' => 'projectIncome', 'sortColumns' => ['invoice_number' => 'Invoice Number', 'description' => 'Description', 'client' => 'Client', 'invoice_amount' => 'Invoice Amount (AED)', 'tax_amount' => 'Tax (AED)', 'invoice_status' => 'Invoice Status', 'payment_status' => 'Payment Status'], 'sortNumbers' => ['invoice_amount', 'tax_amount']])
                    </tr>
                </thead>
                <tbody>
                    @forelse($incomeRows as $row)
                        <tr>
                            <td class="rl-no dt-no">{{ $incomeRows->firstItem() + $loop->index }}</td>
                            <td data-label="Date"><span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $row['date'] }}</span></td>
                            <td data-label="Invoice Number" class="strong">{{ $row['invoice_number'] }}</td>
                            <td data-label="Description" title="{{ $row['description'] }}"><span class="cell-text">{{ $row['description'] }}</span></td>
                            <td data-label="Client" class="strong" title="{{ $row['client'] }}">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($row['client']) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($row['client']) }}</span>
                                    <span class="cell-text">{{ $row['client'] }}</span>
                                </span>
                            </td>
                            <td data-label="Invoice Amount" class="num"><b>{{ number_format($row['invoice_amount'], 2) }}</b></td>
                            <td data-label="Tax (AED)" class="num">{{ number_format($row['tax_amount'], 2) }}</td>
                            <td data-label="Invoice Status"><span class="pill pill-blue"><i></i>{{ $row['invoice_status'] }}</span></td>
                            <td data-label="Payment Status"><span class="pill {{ $row['payment_status'] === 'Received' ? 'pill-green' : ($row['payment_status'] === 'Partially Received' ? 'pill-amber' : 'pill-gray') }}"><i></i>{{ $row['payment_status'] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="ta-c empty">{{ request()->filled('income_search') || request()->filled('income_payment') ? 'No income matches your search.' : 'No invoice activity recorded for this project.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $incomeRows->links() }}
    </section>

    <section class="card" id="projectExpenses">
        <header class="card-head recent-head">
            <h2>Project Expense Details ({{ $expenseRows->total() }})</h2>
            <div class="head-actions">
                <form method="GET" action="{{ url()->current() }}#projectExpenses" class="recent-filters table-filters">
                    @include('reports.partials.keep-query', ['except' => ['expense_search', 'expense_category', 'expense_page']])
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="expense_search" placeholder="Search by expense no, vendor, description..." aria-label="Search project expenses" value="{{ request('expense_search') }}" onchange="this.form.submit()">
                    </label>
                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="expense_category" aria-label="Filter by category" onchange="this.form.submit()">
                            <option value="">All Categories</option>
                            @foreach($detail['category_totals'] as $categoryOption)
                                <option value="{{ $categoryOption['label'] }}" @selected(request('expense_category') === $categoryOption['label'])>{{ $categoryOption['label'] }}</option>
                            @endforeach
                        </select>
                    </span>
                </form>
            </div>
        </header>

        <div style=" display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px;">
            @foreach($detail['category_totals'] as $category)
                <div style="border:1px solid var(--line); border-radius:10px; padding:12px; background:#FAFAFB;">
                    <div style="font-size:11px; color:var(--muted); text-transform: uppercase;">{{ $category['label'] }}</div>
                    <div style="font-size:18px; font-weight:700; margin-top:4px;">AED {{ number_format($category['amount'], 2) }}</div>
                </div>
            @endforeach
        </div>

        <div class="table-wrap recent-wrap" style="margin-top: 12px;">
            <table class="table cards" id="projExpenseReport">
                <thead>
                    <tr>
                        <th class="rl-no dt-no">Sl No</th>
                        @include('partials.date-sort', ['sortKey' => 'expense_sort', 'sortPage' => 'expense_page', 'sortAnchor' => 'projectExpenses'])
                        @include('partials.column-sort', ['sortKey' => 'expense_sort', 'sortPage' => 'expense_page', 'sortAnchor' => 'projectExpenses', 'sortColumns' => ['expense_number' => 'Expense No', 'category' => 'Category', 'description' => 'Description', 'vendor' => 'Vendor / Supplier', 'amount' => 'Amount (AED)', 'tax' => 'Tax (AED)', 'payment_method' => 'Payment Method', 'receipt' => 'Receipt', 'branch' => 'Branch', 'created_by' => 'Created By'], 'sortNumbers' => ['amount', 'tax']])
                    </tr>
                </thead>
                <tbody>
                    @forelse($expenseRows as $row)
                        <tr>
                            <td class="rl-no dt-no">{{ $expenseRows->firstItem() + $loop->index }}</td>
                            <td data-label="Date"><span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $row['date'] }}</span></td>
                            <td data-label="Expense No" class="strong">{{ $row['expense_number'] }}</td>
                            <td data-label="Category">{{ $row['category'] }}</td>
                            <td data-label="Description" title="{{ $row['description'] }}"><span class="cell-text">{{ $row['description'] }}</span></td>
                            <td data-label="Vendor" title="{{ $row['vendor'] }}"><span class="cell-text">{{ $row['vendor'] }}</span></td>
                            <td data-label="Amount (AED)" class="num"><b>{{ number_format($row['amount'], 2) }}</b></td>
                            <td data-label="Tax (AED)" class="num">{{ number_format($row['tax'], 2) }}</td>
                            <td data-label="Payment Method">
                                <span class="pill pill-{{ $row['payment_style'][0] }} src-pill">
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $row['payment_style'][1] }}"/></svg>
                                    {{ $row['payment_method'] }}
                                </span>
                            </td>
                            <td data-label="Receipt">
                                @if($row['receipt'])
                                    <a href="{{ $row['receipt'] }}" target="_blank" rel="noopener" data-attachment-window class="act attach" title="View receipt" aria-label="View receipt for {{ $row['expense_number'] }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-paperclip"/></svg>
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                            <td data-label="Branch">{{ $row['branch'] }}</td>
                            <td data-label="Created By" title="{{ $row['created_by'] }}">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($row['created_by']) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($row['created_by']) }}</span>
                                    <span class="cell-text">{{ $row['created_by'] }}</span>
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="12" class="ta-c empty">{{ request()->filled('expense_search') || request()->filled('expense_category') ? 'No expenses match your search.' : 'No expense records linked to this project.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $expenseRows->links() }}
    </section>

    <section class="card">
        <header class="card-head">
            <h2>
                Project Cost Breakdown
            </h2>
        </header>

        <div style=" display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
            @php
                $costBreakdown = [
                    ['label' => 'Material Costs', 'amount' => collect($expenseRows)->where('category', 'Material Costs')->sum('amount')],
                    ['label' => 'Labour Costs', 'amount' => collect($expenseRows)->where('category', 'Labour Costs')->sum('amount')],
                    ['label' => 'Transportation Costs', 'amount' => collect($expenseRows)->where('category', 'Transportation Costs')->sum('amount')],
                    ['label' => 'Equipment / Tools Costs', 'amount' => collect($expenseRows)->where('category', 'Equipment / Tools Costs')->sum('amount')],
                    ['label' => 'Vendor / Subcontractor Costs', 'amount' => collect($expenseRows)->where('category', 'Vendor / Subcontractor Costs')->sum('amount')],
                    ['label' => 'Other Expenses', 'amount' => collect($expenseRows)->where('category', 'Other Expenses')->sum('amount')],
                ];
            @endphp

            @foreach($costBreakdown as $cost)
                <div style="padding: 14px; border:1px solid var(--line); border-radius:10px; background:#FAFAFB;">
                    <div style="font-size:11px; color:var(--muted); text-transform: uppercase;">{{ $cost['label'] }}</div>
                    <div style="font-size: 20px; font-weight:700; margin-top:6px;">AED {{ number_format($cost['amount'], 2) }}</div>
                </div>
            @endforeach
        </div>
    </section>
</div>
@endsection

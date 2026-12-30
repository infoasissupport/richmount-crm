@extends('layouts.app')

@section('title', 'Financial Reports')
@section('page_id', 'reports')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Reports</span>
@endsection

@section('content')
<section class="page-head rep-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Reports & Analytics</h1>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="{{ route('reports.export', array_merge(['type' => $reportType], request()->query())) }}">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
            <span><span class="lbl-wide">Export </span>Excel</span>
        </a>
        <a class="btn btn-ghost" href="{{ route('reports.pdf', array_merge(['type' => $reportType], request()->query())) }}">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
            <span><span class="lbl-wide">Download </span>PDF</span>
        </a>
    </div>
    {{-- Report Navigation Tabs: part of the header so they stay in view while the report scrolls --}}
    @php
        $reportTabs = [
            'profitability' => ['Project Profitability & Margins', 'trending-up'],
            'vat' => ['UAE FTA VAT 201 Return', 'file-text'],
            'cash' => ['Engineer Cash in Hand Ledgers', 'coins'],
        ];
    @endphp
    <nav class="rep-tabs" aria-label="Report type">
        @foreach($reportTabs as $tabKey => [$tabLabel, $tabIcon])
            <a href="{{ route('reports.index', ['type' => $tabKey]) }}" class="rep-tab {{ $reportType === $tabKey ? 'active' : '' }}" @if($reportType === $tabKey) aria-current="page" @endif>
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $tabIcon }}"/></svg>
                {{ $tabLabel }}
            </a>
        @endforeach
    </nav>
</section>

{{-- layout and the card views below 1200px: .rep-* / #profitList / #vatList / .ledger-* rules in style.css --}}
<div class="dash-scroll">

    @if($reportType === 'profitability')
        @php
            $totalContract = collect($data)->sum('contract_value');
            $totalInvoiced = collect($data)->sum('total_invoiced');
            $totalReceived = collect($data)->sum('total_received');
            $totalExpenses = collect($data)->sum('total_expenses');
            $totalOutstanding = collect($data)->sum('outstanding_amount');
            $totalProfit = collect($data)->sum('net_profit');
        @endphp

        {{-- same look as the dashboard figures (partials/kpi-cards): no icon, the number carries the card's colour --}}
        <section class="kpi-grid five value-colored rep-kpis" aria-label="Project Financial KPIs">
            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($totalContract, 2) }}</span>
                <span class="kpi-label">Contract Amount</span>
            </div>

            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($totalInvoiced, 2) }}</span>
                <span class="kpi-label">Total Invoiced</span>
            </div>

            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($totalReceived, 2) }}</span>
                <span class="kpi-label">Total Received</span>
            </div>

            <div class="kpi static">
                <span class="kpi-value">AED {{ number_format($totalExpenses, 2) }}</span>
                <span class="kpi-label">Total Project Expenses</span>
            </div>

            <div class="kpi static {{ $totalProfit < 0 ? 'is-loss' : '' }}">
                <span class="kpi-value">AED {{ number_format($totalProfit, 2) }}</span>
                <span class="kpi-label">Net Profit</span>
            </div>
        </section>

        <section class="card" id="profitAnalysis">
            <header class="card-head recent-head">
                <h2>Project Job-Costing & Profit Margin Analysis</h2>
                <div class="head-actions">
                    <form method="GET" action="{{ route('reports.index') }}#profitAnalysis" class="recent-filters table-filters">
                        <input type="hidden" name="type" value="profitability">
                        <label class="search-input recent-search">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                            <input type="search" name="search" placeholder="Search by project no, title, client..." aria-label="Search projects" value="{{ $filters['search'] }}" onchange="this.form.submit()">
                        </label>
                        <span class="select-wrap mini with-icon">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                            <select name="branch_id" aria-label="Filter by branch" onchange="this.form.submit()">
                                <option value="">All Branches</option>
                                @foreach($branchOptions as $branchOption)
                                    <option value="{{ $branchOption->id }}" @selected((string) $filters['branch_id'] === (string) $branchOption->id)>{{ $branchOption->name }}</option>
                                @endforeach
                            </select>
                        </span>
                        <span class="select-wrap mini with-icon">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                            <select name="status" aria-label="Filter by status" onchange="this.form.submit()">
                                <option value="">All Status</option>
                                @foreach(\App\Models\Project::STATUS_LABELS as $statusKey => $statusLabel)
                                    <option value="{{ $statusKey }}" @selected($filters['status'] === $statusKey)>{{ $statusLabel }}</option>
                                @endforeach
                            </select>
                        </span>
                    </form>
                </div>
            </header>

            <div class="table-wrap recent-wrap">
                <table class="table report-table" id="profitList">
                    <thead>
                        <tr>
                            <th>Project No</th>
                            <th>Project Title</th>
                            <th>Client</th>
                            <th>Branch</th>
                            <th>Status</th>
                            <th class="num">Contract (AED)</th>
                            <th class="num">Total Invoiced (AED)</th>
                            <th class="num">Total Received (AED)</th>
                            <th class="num">Total Expenses (AED)</th>
                            <th class="num">Outstanding (AED)</th>
                            <th class="num">Net Profit (AED)</th>
                            <th class="num">Profit Margin %</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($projectRows as $row)
                            @php
                                $marginTone = $row['profit_margin'] >= 15 ? 'rep-pos' : ($row['profit_margin'] >= 5 ? 'rep-warn' : 'rep-neg');
                            @endphp
                            <tr>
                                <td class="strong p-no">
                                    <a class="report-project-id" href="{{ route('reports.project', $row['project_id']) }}">
                                        {{ $row['project_number'] }}
                                    </a>
                                </td>
                                <td class="p-title"><b><a class="report-project-name" href="{{ route('reports.project', $row['project_id']) }}">{{ $row['name'] }}</a></b></td>
                                <td class="p-client">{{ $row['client'] }}</td>
                                <td class="p-branch">{{ $row['branch'] }}</td>
                                <td class="p-status"><span class="pill pill-{{ $row['status_tone'] ?? 'gray' }}"><i></i>{{ $row['status'] }}</span></td>
                                <td class="num p-fig p-contract" data-label="Contract">{{ number_format($row['contract_value'], 2) }}</td>
                                <td class="num p-fig p-invoiced" data-label="Invoiced">{{ number_format($row['total_invoiced'], 2) }}</td>
                                <td class="num p-fig p-received" data-label="Received">{{ number_format($row['total_received'], 2) }}</td>
                                <td class="num p-fig p-expenses" data-label="Expenses">{{ number_format($row['total_expenses'], 2) }}</td>
                                <td class="num p-fig p-outstanding" data-label="Outstanding">{{ number_format($row['outstanding_amount'], 2) }}</td>
                                <td class="num p-profit {{ $row['net_profit'] >= 0 ? 'rep-pos' : 'rep-neg' }}" data-label="Net Profit (AED)"><b>{{ number_format($row['net_profit'], 2) }}</b></td>
                                <td class="num p-fig p-margin {{ $marginTone }}" data-label="Margin">
                                    <b>{{ number_format($row['profit_margin'], 2) }}%</b>
                                </td>
                                <td class="ta-c p-act">
                                    <span class="row-actions">
                                        <a class="act view" href="{{ route('reports.project', $row['project_id']) }}" title="View project details" aria-label="View {{ $row['project_number'] }} details">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                        </a>
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="13" class="ta-c empty">No project data available for financial analysis.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $projectRows->links() }}
        </section>

    @elseif($reportType === 'vat')
        {{-- Report 2: UAE FTA VAT Summary --}}
        <section class="card">
            <header class="card-head">
                <h2>Federal Tax Authority (FTA) — VAT 201 Return</h2>
                <span class="pill pill-info">{{ $data['tax_period'] }}</span>
            </header>

            <p class="rep-note">
                Summary of Standard Rated supplies (5% UAE VAT) generated from client tax invoices and input VAT recoverable on commercial project expenses.
            </p>

            <div class="table-wrap recent-wrap">
                <table class="table" id="vatList">
                    <thead>
                        <tr>
                            <th>VAT Return Box</th>
                            <th class="num">Amount (AED)</th>
                            <th class="num">VAT Amount (AED)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="vat-out">
                            <td class="v-box">
                                <b>Box 1: Standard Rated Supplies (Tax Invoices)</b>
                                <small>Output VAT collected on awarded contracting works</small>
                            </td>
                            <td class="num v-amount" data-label="Amount (AED)">{{ number_format($data['standard_rated_supplies'], 2) }}</td>
                            <td class="num v-vat rep-pos" data-label="VAT Amount (AED)">{{ number_format($data['output_vat'], 2) }}</td>
                        </tr>

                        <tr class="vat-in">
                            <td class="v-box">
                                <b>Box 9: Standard Rated Expenses (Purchases & Receipts)</b>
                                <small>Input VAT paid on site materials, fuel, and supplies</small>
                            </td>
                            <td class="num v-amount" data-label="Amount (AED)">{{ number_format($data['standard_rated_expenses'], 2) }}</td>
                            <td class="num v-vat rep-neg" data-label="VAT Amount (AED)">{{ number_format($data['input_vat'], 2) }}</td>
                        </tr>

                        <tr class="vat-net">
                            <td class="v-box">
                                <b>Box 14: Net VAT Payable to Federal Tax Authority</b>
                                <small>(Output VAT minus Input VAT Recoverable)</small>
                            </td>
                            <td class="num v-amount v-empty" data-label="Amount (AED)">—</td>
                            <td class="num v-vat {{ $data['net_vat_payable'] >= 0 ? 'rep-primary' : 'rep-pos' }}" data-label="Net VAT payable">
                                AED {{ number_format($data['net_vat_payable'], 2) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

    @elseif($reportType === 'cash')
        {{-- Report 3: Engineer Cash in Hand Ledgers --}}
        <section class="card" id="cashLedgers">
            <header class="card-head recent-head">
                <h2>Engineer Cash Ledgers ({{ $data->count() }})</h2>
                <div class="head-actions">
                    <form method="GET" action="{{ route('reports.index') }}#cashLedgers" class="recent-filters table-filters">
                        <input type="hidden" name="type" value="cash">
                        <label class="search-input recent-search">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                            <input type="search" name="search" placeholder="Search by engineer name or email..." aria-label="Search engineers" value="{{ $filters['search'] }}" onchange="this.form.submit()">
                        </label>
                        <span class="select-wrap mini with-icon">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                            <select name="branch_id" aria-label="Filter by branch" onchange="this.form.submit()">
                                <option value="">All Branches</option>
                                @foreach($branchOptions as $branchOption)
                                    <option value="{{ $branchOption->id }}" @selected((string) $filters['branch_id'] === (string) $branchOption->id)>{{ $branchOption->name }}</option>
                                @endforeach
                            </select>
                        </span>
                    </form>
                </div>
            </header>
        </section>
        <div class="ledger-list">
            @forelse($data as $engLedger)
                <section class="card">
                    <header class="card-head ledger-head">
                        <div class="ledger-who">
                            <span class="avatar av-{{ \App\Support\Avatar::tone($engLedger['engineer_name']) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($engLedger['engineer_name']) }}</span>
                            <div class="ledger-name">
                                <h2>{{ $engLedger['engineer_name'] }}</h2>
                                <small>{{ $engLedger['branch'] }} &bull; {{ $engLedger['email'] }}</small>
                            </div>
                        </div>

                        <div class="ledger-stats">
                            <div class="ledger-stat">
                                <small>Float Credited</small>
                                <b class="rep-pos">+ AED {{ number_format($engLedger['total_credited'], 2) }}</b>
                            </div>
                            <div class="ledger-stat">
                                <small>Cash Spent</small>
                                <b class="rep-neg">- AED {{ number_format($engLedger['total_spent'], 2) }}</b>
                            </div>
                            <div class="ledger-stat is-balance">
                                <small>Cash in Hand</small>
                                <b>AED {{ number_format($engLedger['current_cash_balance'], 2) }}</b>
                            </div>
                        </div>
                    </header>

                    <div class="table-wrap page recent-wrap">
                        <table class="table ledger-table">
                            <thead>
                                <tr>
                                    <th class="rl-no">Sl No</th>
                                    <th>Entry Type</th>
                                    <th>Date</th>
                                    <th>Reference No</th>
                                    <th>Particulars / Notes</th>
                                    <th class="num">Amount (AED)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($engLedger['history'] as $entry)
                                    @php
                                        [$entryTone, $entryIcon] = match ($entry['type']) {
                                            'transfer_in' => ['green', 'arrow-down'],
                                            'transfer_out' => ['blue', 'arrow-up'],
                                            default => ['amber', 'receipt'],
                                        };
                                        $isCredit = $entry['type'] === 'transfer_in';
                                    @endphp
                                    <tr>
                                        <td class="rl-no l-idx">{{ $engLedger['history']->firstItem() + $loop->index }}</td>
                                        <td class="l-type">
                                            <span class="pill pill-{{ $entryTone }}"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $entryIcon }}"/></svg>{{ $entry['type_label'] }}</span>
                                        </td>
                                        <td class="l-date">
                                            <span class="cell-date">
                                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                                {{ \Carbon\Carbon::parse($entry['date'])->format('d M Y') }}
                                            </span>
                                        </td>
                                        <td class="strong l-ref">{{ $entry['reference'] }}</td>
                                        <td class="l-notes" title="{{ $entry['notes'] }}">{{ $entry['notes'] }}</td>
                                        <td class="num l-amount {{ $isCredit ? 'rep-pos' : 'rep-neg' }}">
                                            <b>{{ $isCredit ? '+' : '-' }} {{ number_format($entry['amount'], 2) }}</b>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="ta-c empty">No transactions recorded in ledger.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $engLedger['history']->links() }}
                </section>
            @empty
                <section class="card">
                    <div class="rep-empty">{{ filled($filters['search']) || filled($filters['branch_id']) ? 'No engineers match your search.' : 'No engineers found in system.' }}</div>
                </section>
            @endforelse
        </div>
    @endif
</div>
@endsection

@extends('layouts.app')

@section('title', 'Expenses')
@section('page_id', 'expenses')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Expenses</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        <h1>Expenses</h1>
    </div>
    <div class="page-actions">
        @can('transfers.create')
        <button class="btn btn-ghost" type="button" onclick="openTransferModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
            New Transfer
        </button>
        @endcan

        @can('payments.create')
        <button class="btn btn-ghost" type="button" onclick="openCustomerPaymentModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-coins"/></svg>
            Customer Payment
        </button>
        @endcan

        @can('expenses.approve')
        <a class="btn btn-ghost" href="{{ route('vehicles.index') }}">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-settings"/></svg>
            Manage Vehicles
        </a>
        @endcan

        @can('expenses.create')
        <button class="btn btn-primary" type="button" onclick="openExpenseModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-scan"/></svg>
            Add Expense / Scan Receipt
        </button>
        @endcan
    </div>
</section>

<div class="dash-scroll">
    {{-- Key Figures --}}
    <section class="kpi-grid four" id="kpis" aria-label="Key figures">
        <div class="kpi static">
            <span class="kpi-top">
                <span class="kpi-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-coins"/></svg>
                </span>
            </span>
            <span class="kpi-value">AED {{ number_format($kpis['cash_in_hand'], 2) }}</span>
            <span class="kpi-label">Cash in Hand</span>
            <span class="kpi-note">Across all engineers</span>
        </div>

        <div class="kpi static">
            <span class="kpi-top">
                <span class="kpi-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-wallet"/></svg>
                </span>
            </span>
            <span class="kpi-value">AED {{ number_format($kpis['cash_expense'], 2) }}</span>
            <span class="kpi-label">Cash Expenses</span>
            <span class="kpi-note">Petty cash spent</span>
        </div>

        <div class="kpi static">
            <span class="kpi-top">
                <span class="kpi-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-credit-card"/></svg>
                </span>
            </span>
            <span class="kpi-value">AED {{ number_format($kpis['card_expense'], 2) }}</span>
            <span class="kpi-label">Card Expenses</span>
            <span class="kpi-note">Company cards</span>
        </div>

        <div class="kpi static">
            <span class="kpi-top">
                <span class="kpi-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
                </span>
            </span>
            <span class="kpi-value">AED {{ number_format($kpis['transfers'], 2) }}</span>
            <span class="kpi-label">Total Transfers</span>
            <span class="kpi-note">Accountant float disbursed</span>
        </div>
    </section>

    {{-- Expense History: same layout as the dashboard's Recent Leads table (search + icon filters, avatar cells, cards on mobile) --}}
    <section class="card" id="expensesTable">
        <header class="card-head recent-head">
            <h2>Expense History</h2>
            <div class="head-actions">
                <form method="GET" action="{{ route('expenses.index') }}" id="expenseFilterForm" class="recent-filters">
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="search" id="expenseSearch" placeholder="Search by expense no, vendor, engineer..." aria-label="Search expenses" value="{{ request('search') }}" onchange="document.getElementById('expenseFilterForm').submit()">
                    </label>

                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="tab" id="expenseTab" aria-label="Filter expenses" onchange="document.getElementById('expenseFilterForm').submit()">
                            @foreach([
                                'all' => 'All Expenses',
                                'pending' => 'Pending',
                                'approved' => 'Approved / Cleared',
                                'rejected' => 'Rejected',
                                'cash' => 'Cash Only',
                                'card' => 'Card Only',
                            ] as $tKey => $tLabel)
                                <option value="{{ $tKey }}" {{ $tab === $tKey ? 'selected' : '' }}>{{ $tLabel }}</option>
                            @endforeach
                        </select>
                    </span>
                </form>
            </div>
        </header>

        @php
            $initials = fn ($name) => \App\Support\Avatar::initials($name);
            $avTone = fn ($name) => \App\Support\Avatar::tone($name);
        @endphp

        <div class="table-wrap">
            <table class="table cards" id="expenseHistoryTable">
                <thead>
                    <tr>
                        <th>Sl No</th>
                        <th>Exp No</th>
                        <th>Submitted By</th>
                        <th>Project</th>
                        <th>Vendor</th>
                        <th>Type</th>
                        <th class="num">Amount (AED)</th>
                        <th>Status</th>
                        <th>
                            Date
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-down"/></svg>
                        </th>
                        <th class="ta-c">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($expenses as $exp)
                        @php
                            $canEditExpense = auth()->user()->can('update', $exp);
                            $receiptUrl = $exp->receipt_file ? asset('storage/' . $exp->receipt_file) : null;
                        @endphp
                        <tr @if($canEditExpense) class="clickable" title="Click to edit {{ $exp->expense_number }}" data-expense='@json($exp->editPayload())' @endif>
                            <td class="dt-no" data-label="Sl No">{{ $loop->iteration + ($expenses->currentPage() - 1) * $expenses->perPage() }}</td>
                            <td class="strong" data-label="">{{ $exp->expense_number }}</td>
                            <td data-label="Submitted By">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ $avTone($exp->user->name) }}" aria-hidden="true">{{ $initials($exp->user->name) }}</span>
                                    <span class="cell-text">
                                        {{ $exp->user->name }}
                                        <small>{{ $exp->branch?->name ?? '—' }}</small>
                                    </span>
                                </span>
                            </td>
                            <td data-label="Project">
                                <span class="cell-text">
                                    @if($exp->project)
                                        <a href="{{ route('projects.show', $exp->project) }}" class="rl-link">{{ $exp->project->project_number }}</a>
                                    @else
                                        <span style="color: var(--muted);">General / Overhead</span>
                                    @endif
                                    <small>{{ ucfirst($exp->category) }}{{ $exp->vehicle ? ' · ' . $exp->vehicle->registration_number : '' }}</small>
                                </span>
                            </td>
                            <td data-label="Vendor" title="{{ $exp->description }}">
                                <span class="cell-text">
                                    {{ $exp->vendor_name ?: '—' }}
                                    @if($exp->bill_number)<small>Ref {{ $exp->bill_number }}</small>@endif
                                </span>
                            </td>
                            <td data-label="Type">
                                <span class="pill pill-{{ $exp->type === 'cash' ? 'blue' : 'purple' }} src-pill">
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $exp->type === 'cash' ? 'wallet' : 'credit-card' }}"/></svg>
                                    {{ ucfirst($exp->type) }}
                                </span>
                            </td>
                            <td class="num" data-label="Amount (AED)">
                                <b>{{ number_format($exp->grand_total, 2) }}</b>
                            </td>
                            <td data-label="Status">
                                <span class="pill pill-{{ $exp->statusTone() }}" title="{{ $exp->rejection_reason }}"><i></i>{{ ucfirst($exp->status) }}</span>
                            </td>
                            <td data-label="Date">
                                <span class="cell-date">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                    {{ $exp->date->format('d M Y') }}
                                </span>
                            </td>
                            <td class="ta-c cell-act">
                                <span class="row-actions">
                                    @if($receiptUrl)
                                        <a href="{{ $receiptUrl }}" target="_blank" class="act view" title="View Receipt" aria-label="View receipt for {{ $exp->expense_number }}">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                        </a>
                                    @endif
                                    @if($canEditExpense)
                                        <button type="button" class="act edit" title="Edit Expense" aria-label="Edit {{ $exp->expense_number }}" data-edit-expense>
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                        </button>
                                    @endif
                                    @if(!$receiptUrl && !$canEditExpense)
                                        <span style="color: var(--muted);">—</span>
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="empty" colspan="10" style="padding: 24px; text-align: center; color: var(--muted);">
                                {{ request('search') || $tab !== 'all' ? 'No expenses match your search criteria.' : 'No expenses recorded yet.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- outside the scrolling table box, so it stays pinned under the rows --}}
        @if($expenses->total() > 0)
            {{ $expenses->withQueryString()->links() }}
        @endif
    </section>

    {{-- Internal Transfers Table --}}
    <section class="card" id="transfersTable" >
        <header class="card-head">
            <h2>
                <span class="head-ic">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
                </span>
                Internal Transfers
            </h2>
            @can('transfers.create')
            <button class="btn btn-primary btn-sm" type="button" onclick="openTransferModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                New Transfer
            </button>
            @endcan
        </header>


        <div class="table-wrap">
            <table class="table" style="font-size: 11.5px;">
                <thead>
                    <tr>
                        <th>Transfer No</th>
                        <th>Date</th>
                        <th>From Account</th>
                        <th>Recipient Engineer</th>
                        <th>Method</th>
                        <th class="num">Amount (AED)</th>
                        <th>Status</th>
                        <th class="ta-c">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transfers as $tr)
                        <tr>
                            <td class="strong">{{ $tr->transfer_number }}</td>
                            <td>{{ $tr->date->format('d M Y') }}</td>
                            <td>{{ $tr->fromUser?->name ?? 'Main Company Cash' }}</td>
                            <td><b>{{ $tr->toUser->name }}</b></td>
                            <td>{{ ucfirst(str_replace('_', ' ', $tr->payment_method)) }}</td>
                            <td class="num"><b>{{ number_format($tr->amount, 2) }}</b></td>
                            <td><span class="pill pill-{{ $tr->statusTone() }}">{{ ucfirst($tr->status) }}</span></td>
                            <td class="ta-c">
                                @if($tr->status === 'pending')
                                    @can('transfers.approve')
                                        <div style="display: flex; gap: 4px; justify-content: center;">
                                            <form action="{{ route('finance.transfers.approve', $tr) }}" method="POST" style="display:inline;">
                                                @csrf
                                                <button class="btn btn-success btn-sm" type="submit">Approve</button>
                                            </form>
                                            <button class="btn btn-ghost btn-sm" type="button" onclick="openRejectTransferModal({{ json_encode($tr) }})">Reject</button>
                                            @can('transfers.edit')
                                                <button class="act edit" type="button" onclick="openEditTransferModal({{ json_encode($tr) }})" title="Edit Transfer">
                                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                                </button>
                                            @endcan
                                        </div>
                                    @else
                                        <span class="lock-note" style="color: var(--muted); font-size: 11px;">
                                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-lock"/></svg>
                                            Pending Approval
                                        </span>
                                    @endcan
                                @else
                                    <span style="color: var(--muted);">&mdash;</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" style="text-align: center; color: var(--muted); padding: 20px;">
                                No internal transfers recorded.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Two-col grid: Left (Cash in Hand by Engineer), Right (Customer Payments) --}}
    <div class="two-col" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
        {{-- Cash in Hand by Engineer --}}
        <section class="card" id="cashTable">
            <header class="card-head">
                <h2>
                    <span class="head-ic">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-coins"/></svg>
                    </span>
                    Cash in Hand by Engineer
                </h2>
            </header>

            <div class="table-wrap">
                <table class="table" style="font-size: 11.5px;">
                    <thead>
                        <tr>
                            <th>Engineer</th>
                            <th>Branch</th>
                            <th>Zoho Petty Cash</th>
                            <th class="num">Balance (AED)</th>
                            <th class="ta-c">Ledger</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($engineers as $eng)
                            <tr>
                                <td><b>{{ $eng->name }}</b></td>
                                <td><span class="pill pill-gray">{{ $eng->branch->short_name }}</span></td>
                                <td><small style="color: var(--muted);">{{ $eng->zoho_petty_cash_account_id ?: 'Default' }}</small></td>
                                <td class="num"><b>AED {{ number_format($eng->cash_balance, 2) }}</b></td>
                                <td class="ta-c">
                                    <button class="act view" type="button" onclick="showLedger({{ $eng->id }}, '{{ addslashes($eng->name) }}')" title="View Ledger">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Customer Payments Received --}}
        <section class="card" id="paymentsTable">
            <header class="card-head">
                <h2>
                    <span class="head-ic">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-wallet"/></svg>
                    </span>
                    Customer Payments
                </h2>
            </header>

            <div class="table-wrap">
                <table class="table" style="font-size: 11.5px;">
                    <thead>
                        <tr>
                            <th>Ref</th>
                            <th>Date</th>
                            <th>Customer / Project</th>
                            <th>Method</th>
                            <th class="num">Amount (AED)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($payments as $pay)
                            <tr>
                                <td class="strong">{{ $pay->payment_reference }}</td>
                                <td>{{ $pay->payment_date->format('d M Y') }}</td>
                                <td>
                                    <b>{{ $pay->invoice?->client_name ?? 'Client' }}</b><br>
                                    <small style="color: var(--muted);">{{ $pay->invoice?->project?->project_number }}</small>
                                </td>
                                <td>{{ ucfirst(str_replace('_', ' ', $pay->payment_method)) }}</td>
                                <td class="num"><b>{{ number_format($pay->amount, 2) }}</b></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--muted); padding: 20px;">
                                    No customer payments recorded in this period.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>

@php
    $selectedExpenseProjectId = request('project_id');
@endphp

@include('expenses.partials.form-modal', [
    'projectContext' => null,
    'openProjects' => $openProjects,
    'selectedProjectId' => $selectedExpenseProjectId,
    'autoOpen' => request()->query('new') === '1',
])

{{-- New Transfer Modal --}}
<div class="modal-wrap" id="transferModal" style="display: none;">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="transferModalTitle">
        <div class="modal-head">
            <div>
                <h3 id="transferModalTitle">Internal Petty Cash Transfer</h3>
                <p>Disburse petty cash float to project engineer</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeTransferModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form action="{{ route('transfers.store') }}" method="POST">
            @csrf
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field span-2">
                        <label class="label req" for="trToUser">Recipient Engineer</label>
                        <select class="select" id="trToUser" name="to_user_id" required>
                            @foreach($engineers as $eng)
                                <option value="{{ $eng->id }}">{{ $eng->name }} (Balance: AED {{ number_format($eng->cash_balance, 2) }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field span-2">
                        <label class="label req" for="trAmt">Transfer Amount (AED)</label>
                        <input class="input" id="trAmt" name="amount" type="number" step="1" min="1" required placeholder="e.g. 5000">
                    </div>

                    <div class="field">
                        <label class="label req" for="trMethod">Method</label>
                        <select class="select" id="trMethod" name="payment_method" required>
                            <option value="cash">Cash in Envelope</option>
                            <option value="bank_transfer">Direct Bank Transfer</option>
                            <option value="cheque">Company Cheque</option>
                        </select>
                    </div>

                    <div class="field">
                        <label class="label" for="trRef">Reference Number</label>
                        <input class="input" id="trRef" name="reference_number" type="text" placeholder="e.g. CHQ-9902">
                    </div>

                    <div class="field span-2">
                        <label class="label" for="trNotes">Notes & Remarks</label>
                        <textarea class="textarea" id="trNotes" name="notes" rows="2" placeholder="Weekly petty cash replenishment..."></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeTransferModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Submit Transfer
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Reject Transfer Modal --}}
<div class="modal-wrap" id="rejectTransferModal" style="display: none;">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="rejectTrTitle">
        <div class="modal-head">
            <div>
                <h3 id="rejectTrTitle">Reject Transfer</h3>
                <p>Provide revision reason to engineer</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeRejectTransferModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form id="rejectTransferForm" action="" method="POST">
            @csrf
            <div class="modal-body">
                <div class="field">
                    <label class="label req" for="trReason">Rejection Reason</label>
                    <textarea class="textarea" id="trReason" name="reason" rows="3" required placeholder="e.g. Previous cash float of AED 4,500 must be cleared first before issuing new transfer."></textarea>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeRejectTransferModal()">Cancel</button>
                <button class="btn btn-primary" type="submit" style="background: var(--danger, #dc2626);">
                    Reject Transfer
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Engineer Cash Ledger Modal --}}
<div class="modal-wrap" id="ledgerModal" style="display: none;">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="ledgerModalTitle">
        <div class="modal-head">
            <div>
                <h3 id="ledgerModalTitle">Cash in Hand Ledger</h3>
                <p id="ledgerModalSub">Running cash balance ledger</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeLedgerModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <div class="modal-body">
            <div class="table-wrap">
                <table class="table" style="font-size: 11.5px;">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Transaction</th>
                            <th>Reference</th>
                            <th>Description</th>
                            <th class="num">In (AED)</th>
                            <th class="num">Out (AED)</th>
                        </tr>
                    </thead>
                    <tbody id="ledgerBody">
                        <tr><td colspan="6" style="text-align: center; color: var(--muted); padding: 20px;">Loading ledger...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="modal-foot">
            <button class="btn btn-primary" type="button" onclick="closeLedgerModal()">Close</button>
        </div>
    </div>
</div>

<script>
    // Expense History: clicking an editable row (or its pencil button) opens the shared Edit Expense popup
    document.getElementById('expenseHistoryTable')?.addEventListener('click', function (event) {
        const row = event.target.closest('tr[data-expense]');
        if (!row) return;
        const isEditButton = event.target.closest('[data-edit-expense]');
        if (!isEditButton && event.target.closest('a, button, form, input, select, textarea')) return;
        openEditExpenseModal(JSON.parse(row.dataset.expense));
    });

    function openTransferModal() {
        document.getElementById('transferModal').style.display = 'grid';
    }
    function closeTransferModal() {
        document.getElementById('transferModal').style.display = 'none';
    }

    function openRejectTransferModal(transfer) {
        document.getElementById('rejectTransferForm').action = '/finance/transfers/' + transfer.id + '/reject';
        document.getElementById('rejectTransferModal').style.display = 'grid';
    }
    function closeRejectTransferModal() {
        document.getElementById('rejectTransferModal').style.display = 'none';
    }

    function showLedger(userId, userName) {
        document.getElementById('ledgerModalTitle').textContent = 'Cash in Hand Ledger · ' + userName;
        document.getElementById('ledgerBody').innerHTML = '<tr><td colspan="6" style="text-align: center; color: var(--muted); padding: 20px;">Loading ledger...</td></tr>';
        document.getElementById('ledgerModal').style.display = 'grid';

        fetch('/expenses/ledger/' + userId, {
            headers: { 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(data => {
            var tbody = document.getElementById('ledgerBody');
            if (!data.ledger || !data.ledger.entries || data.ledger.entries.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: var(--muted); padding: 20px;">No cash ledger transactions recorded yet. Balance: AED ' + (data.ledger ? data.ledger.current_balance : 0).toLocaleString() + '</td></tr>';
                return;
            }
            var html = '';
            data.ledger.entries.forEach(function (e) {
                html += '<tr>' +
                    '<td>' + e.date + '</td>' +
                    '<td><b>' + e.type + '</b></td>' +
                    '<td>' + e.ref + '</td>' +
                    '<td>' + e.description + '</td>' +
                    '<td class="num" style="color:green;">' + (e.in > 0 ? '+ ' + e.in.toFixed(2) : '&mdash;') + '</td>' +
                    '<td class="num" style="color:red;">' + (e.out > 0 ? '- ' + e.out.toFixed(2) : '&mdash;') + '</td>' +
                '</tr>';
            });
            tbody.innerHTML = html;
        })
        .catch(err => {
            document.getElementById('ledgerBody').innerHTML = '<tr><td colspan="6" style="text-align: center; color: red;">Failed to load ledger.</td></tr>';
        });
    }

    function closeLedgerModal() {
        document.getElementById('ledgerModal').style.display = 'none';
    }
</script>
@endsection

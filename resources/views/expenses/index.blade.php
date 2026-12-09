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
        @include('partials.page-back')
        <h1>Expenses</h1>
    </div>
    <div class="page-actions">
        @can('transfers.create')
        <button class="btn btn-ghost" type="button" onclick="openTransferModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
            New Transfer
        </button>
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
    <section class="kpi-grid four value-colored" id="kpis" aria-label="Key figures">
        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($kpis['cash_in_hand'], 2) }}</span>
            <span class="kpi-label">Cash in Hand</span>
            <span class="kpi-note">Across all engineers</span>
        </div>

        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($kpis['cash_expense'], 2) }}</span>
            <span class="kpi-label">Cash Expenses</span>
            <span class="kpi-note">Petty cash spent</span>
        </div>

        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($kpis['card_expense'], 2) }}</span>
            <span class="kpi-label">Card Expenses</span>
            <span class="kpi-note">Company cards</span>
        </div>

        <div class="kpi static">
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
                        <tr class="clickable" title="Click to {{ $canEditExpense ? 'edit' : 'view' }} {{ $exp->expense_number }}" data-expense-view='@json($exp->viewPayload())' @if($canEditExpense) data-expense='@json($exp->editPayload())' @endif>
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
                                    <button type="button" class="act view" title="View Expense" aria-label="View {{ $exp->expense_number }}" data-view-expense>
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    </button>
                                    @if($canEditExpense)
                                        <button type="button" class="act edit" title="Edit Expense" aria-label="Edit {{ $exp->expense_number }}" data-edit-expense>
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                        </button>
                                    @endif
                                    @if($receiptUrl)
                                        <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" class="act attach" title="View Attachment" aria-label="View attachment for {{ $exp->expense_number }}">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-paperclip"/></svg>
                                        </a>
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
            @if(auth()->user()->can('transfers.create') && ! auth()->user()->isAccountant())
            <button class="btn btn-primary btn-sm" type="button" onclick="openTransferModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                New Transfer
            </button>
            @endif
        </header>

        @if($transfersAwaitingMyApproval->isNotEmpty())
            <div class="info-box" style="margin: 0 0 12px; grid-column: auto;">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                <span>
                    <b>{{ $transfersAwaitingMyApproval->count() }} {{ Str::plural('transfer', $transfersAwaitingMyApproval->count()) }} awaiting your approval</b>
                    (AED {{ number_format($transfersAwaitingMyApproval->sum('amount'), 2) }}). Approve to send it to the Accountant for final verification, or reject to cancel it.
                </span>
            </div>
        @endif

        <div class="table-wrap">
            <table class="table" style="font-size: 11.5px;">
                <thead>
                    <tr>
                        <th>Transfer No</th>
                        <th>Date</th>
                        <th>Sender</th>
                        <th>Receiver Engineer</th>
                        <th>Method</th>
                        <th class="num">Amount (AED)</th>
                        <th>Status</th>
                        <th class="ta-c">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transfers as $tr)
                        @php
                            $transferDetails = $tr->detailsPayload(auth()->user());
                            $needsMyAction = collect($transferDetails['can'])->except('edit')->contains(true) && $tr->status !== 'approved';
                        @endphp
                        <tr class="clickable" title="Click to view {{ $tr->transfer_number }}" data-transfer='@json($transferDetails)' onclick="onTransferRowClick(event, this)" @if($needsMyAction) style="background: var(--amber-soft, #fff7e6);" @endif>
                            <td class="strong">{{ $tr->transfer_number }}</td>
                            <td>{{ $tr->date->format('d M Y') }}</td>
                            <td>{{ $transferDetails['from'] }}</td>
                            <td><b>{{ $tr->toUser->name }}</b></td>
                            <td>{{ ucfirst(str_replace('_', ' ', $tr->payment_method)) }}</td>
                            <td class="num">
                                <b>{{ number_format($tr->amount, 2) }}</b>
                                @if($tr->wasCorrected())
                                    <div
                                        style="font-size: 10px; color: var(--muted);"
                                        title="Corrected by {{ $tr->correctedBy?->name }} on {{ $tr->corrected_at?->format('d M Y, h:i A') }}: {{ $tr->correction_reason }}"
                                        @if($tr->corrected_at)
                                            data-local-dt-iso="{{ $tr->corrected_at->toIso8601String() }}"
                                            data-local-dt-title="Corrected by {{ $tr->correctedBy?->name }} on {dt}: {{ $tr->correction_reason }}"
                                        @endif
                                    >
                                        was <s>{{ number_format($tr->original_amount, 2) }}</s>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="pill pill-{{ $tr->statusTone() }}">{{ $tr->statusLabel() }}</span>
                                @if($needsMyAction)
                                    <div style="font-size: 10px; color: var(--amber, #b97508); font-weight: 600; margin-top: 2px;">Your action needed</div>
                                @endif
                            </td>
                            <td class="ta-c">
                                <button class="btn btn-ghost btn-sm" type="button" onclick='openTransferDetails(@json($transferDetails))' title="View details{{ $needsMyAction ? ' & take action' : '' }}" aria-label="View {{ $tr->transfer_number }}">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    {{ $needsMyAction ? 'View & Action' : 'View' }}
                                </button>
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
        {{ $transfers->links() }}
    </section>

    {{-- Cash in Hand by Engineer (full width) --}}
    <div>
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
                        @foreach($engineerBalances as $eng)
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
            {{ $engineerBalances->links() }}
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
        @php
            // Accounts and Admins allocate cash from the Main Float / Company; engineers transfer their own cash.
            $isCashAllocationForm = ! auth()->user()->isEngineer();
        @endphp
        <div class="modal-head">
            <div>
                <h3 id="transferModalTitle">{{ $isCashAllocationForm ? 'Engineer Cash Allocation' : 'Engineer Cash Transfer' }}</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeTransferModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form action="{{ route('transfers.store') }}" method="POST">
            @csrf
            <div class="modal-body">
                @if($isCashAllocationForm)
                    <div class="info-box" style="margin-bottom: 12px;">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-shield"/></svg>
                        <span>The engineer must confirm receipt before the cash is added to their petty cash balance.</span>
                    </div>
                @endif
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="trFromUser">{{ $isCashAllocationForm ? 'Transfer From' : 'Transfer From (Sender Engineer)' }}</label>
                        <select class="select" id="trFromUser" name="from_user_id" onchange="onTransferSenderChange()" @unless($isCashAllocationForm) required @endunless>
                            @if($isCashAllocationForm)
                                <option value="" selected>Main Float / Company</option>
                            @else
                                @foreach($engineers as $eng)
                                    <option value="{{ $eng->id }}" @selected(old('from_user_id', auth()->id()) == $eng->id)>{{ $eng->name }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>

                    <div class="field">
                        <label class="label req" for="trToUser">{{ $isCashAllocationForm ? 'Transfer To' : 'Transfer To (Receiver Engineer)' }}</label>
                        <select class="select" id="trToUser" name="to_user_id" required>
                            <option value="" disabled @selected(! old('to_user_id'))>Select Engineer</option>
                            @foreach($transferRecipients as $eng)
                                <option value="{{ $eng->id }}" @selected(old('to_user_id') == $eng->id)>{{ $eng->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field">
                        <label class="label req" for="trAmt">Transfer Amount (AED)</label>
                        <input class="input" id="trAmt" name="amount" type="number" step="0.01" min="1" required placeholder="Enter amount" value="{{ old('amount') }}">
                    </div>

                    <div class="field">
                        <label class="label req" for="trMethod">Transfer Method</label>
                        <select class="select" id="trMethod" name="payment_method" required>
                            <option value="cash" @selected(old('payment_method') === 'cash')>Cash in Envelope</option>
                            <option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>Direct Bank Transfer</option>
                            <option value="cheque" @selected(old('payment_method') === 'cheque')>Company Cheque</option>
                        </select>
                    </div>

                    <div class="field span-2">
                        <label class="label" for="trNotes">Notes & Remarks</label>
                        <textarea class="textarea" id="trNotes" name="notes" rows="2" placeholder="Enter transfer details...">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeTransferModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    {{ $isCashAllocationForm ? 'Send to Engineer' : 'Submit Transfer' }}
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Internal Transfer details + approve / reject / verify / adjust popups --}}
@include('transfers.partials.modals')

{{-- View Expense Modal (read-only details, filled by openExpenseViewModal) --}}
<div class="modal-wrap" id="expenseViewModal" style="display: none;" onclick="if(event.target === this) closeExpenseViewModal()">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="expenseViewTitle">
        <div class="modal-head">
            <div class="exp-view-head">
                <h3 id="expenseViewTitle">Expense</h3>
                <span id="expenseViewStatus" class="pill"></span>
            </div>
            <button class="icon-btn" type="button" onclick="closeExpenseViewModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <p id="expenseViewReason" class="exp-view-reason" hidden></p>
            <div id="expenseViewSections"></div>
        </div>
        <div class="modal-foot">
            <a id="expenseViewAttachment" class="btn btn-ghost" href="#" target="_blank" rel="noopener" hidden>
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-paperclip"/></svg>
                View Attachment
            </a>
            <button class="btn btn-primary" type="button" onclick="closeExpenseViewModal()">Close</button>
        </div>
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
    // Expense History: View button → details popup, Edit button → edit popup,
    // clicking anywhere else on the row → edit when the expense can still be edited, otherwise view.
    document.getElementById('expenseHistoryTable')?.addEventListener('click', function (event) {
        const row = event.target.closest('tr[data-expense-view]');
        if (!row) return;
        if (event.target.closest('[data-view-expense]')) { openExpenseViewModal(row); return; }
        if (event.target.closest('[data-edit-expense]')) { openEditExpenseModal(JSON.parse(row.dataset.expense)); return; }
        if (event.target.closest('a, button, form, input, select, textarea')) return;
        if (row.dataset.expense) openEditExpenseModal(JSON.parse(row.dataset.expense));
        else openExpenseViewModal(row);
    });

    // Fills the read-only View Expense popup (textContent only — values come from the database).
    function openExpenseViewModal(row) {
        const data = JSON.parse(row.dataset.expenseView);
        const el = (tag, cls, text) => {
            const node = document.createElement(tag);
            if (cls) node.className = cls;
            if (text !== undefined && text !== null) node.textContent = text;
            return node;
        };

        document.getElementById('expenseViewTitle').textContent = data.expense_number;
        const status = document.getElementById('expenseViewStatus');
        status.className = 'pill pill-' + data.status_tone;
        status.replaceChildren(el('i'), document.createTextNode(data.status));

        const reason = document.getElementById('expenseViewReason');
        reason.hidden = !data.rejection_reason;
        reason.textContent = data.rejection_reason ? 'Rejected: ' + data.rejection_reason : '';

        const body = document.getElementById('expenseViewSections');
        body.replaceChildren();
        Object.entries(data.sections || {}).forEach(([title, rows]) => {
            const section = el('div', 'exp-view-sec');
            section.appendChild(el('div', 'form-sec', title));
            const grid = el('dl', 'exp-view-grid');
            rows.forEach(([label, value]) => {
                const item = el('div', 'exp-view-item');
                item.appendChild(el('dt', null, label));
                item.appendChild(el('dd', null, value));
                grid.appendChild(item);
            });
            section.appendChild(grid);
            body.appendChild(section);
        });

        if (data.items && data.items.length) {
            const section = el('div', 'exp-view-sec');
            section.appendChild(el('div', 'form-sec', 'Line Items'));
            const wrap = el('div', 'exp-view-items');
            const table = el('table', 'table');
            const head = el('tr');
            ['Description', 'Qty', 'Rate', 'Gross', 'VAT', 'Amount'].forEach((h, i) => head.appendChild(el('th', i ? 'num' : null, h)));
            table.appendChild(el('thead')).appendChild(head);
            const tbody = table.appendChild(el('tbody'));
            data.items.forEach(item => {
                const tr = el('tr');
                tr.appendChild(el('td', null, item.description));
                [item.quantity, item.rate, item.gross, item.vat, item.amount].forEach(v => tr.appendChild(el('td', 'num', v)));
                tbody.appendChild(tr);
            });
            wrap.appendChild(table);
            section.appendChild(wrap);
            body.appendChild(section);
        }

        const totals = el('div', 'exp-view-totals');
        [['Subtotal', data.totals.subtotal], [data.totals.vat_label, data.totals.vat], ['Total', data.totals.total]].forEach(([label, value], i) => {
            const line = el('div', i === 2 ? 'grand' : null);
            line.appendChild(el('span', null, label));
            line.appendChild(el('b', null, value));
            totals.appendChild(line);
        });
        body.appendChild(totals);

        if (data.description) {
            const section = el('div', 'exp-view-sec');
            section.appendChild(el('div', 'form-sec', 'Notes'));
            section.appendChild(el('p', 'exp-view-note', data.description));
            body.appendChild(section);
        }

        const attach = document.getElementById('expenseViewAttachment');
        attach.hidden = !data.receipt_url;
        if (data.receipt_url) attach.href = data.receipt_url;

        document.getElementById('expenseViewModal').style.display = 'grid';
    }

    function closeExpenseViewModal() {
        document.getElementById('expenseViewModal').style.display = 'none';
    }

    function openTransferModal() {
        document.getElementById('transferModal').style.display = 'grid';
        onTransferSenderChange();
    }

    @if($errors->hasAny(['from_user_id', 'to_user_id']))
    document.addEventListener('DOMContentLoaded', openTransferModal);
    @endif

    // Stop the sender being picked as their own receiver.
    function onTransferSenderChange() {
        const sender = document.getElementById('trFromUser');
        const receiver = document.getElementById('trToUser');

        Array.from(receiver.options).forEach(function (option) {
            if (!option.value) return;
            option.hidden = option.disabled = option.value === sender.value;
        });
        if (receiver.value && receiver.value === sender.value) {
            receiver.value = '';
        }
    }
    function closeTransferModal() {
        document.getElementById('transferModal').style.display = 'none';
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

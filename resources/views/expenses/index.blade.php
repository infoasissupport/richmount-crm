@extends('layouts.app')

@section('title', 'Expenses')
@section('page_id', 'expenses')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Expenses</span>
@endsection

@section('content')
@php
    $overduePendingTransfers = auth()->user()->overduePendingTransfers();
    $isTransferLocked = $overduePendingTransfers->isNotEmpty();
@endphp
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Expenses</h1>
    </div>
    <div class="page-actions">
        @if(auth()->user()->can('transfers.create') && ! $isTransferLocked)
        <button class="btn btn-ghost" type="button" onclick="openTransferModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
            New Transfer
        </button>
        @endif

        @if(auth()->user()->can('expenses.create') && ! $isTransferLocked)
        <button class="btn btn-primary" type="button" onclick="openExpenseModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-scan"/></svg>
            Add Expense<span class="lbl-extra"> / Scan Receipt</span>
        </button>
        @endif
    </div>
</section>

<div class="dash-scroll">
    @if($isTransferLocked)
        <div id="transferLockBanner" style="background: #FEF2F2; border: 1px solid #FCA5A5; color: #991B1B; padding: 14px 16px; border-radius: 12px; margin-bottom: 16px; display: flex; align-items: flex-start; gap: 12px;">
            <svg class="ic" style="flex: none; margin-top: 2px; color: #DC2626;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
            <div style="font-size: 13px; line-height: 1.45;">
                <strong style="display: block; font-size: 13.5px; margin-bottom: 2px;">Account Actions Locked (24-Hour Transfer Approval Overdue)</strong>
                You have {{ $overduePendingTransfers->count() }} pending internal {{ Str::plural('transfer', $overduePendingTransfers->count()) }}
                (<b>{{ $overduePendingTransfers->pluck('transfer_number')->implode(', ') }}</b>) awaiting your confirmation for more than 24 hours.
                Other actions are locked until you approve or reject {{ Str::plural('it', $overduePendingTransfers->count()) }} in
                <a href="#transfersTable" style="color: #991B1B; text-decoration: underline; font-weight: 700;">Internal Transfers</a> below.
            </div>
        </div>
    @endif
    {{-- Key Figures --}}
    <section class="kpi-grid four value-colored" id="kpis" aria-label="Key figures">
        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($kpis['cash_in_hand'], 2) }}</span>
            {{-- engineers and estimation users see their own float; accounts/admins see all staff plus their own balance --}}
            <span class="kpi-label">{{ auth()->user()->isSuperAdmin() || auth()->user()->isAccountant() ? 'Cash in Hand' : 'My Cash in Hand' }}</span>
            <span class="kpi-note">
                @if(auth()->user()->isSuperAdmin() || auth()->user()->isAccountant())
                    Across all staff{{ auth()->user()->canHoldPettyCash() ? ' · Yours: AED ' . number_format((float) auth()->user()->cash_balance, 2) : '' }}
                @else
                    Your current petty cash float
                @endif
            </span>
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

    {{-- accountants approve / confirm expense bills here, right under the key figures --}}
    @if(auth()->user()->isAccountant())
        @include('finance.partials.expense-bills')
    @endif

    {{-- accountants work through the expense history on Finance instead --}}
    @unless(auth()->user()->isAccountant())
        @include('expenses.partials.history')
    @endunless

    {{-- Internal Transfers Table --}}
    <section class="card" id="transfersTable" data-transfer-sig="{{ \App\Http\Controllers\NotificationController::transferSignatureFor(auth()->user()) }}">
        <header class="card-head recent-head">
            <h2>Internal Transfers</h2>
            <div class="head-actions">
                <form method="GET" action="{{ route('expenses.index') }}#transfersTable" id="transferFilterForm" class="recent-filters">
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="transfer_search" placeholder="Search by transfer no, sender, receiver..." aria-label="Search transfers" value="{{ request('transfer_search') }}" onchange="this.form.submit()">
                    </label>

                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="transfer_status" aria-label="Filter transfers by status" onchange="this.form.submit()">
                            @foreach(\App\Http\Controllers\ExpenseController::TRANSFER_STATUS_FILTERS as $statusKey => $statusLabel)
                                <option value="{{ $statusKey }}" @selected(request('transfer_status', 'all') === $statusKey)>{{ $statusLabel }}</option>
                            @endforeach
                        </select>
                    </span>
                </form>
                @if(auth()->user()->can('transfers.create') && ! $isTransferLocked)
                <button class="btn btn-primary btn-sm" type="button" onclick="openTransferModal()">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                    New Transfer
                </button>
                @endif
            </div>
        </header>

        @if($transfersAwaitingMyApproval->isNotEmpty())
            <div class="info-box" style="margin: 0 0 12px; grid-column: auto;">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                <span>
                    <b>{{ $transfersAwaitingMyApproval->count() }} {{ Str::plural('transfer', $transfersAwaitingMyApproval->count()) }} awaiting your approval</b>
                    (AED {{ number_format($transfersAwaitingMyApproval->sum('amount'), 2) }}). Approve to confirm receipt and update cash balances, or reject to cancel it.
                </span>
            </div>
        @endif

        <div class="table-wrap">
            <table class="table" id="transferList">
                <thead>
                    <tr>
                        <th>Transfer No</th>
                        <th>Date</th>
                        <th>Sender</th>
                        <th>Receiver</th>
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
                        <tr class="clickable" title="Click to view {{ $tr->transfer_number }}" data-transfer-id="{{ $tr->id }}" data-transfer='@json($transferDetails)' onclick="onTransferRowClick(event, this)" @class(['needs-action' => $needsMyAction])>
                            <td class="strong t-no">{{ $tr->transfer_number }}</td>
                            <td class="t-date">{{ $tr->date->format('d M Y') }}</td>
                            <td class="t-from" data-label="From">{{ $transferDetails['from'] }}</td>
                            <td class="t-to" data-label="To"><b>{{ $tr->toUser->name }}</b></td>
                            <td class="t-method">{{ ucfirst(str_replace('_', ' ', $tr->payment_method)) }}</td>
                            <td class="num t-amt">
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
                            <td class="t-status">
                                <span class="pill pill-{{ $tr->statusTone() }}">{{ $tr->statusLabel() }}</span>
                                @if($needsMyAction)
                                    <div class="t-needs">Your action needed</div>
                                @endif
                            </td>
                            <td class="ta-c t-act">
                                <button class="btn btn-ghost btn-sm" type="button" onclick='openTransferDetails(@json($transferDetails))' title="View details{{ $needsMyAction ? ' & take action' : '' }}" aria-label="View {{ $tr->transfer_number }}">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    {{ $needsMyAction ? 'View & Action' : 'View' }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="empty">
                                {{ request('transfer_search') || request('transfer_status', 'all') !== 'all' ? 'No transfers match your search.' : 'No internal transfers recorded.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $transfers->links() }}
    </section>

    {{-- Cash in Hand by Staff (full width) --}}
    <div>
        {{-- Cash in Hand --}}
        <section class="card" id="cashTable">
            <header class="card-head recent-head">
                <h2>{{ auth()->user()->isSuperAdmin() || auth()->user()->isAccountant() ? 'Cash in Hand by Staff' : 'My Cash in Hand' }}</h2>
                @if(auth()->user()->isSuperAdmin() || auth()->user()->isAccountant())
                    <div class="head-actions">
                        <form method="GET" action="{{ route('expenses.index') }}#cashTable" class="recent-filters">
                            <label class="search-input recent-search">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                                <input type="search" name="cash_search" placeholder="Search by staff or Zoho account..." aria-label="Search cash holders" value="{{ request('cash_search') }}" onchange="this.form.submit()">
                            </label>

                            {{-- engineers only see their own row: the search, but no branch filter --}}
                            @unless(auth()->user()->isEngineer())
                            <span class="select-wrap mini with-icon">
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                                <select name="cash_branch" aria-label="Filter staff by branch" onchange="this.form.submit()">
                                    <option value="">All Branches</option>
                                    @foreach($branches as $branch)
                                        <option value="{{ $branch->id }}" @selected((string) request('cash_branch') === (string) $branch->id)>{{ $branch->name }}</option>
                                    @endforeach
                                </select>
                            </span>
                            @endunless
                        </form>
                    </div>
                @endif
            </header>

            <div class="table-wrap">
                <table class="table" id="cashList">
                    <thead>
                        <tr>
                            <th>Staff</th>
                            <th>Branch</th>
                            <th>Zoho Petty Cash</th>
                            <th class="num">Balance (AED)</th>
                            <th class="ta-c">Ledger</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($engineerBalances as $eng)
                            <tr>
                                <td class="c-name">
                                    <b>{{ $eng->name }}</b>
                                    @if(auth()->user()->isSuperAdmin() || auth()->user()->isAccountant())
                                        <small style="display: block; color: var(--muted); font-size: 11px;">{{ $eng->role_label }}</small>
                                    @endif
                                </td>
                                <td class="c-branch"><span class="pill pill-gray">{{ $eng->branch?->short_name ?? '—' }}</span></td>
                                <td class="c-zoho" data-label="Zoho"><small>{{ $eng->zoho_petty_cash_account_id ?: 'Default' }}</small></td>
                                <td class="num c-bal"><b>AED {{ number_format($eng->cash_balance, 2) }}</b></td>
                                <td class="ta-c c-act">
                                    <button class="act view" type="button" onclick="showLedger({{ $eng->id }}, '{{ addslashes($eng->name) }}')" title="View Ledger">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="empty">
                                    {{ request('cash_search') || request('cash_branch') ? 'No staff match your search.' : 'No cash holders found.' }}
                                </td>
                            </tr>
                        @endforelse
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
            // Accounts and Admins allocate cash from Main Float / Company; Accountants may also send from their own petty cash.
            $isCashAllocationForm = auth()->user()->isAccountant() || auth()->user()->isSuperAdmin();
        @endphp
        <div class="modal-head">
            <div>
                <h3 id="transferModalTitle">{{ $isCashAllocationForm ? 'Engineer Cash Allocation' : 'Petty Cash Transfer' }}</h3>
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
                        <span>The recipient must confirm receipt before the cash is added to their petty cash balance.</span>
                    </div>
                @endif
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="trFromUser">{{ $isCashAllocationForm ? 'Transfer From' : 'Transfer From (Sender)' }}</label>
                        <select class="select" id="trFromUser" name="from_user_id" onchange="onTransferSenderChange()" @unless($isCashAllocationForm) required @endunless>
                            @if($isCashAllocationForm)
                                <option value="" selected>Main Float / Company</option>
                                @if(auth()->user()->isAccountant())
                                    <option value="{{ auth()->id() }}" @selected(old('from_user_id') == auth()->id())>My Petty Cash ({{ auth()->user()->name }})</option>
                                @endif
                            @else
                                @foreach($engineers as $eng)
                                    <option value="{{ $eng->id }}" @selected(old('from_user_id', auth()->id()) == $eng->id)>{{ $eng->name }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>

                    <div class="field">
                        <label class="label req" for="trToUser">{{ $isCashAllocationForm ? 'Transfer To' : 'Transfer To (Receiver)' }}</label>
                        <select class="select" id="trToUser" name="to_user_id" required>
                            <option value="" disabled @selected(! old('to_user_id'))>Select Recipient</option>
                            @foreach($transferRecipients as $eng)
                                <option value="{{ $eng->id }}" @selected(old('to_user_id') == $eng->id)>{{ $eng->name }} ({{ $eng->role_label }})</option>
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
                    {{ $isCashAllocationForm ? 'Send Cash' : 'Submit Transfer' }}
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Internal Transfer details + approve / reject / verify / adjust popups --}}
@include('transfers.partials.modals')
@include('transfers.partials.live-sync', ['transferHostId' => 'transfersTable'])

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
    function openTransferModal() {
        document.getElementById('transferModal').style.display = 'grid';
        onTransferSenderChange();
    }

    @if($errors->hasAny(['from_user_id', 'to_user_id']))
    document.addEventListener('DOMContentLoaded', openTransferModal);
    @endif

    // Stop the sender (or the user allocating from Main Float) being picked as their own receiver.
    function onTransferSenderChange() {
        const sender = document.getElementById('trFromUser');
        const receiver = document.getElementById('trToUser');
        const selfId = @json((auth()->user()->isAccountant() || auth()->user()->isSuperAdmin()) ? (string) auth()->id() : '');
        const blockedId = sender.value || selfId;

        Array.from(receiver.options).forEach(function (option) {
            if (!option.value) return;
            option.hidden = option.disabled = !!(blockedId && option.value === blockedId);
        });
        if (receiver.value && blockedId && receiver.value === blockedId) {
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

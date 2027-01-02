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
    $viewer = auth()->user();
    $showPaymentButtons = ! $isTransferLocked && ($viewer->isSuperAdmin() || $viewer->isEngineer() || $viewer->isEstimation() || $viewer->isSiteInCharge());
@endphp
<section class="page-head{{ $showPaymentButtons ? ' pay-head' : '' }}" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Expenses</h1>
    </div>
    <div class="page-actions">
        @if($showPaymentButtons)
        <button class="btn btn-pay-in" type="button" onclick="openPaymentModal('received')">Payment Received</button>
        <button class="btn btn-pay-out" type="button" onclick="openPaymentModal('paid')">Payment Paid</button>
        @endif

        @if(auth()->user()->can('transfers.create') && ! $isTransferLocked)
        <button class="btn btn-transfer" type="button" onclick="openTransferModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
            New Transfer
        </button>
        @endif

        @if(auth()->user()->can('expenses.create') && ! $isTransferLocked)
        <button class="btn btn-primary" type="button" onclick="openExpenseModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
            Add Expense
        </button>
        @endif
    </div>
</section>

<div class="dash-scroll">
    @if($isTransferLocked)
        <div id="transferLockBanner" style="background: #FEF2F2; border: 1px solid #FCA5A5; color: #991B1B; padding: 14px 16px; border-radius: 12px; margin-bottom: 0; display: flex; align-items: flex-start; gap: 12px;">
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
        </div>

        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($kpis['cash_expense'], 2) }}</span>
            <span class="kpi-label">Cash Expenses</span>
        </div>

        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($kpis['card_expense'], 2) }}</span>
            <span class="kpi-label">Card Expenses</span>
        </div>

        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($kpis['transfers'], 2) }}</span>
            <span class="kpi-label">Total Transfers</span>
        </div>
    </section>

    {{-- accountants and super admins approve / confirm expense bills here, right under the key figures --}}
    @if(auth()->user()->usesAccountantFinanceLayout())
        @include('finance.partials.expense-bills')
    @endif

    {{-- accountants and super admins work through the expense history on Finance instead --}}
    @unless(auth()->user()->usesAccountantFinanceLayout())
        @include('expenses.partials.history')
    @endunless

    {{-- Internal Transfers Table --}}
    <section class="card" id="transfersTable" data-transfer-sig="{{ \App\Http\Controllers\NotificationController::transferSignatureFor(auth()->user()) }}">
        <header class="card-head recent-head">
            <h2>Internal Transfers</h2>
            <div class="head-actions">
                <form method="GET" action="{{ route('expenses.index') }}#transfersTable" id="transferFilterForm" class="recent-filters">
                    @include('partials.keep-sort')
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

        <div class="table-wrap recent-wrap">
            <table class="table" id="transferList">
                <thead>
                    <tr>
                        <th class="dt-no">Sl No</th>
                        <th>Transfer No</th>
                        @include('partials.date-sort', ['sortKey' => 'transfer_sort', 'sortPage' => 'transfers_page', 'sortAnchor' => 'transfersTable'])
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
                            $senderIsCompany = ! $tr->fromUser || $transferDetails['from'] === 'Main Float / Company';
                            [$methodIcon, $methodTone] = match ($tr->payment_method) {
                                'bank_transfer' => ['building', 'purple'],
                                'card' => ['credit-card', 'green'],
                                'cheque' => ['file-text', 'amber'],
                                default => ['wallet', 'blue'],
                            };
                        @endphp
                        <tr class="clickable" title="Click to view {{ $tr->transfer_number }}" data-transfer-id="{{ $tr->id }}" data-transfer='@json($transferDetails)' onclick="onTransferRowClick(event, this)" @class(['needs-action' => $needsMyAction])>
                            <td class="dt-no t-idx" data-label="Sl No">{{ $transfers->firstItem() + $loop->index }}</td>
                            <td class="strong t-no">{{ $tr->transfer_number }}</td>
                            <td class="t-date">
                                <span class="cell-date">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                    {{ $tr->date->format('d M Y') }}
                                </span>
                            </td>
                            <td class="t-from" data-label="From">
                                <span class="cell-who">
                                    @if($senderIsCompany)
                                        <span class="avatar sm t-company" aria-hidden="true"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-building"/></svg></span>
                                    @else
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($transferDetails['from']) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($transferDetails['from']) }}</span>
                                    @endif
                                    <span class="cell-text">
                                        {{ $transferDetails['from'] }}
                                        <small>Sender</small>
                                    </span>
                                </span>
                            </td>
                            <td class="strong t-to" data-label="To">
                                <span class="cell-who">
                                    @if($tr->isCardBillPayment())
                                        <span class="avatar sm" style="background: var(--green-soft); color: var(--green);" aria-hidden="true"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-credit-card"/></svg></span>
                                        <span class="cell-text">
                                            {{ $transferDetails['to'] }}
                                            <small>Credit Card Bill</small>
                                        </span>
                                    @else
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($transferDetails['to'] ?? 'User') }}" aria-hidden="true">{{ \App\Support\Avatar::initials($transferDetails['to'] ?? 'U') }}</span>
                                        <span class="cell-text">
                                            {{ $transferDetails['to'] }}
                                            <small>Receiver</small>
                                        </span>
                                    @endif
                                </span>
                            </td>
                            <td class="t-method">
                                <span class="pill pill-{{ $methodTone }} src-pill">
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $methodIcon }}"/></svg>
                                    {{ ucfirst(str_replace('_', ' ', $tr->payment_method)) }}
                                </span>
                            </td>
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
                                <span class="pill pill-{{ $tr->statusTone() }}"><i></i>{{ $tr->statusLabel() }}</span>
                                @if($needsMyAction)
                                    <div class="t-needs">Your action needed</div>
                                @endif
                            </td>
                            <td class="ta-c cell-act t-act">
                                <span class="row-actions">
                                    <button class="act view" type="button" onclick='openTransferDetails(@json($transferDetails))' title="View details{{ $needsMyAction ? ' & take action' : '' }}" aria-label="View {{ $tr->transfer_number }}{{ $needsMyAction ? ' and take action' : '' }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                        <span class="act-label">{{ $needsMyAction ? 'View & Action' : 'View' }}</span>
                                    </button>
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="empty">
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
        {{-- Cash in Hand (project engineers do not see the Zoho petty cash account) --}}
        @php $showZohoAccount = ! auth()->user()->isEngineer(); @endphp
        <section class="card" id="cashTable">
            <header class="card-head recent-head">
                <h2>{{ auth()->user()->isSuperAdmin() || auth()->user()->isAccountant() ? 'Cash in Hand by Staff' : 'My Cash in Hand' }}</h2>
                    <div class="head-actions">
                        <form method="GET" action="{{ route('expenses.index') }}#cashTable" class="recent-filters">
                        @include('partials.keep-sort')
                            <label class="search-input recent-search">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                                <input type="search" name="cash_search" placeholder="{{ $showZohoAccount ? 'Search by staff or Zoho account...' : 'Search by staff name...' }}" aria-label="Search cash holders" value="{{ request('cash_search') }}" onchange="this.form.submit()">
                            </label>

                            {{-- staff who only see their own row get the search, but no branch filter --}}
                            @if(auth()->user()->isSuperAdmin() || auth()->user()->isAccountant())
                            <span class="select-wrap mini with-icon">
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                                <select name="cash_branch" aria-label="Filter staff by branch" onchange="this.form.submit()">
                                    <option value="">All Branches</option>
                                    @foreach($branches as $branch)
                                        <option value="{{ $branch->id }}" @selected((string) request('cash_branch') === (string) $branch->id)>{{ $branch->name }}</option>
                                    @endforeach
                                </select>
                            </span>
                            @endif
                        </form>
                    </div>
            </header>

            <div class="table-wrap recent-wrap">
                <table class="table" id="cashList">
                    <thead>
                        <tr>
                            <th class="dt-no">Sl No</th>
                            <th>Staff</th>
                            <th>Branch</th>
                            @if($showZohoAccount)<th>Zoho Petty Cash</th>@endif
                            <th class="num">Balance (AED)</th>
                            <th class="ta-c">Ledger</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($engineerBalances as $eng)
                            <tr>
                                <td class="dt-no c-idx" data-label="Sl No">{{ $engineerBalances->firstItem() + $loop->index }}</td>
                                <td class="strong c-name">
                                    <span class="cell-who">
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($eng->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($eng->name) }}</span>
                                        <span class="cell-text">
                                            {{ $eng->name }}
                                            <small>{{ $eng->role_label }}</small>
                                        </span>
                                    </span>
                                </td>
                                <td class="c-branch"><span class="pill pill-gray">{{ $eng->branch?->short_name ?? '—' }}</span></td>
                                @if($showZohoAccount)
                                <td class="c-zoho" data-label="Zoho">
                                    <span class="pill pill-gray src-pill">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-book"/></svg>
                                        <small>{{ $eng->zoho_petty_cash_account_id ?: 'Default' }}</small>
                                    </span>
                                </td>
                                @endif
                                <td @class(['num c-bal', 'is-neg' => $eng->cash_balance < 0])><b>{{ number_format($eng->cash_balance, 2) }}</b></td>
                                <td class="ta-c cell-act c-act">
                                    <span class="row-actions">
                                        <button class="act view" type="button" onclick="showLedger({{ $eng->id }}, '{{ addslashes($eng->name) }}')" title="View Ledger" aria-label="View ledger for {{ $eng->name }}">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                        </button>
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $showZohoAccount ? 6 : 5 }}" class="empty">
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

@if($showPaymentButtons)
    @include('expenses.partials.payment-modals')
@endif

{{-- New Transfer Modal --}}
<div class="modal-wrap" id="transferModal" style="display: none;">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="transferModalTitle">
        @php
            // Accounts and Admins allocate cash from Main Float / Company; Accountants may also send from their own petty cash.
            $isCashAllocationForm = auth()->user()->isAccountant() || auth()->user()->isSuperAdmin();
            $activeCompanyCards = $companyCards ?? \App\Models\CompanyCard::active()->orderBy('card_name')->get();
            $selectedTransferType = old('transfer_type', 'internal');
        @endphp
        <div class="modal-head">
            <div>
                <h3 id="transferModalTitle">{{ $isCashAllocationForm ? 'Engineer Cash Allocation' : 'Petty Cash Transfer' }}</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeTransferModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form action="{{ route('transfers.store') }}" method="POST" onsubmit="const btn = document.getElementById('trSubmitBtn'); if (btn) { btn.disabled = true; }">
            @csrf
            <div class="modal-body">
                @if($isCashAllocationForm)
                    <div class="info-box" id="trAllocationHint" style="margin-bottom: 12px;">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-shield"/></svg>
                        <span>The recipient must confirm receipt before the cash is added to their petty cash balance.</span>
                    </div>
                @endif
                <div class="form-grid">
                    <div class="field span-2">
                        <label class="label req" for="trType">Transfer Type</label>
                        <select class="select" id="trType" name="transfer_type" onchange="onTransferTypeChange()">
                            <option value="internal" @selected($selectedTransferType === 'internal')>{{ $isCashAllocationForm ? 'Engineer Cash Allocation' : 'Petty Cash Transfer' }}</option>
                            <option value="card_bill_payment" @selected($selectedTransferType === 'card_bill_payment')>Credit Card Bill Payment</option>
                        </select>
                    </div>

                    <div class="field span-2" id="trCardField" hidden>
                        <label class="label req" for="trCard">Card</label>
                        <select class="select" id="trCard" name="company_card_id" disabled>
                            <option value="" disabled @selected(! old('company_card_id'))>Select Saved Card</option>
                            @forelse($activeCompanyCards as $card)
                                <option value="{{ $card->id }}" @selected(old('company_card_id') == $card->id)>{{ $card->displayLabel() }}</option>
                            @empty
                                <option value="" disabled>No saved company cards available</option>
                            @endforelse
                        </select>
                    </div>

                    <div class="field" id="trFromField">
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

                    <div class="field" id="trToField">
                        <label class="label req" for="trToUser">{{ $isCashAllocationForm ? 'Transfer To' : 'Transfer To (Receiver)' }}</label>
                        <select class="select" id="trToUser" name="to_user_id" required>
                            <option value="" disabled @selected(! old('to_user_id'))>Select Recipient</option>
                            @foreach($transferRecipients as $eng)
                                <option value="{{ $eng->id }}" @selected(old('to_user_id') == $eng->id)>{{ $eng->name }} ({{ $eng->role_label }}{{ $eng->branch ? ' · ' . $eng->branch->name : '' }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field" id="trMethodField">
                        <label class="label req" for="trMethod">Payment Method</label>
                        <select class="select" id="trMethod" name="payment_method" required>
                            <option value="cash" @selected(old('payment_method') === 'cash')>Cash</option>
                            <option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>Bank Transfer</option>
                            <option value="card" @selected(old('payment_method') === 'card')>Card</option>
                        </select>
                        <input class="input" id="trMethodCashDisplay" type="text" value="Cash" readonly hidden>
                        <input type="hidden" id="trMethodCash" name="payment_method" value="cash" disabled>
                    </div>

                    <div class="field" id="trDateField" hidden>
                        <label class="label req" for="trDate">Date</label>
                        <input class="input" id="trDate" name="date" type="date" value="{{ old('date', now()->toDateString()) }}" min="{{ now()->startOfYear()->toDateString() }}" max="{{ now()->toDateString() }}" disabled>
                    </div>

                    <div class="field" id="trAmtField">
                        <label class="label req" for="trAmt">Amount (AED)</label>
                        <input class="input" id="trAmt" name="amount" type="number" step="0.01" min="1" required placeholder="Enter amount" value="{{ old('amount') }}">
                    </div>

                    <div class="field span-2" id="trNotesField">
                        <label class="label" for="trNotes">Notes & Remarks</label>
                        <textarea class="textarea" id="trNotes" name="notes" rows="2" placeholder="Enter transfer details...">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeTransferModal()">Cancel</button>
                <button class="btn btn-primary" type="submit" id="trSubmitBtn">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    <span id="trSubmitLabel">{{ $isCashAllocationForm ? 'Send Cash' : 'Submit Transfer' }}</span>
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
                            <th class="th-sort" id="ledgerDateHead" aria-sort="ascending">
                                <button type="button" onclick="turnLedgerRound()" title="Turn the date order round">
                                    Date
                                    <span class="sort-arrows" aria-hidden="true">
                                        <svg class="ic sm sort-up" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-arrow-up"/></svg>
                                        <svg class="ic sm sort-down" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-arrow-down"/></svg>
                                    </span>
                                </button>
                            </th>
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
        onTransferTypeChange();
        onTransferSenderChange();
    }

    @if($errors->hasAny(['transfer_type', 'company_card_id', 'from_user_id', 'to_user_id', 'date', 'amount', 'payment_method']))
    document.addEventListener('DOMContentLoaded', openTransferModal);
    @endif

    function onTransferTypeChange() {
        const typeSelect = document.getElementById('trType');
        if (!typeSelect) return;

        const isCardPayment = typeSelect.value === 'card_bill_payment';
        const defaultTitle = @json($isCashAllocationForm ? 'Engineer Cash Allocation' : 'Petty Cash Transfer');
        const defaultSubmit = @json($isCashAllocationForm ? 'Send Cash' : 'Submit Transfer');
        const senderWasRequired = @json(! $isCashAllocationForm);

        const titleEl = document.getElementById('transferModalTitle');
        const submitLabel = document.getElementById('trSubmitLabel');
        const submitBtn = document.getElementById('trSubmitBtn');
        if (titleEl) titleEl.textContent = isCardPayment ? 'Credit Card Bill Payment' : defaultTitle;
        if (submitLabel) submitLabel.textContent = isCardPayment ? 'Submit Card Payment' : defaultSubmit;
        if (submitBtn) submitBtn.disabled = false;

        const hint = document.getElementById('trAllocationHint');
        if (hint) hint.hidden = isCardPayment;

        const cardField = document.getElementById('trCardField');
        const cardSelect = document.getElementById('trCard');
        cardField.hidden = !isCardPayment;
        cardSelect.disabled = !isCardPayment;
        cardSelect.required = isCardPayment;

        const fromField = document.getElementById('trFromField');
        const fromSelect = document.getElementById('trFromUser');
        fromField.hidden = isCardPayment;
        fromSelect.disabled = isCardPayment;
        fromSelect.required = !isCardPayment && senderWasRequired;

        const toField = document.getElementById('trToField');
        const toSelect = document.getElementById('trToUser');
        toField.hidden = isCardPayment;
        toSelect.disabled = isCardPayment;
        toSelect.required = !isCardPayment;

        const methodSelect = document.getElementById('trMethod');
        const methodCashDisplay = document.getElementById('trMethodCashDisplay');
        const methodCashHidden = document.getElementById('trMethodCash');
        methodSelect.hidden = isCardPayment;
        methodSelect.disabled = isCardPayment;
        methodSelect.required = !isCardPayment;
        methodCashDisplay.hidden = !isCardPayment;
        methodCashHidden.disabled = !isCardPayment;

        const dateField = document.getElementById('trDateField');
        const dateInput = document.getElementById('trDate');
        dateField.hidden = !isCardPayment;
        dateInput.disabled = !isCardPayment;
        dateInput.required = isCardPayment;

        const amtField = document.getElementById('trAmtField');
        amtField.classList.toggle('span-2', isCardPayment);

        const notesField = document.getElementById('trNotesField');
        const notesInput = document.getElementById('trNotes');
        notesField.hidden = isCardPayment;
        notesInput.disabled = isCardPayment;
    }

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

    /* the popup holds the whole ledger, so its rows are simply reversed */
    function turnLedgerRound() {
        var head = document.getElementById('ledgerDateHead');
        var body = document.getElementById('ledgerBody');
        head.setAttribute('aria-sort', head.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending');
        Array.from(body.rows).reverse().forEach(function (row) { body.appendChild(row); });
    }

    function showLedger(userId, userName) {
        document.getElementById('ledgerDateHead').setAttribute('aria-sort', 'ascending');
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
            var esc = function (value) {
                var el = document.createElement('span');
                el.textContent = value == null ? '' : value;
                return el.innerHTML;
            };
            var html = '';
            data.ledger.entries.forEach(function (e) {
                html += '<tr>' +
                    '<td class="l-date">' + esc(e.date) + '</td>' +
                    '<td class="l-type"><b>' + esc(e.type_label || e.type) + '</b></td>' +
                    '<td class="l-ref">' + esc(e.ref) + '</td>' +
                    '<td class="l-desc">' + esc(e.description) + '</td>' +
                    '<td class="num l-amt' + (e.in > 0 ? '' : ' l-none') + '" style="color:green;">' + (e.in > 0 ? '+ ' + e.in.toFixed(2) : '&mdash;') + '</td>' +
                    '<td class="num l-amt' + (e.out > 0 ? '' : ' l-none') + '" style="color:red;">' + (e.out > 0 ? '- ' + e.out.toFixed(2) : '&mdash;') + '</td>' +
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

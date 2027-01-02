@extends('layouts.app')

@section('title', 'Finance & Approvals')
@section('page_id', 'finance')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Finance & Approvals</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Finance & Approval Feed</h1>
    </div>
</section>

<div class="dash-scroll">
    {{-- Financial KPIs --}}
    <section class="kpi-grid four value-colored" id="kpis" aria-label="Key figures">
        <div class="kpi static" style="--kpi-c: var(--amber); --kpi-soft: var(--amber-soft);">
            <span class="kpi-value">{{ $kpis['pending_approvals'] }}</span>
            <span class="kpi-label">Pending Approvals</span>
        </div>

        <div class="kpi static" style="--kpi-c: var(--primary); --kpi-soft: var(--primary-soft);">
            <span class="kpi-value">AED {{ number_format($kpis['total_expenses'], 2) }}</span>
            <span class="kpi-label">Total Cleared Expenses</span>
        </div>

        <div class="kpi static" style="--kpi-c: var(--green); --kpi-soft: var(--green-soft);">
            <span class="kpi-value">AED {{ number_format($kpis['total_invoiced'], 2) }}</span>
            <span class="kpi-label">Total Invoiced</span>
        </div>

        <div class="kpi static" style="--kpi-c: var(--blue); --kpi-soft: var(--blue-soft);">
            <span class="kpi-value">{{ $kpis['awaiting_activation'] }}</span>
            <span class="kpi-label">Awaiting PO Activation</span>
        </div>
    </section>

    {{-- Expense Bills; accountants and super admins have it on the Expenses page instead --}}
    @unless(auth()->user()->usesAccountantFinanceLayout())
        @include('finance.partials.expense-bills')
    @endunless

    {{-- accountants keep the full expense history here, right under the key figures; they approve bills on the Expenses page --}}
    @if(auth()->user()->usesAccountantFinanceLayout())
        @include('expenses.partials.history')
    @endif

    {{-- Pending Internal Transfers Feed (cards share the Expense Bills .bill-* styles) --}}
    <section class="card" id="pendingTransfersTable" data-transfer-sig="{{ \App\Http\Controllers\NotificationController::transferSignatureFor(auth()->user()) }}">
        <header class="card-head recent-head">
            <h2>
                Pending Internal Transfers
                @if($pendingTransfers->total() > 0)
                    <span class="pill pill-warning">{{ $pendingTransfers->total() }} Pending</span>
                @endif
            </h2>
            <div class="head-actions">
                <form method="GET" action="{{ route('finance.index') }}#pendingTransfersTable" class="recent-filters table-filters">
                    @include('reports.partials.keep-query', ['except' => ['pending_transfer_search', 'pending_transfer_status', 'transfers_page']])
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="pending_transfer_search" placeholder="Search by transfer no, sender, receiver..." aria-label="Search pending transfers" value="{{ request('pending_transfer_search') }}" onchange="this.form.submit()">
                    </label>
                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="pending_transfer_status" aria-label="Filter pending transfers by status" onchange="this.form.submit()">
                            @foreach(\App\Http\Controllers\FinanceController::PENDING_TRANSFER_STATUS_FILTERS as $statusKey => $statusLabel)
                                <option value="{{ $statusKey }}" @selected(request('pending_transfer_status', 'all') === $statusKey)>{{ $statusLabel }}</option>
                            @endforeach
                        </select>
                    </span>
                </form>
            </div>
        </header>

        <ul class="bill-cards">
            @forelse($pendingTransfers as $tr)
                @php
                    $transferDetails = $tr->detailsPayload(auth()->user());
                    $needsMyAction = collect($transferDetails['can'])->except('edit')->contains(true);
                    $receiverAccepted = $tr->status === \App\Models\Transfer::STATUS_RECEIVER_APPROVED;
                @endphp
                <li class="bill-card clickable {{ $receiverAccepted ? 'is-approved' : 'is-pending' }}" data-transfer-id="{{ $tr->id }}" data-transfer='@json($transferDetails)' onclick="onTransferRowClick(event, this)">
                    <div class="bill-top">
                        <div class="bill-id">
                            <strong>{{ $tr->transfer_number }}</strong>
                            <small>{{ $tr->date->format('d M Y') }} · {{ $tr->branch->name }}</small>
                        </div>
                        <span class="pill pill-{{ $tr->statusTone() }}">{{ $tr->statusLabel() }}</span>
                    </div>

                    <div class="bill-amount">
                        <small>Amount</small>
                        <b>AED {{ number_format($tr->amount, 2) }}</b>
                        <span>{{ ucfirst(str_replace('_', ' ', $tr->payment_method)) }}</span>
                    </div>

                    <dl class="bill-figs">
                        <div>
                            <dt>Disbursed From</dt>
                            <dd>{{ $transferDetails['from'] }}</dd>
                        </div>
                        <div>
                            @if($tr->isCardBillPayment())
                                <dt>Credit Card</dt>
                                <dd>{{ $transferDetails['to'] }}<small>Credit Card Bill Payment</small></dd>
                            @else
                                <dt>Recipient Engineer</dt>
                                <dd>{{ $tr->toUser?->name }}<small>Balance: AED {{ number_format((float) ($tr->toUser?->cash_balance ?? 0), 2) }}</small></dd>
                            @endif
                        </div>
                        @if($tr->receiverApprovedBy)
                            <div class="bill-wide">
                                <dt>Accepted</dt>
                                <dd>
                                    {{ $tr->receiverApprovedBy->name }}
                                    @if($tr->receiver_approved_at)
                                        <small><time data-local-dt="datetime" datetime="{{ $tr->receiver_approved_at->toIso8601String() }}">{{ $tr->receiver_approved_at->format('d M Y, h:i A') }}</time></small>
                                    @endif
                                </dd>
                            </div>
                        @endif
                        @if($tr->notes)
                            <div class="bill-wide">
                                <dt>Notes</dt>
                                <dd class="bill-note-text" title="{{ $tr->notes }}">{{ $tr->notes }}</dd>
                            </div>
                        @endif
                    </dl>

                    <div class="bill-actions">
                        <button class="btn {{ $needsMyAction ? 'btn-primary' : 'btn-ghost' }} btn-sm" type="button" onclick='openTransferDetails(@json($transferDetails))'>
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                            {{ $needsMyAction ? 'View & Action' : 'View' }}
                        </button>
                    </div>
                </li>
            @empty
                <li class="bill-empty">
                    @if(request()->filled('pending_transfer_search') || request('pending_transfer_status', 'all') !== 'all')
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        No pending transfers match your search.
                    @else
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                        No pending transfer requests. Float distributions are up to date!
                    @endif
                </li>
            @endforelse
        </ul>
        {{ $pendingTransfers->links() }}
    </section>
</div>

{{-- Edit Expense Modal (shared with the Expenses page) --}}
@include('expenses.partials.form-modal', [
    'projectContext' => null,
    'openProjects' => $openProjects,
    'vehicles' => $vehicles,
    'selectedProjectId' => null,
    'autoOpen' => false,
])

@include('transfers.partials.modals')
@include('transfers.partials.live-sync', ['transferHostId' => 'pendingTransfersTable'])

{{-- Edit Transfer Modal (Accountant Privilege) --}}
<div class="modal-wrap" id="editTransferModal" style="display: none;" onclick="if(event.target === this) closeEditTransferModal()">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="editTransferTitle">
        <div class="modal-head">
            <div>
                <h3 id="editTransferTitle">Edit Transfer</h3>
                <p>Adjust the amount, payment method or notes before finalizing.</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeEditTransferModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form id="editTransferForm" method="POST" action="">
            @csrf
            @method('PUT')
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="editTransferAmount">Amount (AED)</label>
                        <input class="input" type="number" step="0.01" min="0.01" id="editTransferAmount" name="amount" required>
                    </div>
                    <div class="field">
                        <label class="label req" for="editTransferMethod">Payment Method</label>
                        <select class="select" id="editTransferMethod" name="payment_method" required>
                            <option value="cash">Cash</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="card">Card</option>
                            {{-- No longer offered; keeps older cheque transfers editable. --}}
                            <option value="cheque" hidden>Cheque</option>
                        </select>
                    </div>
                    <div class="field span-2">
                        <label class="label" for="editTransferNotes">Notes</label>
                        <textarea class="textarea" id="editTransferNotes" name="notes" rows="2"></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeEditTransferModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">Save Changes</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    function openEditTransferModal(transfer) {
        document.getElementById('editTransferForm').action = '/transfers/' + transfer.id;
        document.getElementById('editTransferAmount').value = transfer.amount;
        document.getElementById('editTransferMethod').value = transfer.payment_method;
        document.getElementById('editTransferNotes').value = transfer.notes || '';
        document.getElementById('editTransferModal').style.display = 'grid';
    }

    function closeEditTransferModal() {
        document.getElementById('editTransferModal').style.display = 'none';
    }
</script>
@endpush
@endsection

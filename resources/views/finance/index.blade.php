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
            <span class="kpi-note">Expenses & Transfers awaiting action</span>
        </div>

        <div class="kpi static" style="--kpi-c: var(--primary); --kpi-soft: var(--primary-soft);">
            <span class="kpi-value">AED {{ number_format($kpis['total_expenses'], 2) }}</span>
            <span class="kpi-label">Total Cleared Expenses</span>
            <span class="kpi-note">Approved petty cash & card costs</span>
        </div>

        <div class="kpi static" style="--kpi-c: var(--green); --kpi-soft: var(--green-soft);">
            <span class="kpi-value">AED {{ number_format($kpis['total_invoiced'], 2) }}</span>
            <span class="kpi-label">Total Invoiced</span>
            <span class="kpi-note">Sent & paid client invoices</span>
        </div>

        <div class="kpi static" style="--kpi-c: var(--blue); --kpi-soft: var(--blue-soft);">
            <span class="kpi-value">{{ $kpis['awaiting_activation'] }}</span>
            <span class="kpi-label">Awaiting PO Activation</span>
            <span class="kpi-note">Won quotes pending PO recording</span>
        </div>
    </section>

    {{-- Expense Bills: pending approval → awaiting confirmation → confirmed --}}
    <section class="card" id="pendingExpensesTable">
        <header class="card-head bill-head">
            <h2>Expense Bills</h2>
            <div class="seg bill-tabs" role="tablist" aria-label="Expense bill stage">
                <label><input type="radio" name="expense_tab" value="pending" checked onchange="showExpenseTab(this.value)"><span><em class="bt-long">Pending Approval</em><small class="bt-short">Pending</small><b>{{ $pendingExpenses->total() }}</b></span></label>
                <label><input type="radio" name="expense_tab" value="awaiting" onchange="showExpenseTab(this.value)"><span><em class="bt-long">Awaiting Confirmation</em><small class="bt-short">Awaiting</small><b>{{ $awaitingVerificationExpenses->total() }}</b></span></label>
                <label><input type="radio" name="expense_tab" value="confirmed" onchange="showExpenseTab(this.value)"><span><em class="bt-long">Confirmed Bills</em><small class="bt-short">Confirmed</small><b>{{ $verifiedExpenses->total() }}</b></span></label>
            </div>
        </header>

        {{-- Tab: Pending Approval --}}
        <div class="bill-panel" data-expense-tab="pending">
            <ul class="bill-cards">
                @forelse($pendingExpenses as $exp)
                    @php
                        $canEditExpense = auth()->user()->can('update', $exp);
                        $editPayload = $canEditExpense ? $exp->editPayload() : null;
                    @endphp
                    <li class="bill-card is-pending {{ $canEditExpense ? 'clickable' : '' }}" @if($canEditExpense) title="Click to edit {{ $exp->expense_number }}" data-expense='@json($editPayload)' onclick="onPendingExpenseRowClick(event, this)" @endif>
                        <div class="bill-top">
                            <div class="bill-id">
                                <strong>{{ $exp->expense_number }}</strong>
                                <small>{{ $exp->date->format('d M Y') }} · {{ $exp->branch->name }}</small>
                            </div>
                            <span class="pill {{ $exp->type === 'cash' ? 'pill-info' : 'pill-purple' }}">{{ ucfirst($exp->type) }}</span>
                        </div>

                        <div class="bill-amount">
                            <small>Amount</small>
                            <b>AED {{ number_format($exp->grand_total, 2) }}</b>
                            @if($exp->vat_amount > 0)
                                <span>incl. VAT {{ number_format($exp->vat_amount, 2) }}</span>
                            @endif
                        </div>

                        <dl class="bill-figs">
                            <div>
                                <dt>Submitted By</dt>
                                <dd>{{ $exp->user->name }}<small>Balance: AED {{ number_format($exp->user->cash_balance, 2) }}</small></dd>
                            </div>
                            <div>
                                <dt>Project</dt>
                                <dd>
                                    @if($exp->project)
                                        <a href="{{ route('projects.show', $exp->project) }}">{{ $exp->project->project_number }}</a>
                                    @else
                                        <span class="bill-muted">General / Overhead</span>
                                    @endif
                                </dd>
                            </div>
                            <div class="bill-wide">
                                <dt>Vendor / Description</dt>
                                <dd>{{ $exp->vendor_name ?: '—' }}@if($exp->description)<small title="{{ $exp->description }}">{{ $exp->description }}</small>@endif</dd>
                            </div>
                        </dl>

                        <div class="bill-files-row">
                            @include('finance.partials.bill-files', ['exp' => $exp])
                        </div>

                        <div class="bill-actions">
                            @can('expenses.approve')
                                <button class="btn btn-danger btn-sm" type="button" onclick="openRejectExpenseModal({{ json_encode($exp) }})">
                                    Reject
                                </button>
                                <form action="{{ route('finance.expenses.approve', $exp) }}" method="POST">
                                    @csrf
                                    <button class="btn btn-success btn-sm" type="submit">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                                        Approve
                                    </button>
                                </form>
                            @else
                                <span class="bill-muted">Awaiting Accountant</span>
                            @endcan
                        </div>
                    </li>
                @empty
                    <li class="bill-empty">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                        No pending expenses! All submitted expenses have been processed.
                    </li>
                @endforelse
            </ul>
            {{ $pendingExpenses->links() }}
        </div>

        {{-- Tab: Awaiting Confirmation (approved or rejected, not yet verified) --}}
        <div class="bill-panel" data-expense-tab="awaiting" hidden>
            <ul class="bill-cards">
                @forelse($awaitingVerificationExpenses as $exp)
                    <li class="bill-card is-{{ $exp->status }}">
                        <div class="bill-top">
                            <div class="bill-id">
                                <strong>{{ $exp->expense_number }}</strong>
                                <small>{{ $exp->date->format('d M Y') }}</small>
                            </div>
                            <span class="pill pill-{{ $exp->statusTone() }}">{{ ucfirst($exp->status) }}</span>
                        </div>

                        <div class="bill-amount">
                            <small>Amount</small>
                            <b>AED {{ number_format($exp->grand_total, 2) }}</b>
                        </div>

                        <dl class="bill-figs">
                            <div>
                                <dt>Submitted By</dt>
                                <dd>{{ $exp->user->name }}</dd>
                            </div>
                            <div>
                                <dt>Project</dt>
                                <dd>
                                    @if($exp->project)
                                        <a href="{{ route('projects.show', $exp->project) }}">{{ $exp->project->project_number }}</a>
                                    @else
                                        <span class="bill-muted">General / Overhead</span>
                                    @endif
                                </dd>
                            </div>
                            <div class="bill-wide">
                                <dt>Vendor</dt>
                                <dd>{{ $exp->vendor_name ?: '—' }}</dd>
                            </div>
                            <div class="bill-wide">
                                <dt>Decision</dt>
                                <dd>
                                    {{ $exp->approvedBy?->name ?? '—' }} · {{ $exp->approved_at?->format('d M Y') }}
                                    @if($exp->status === 'rejected' && $exp->rejection_reason)
                                        <small title="{{ $exp->rejection_reason }}">{{ $exp->rejection_reason }}</small>
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        <div class="bill-files-row">
                            @include('finance.partials.bill-files', ['exp' => $exp])
                        </div>

                        <div class="bill-actions">
                            @can('verify', $exp)
                                <form action="{{ route('finance.expenses.verify', $exp) }}" method="POST" onsubmit="return confirm('Confirm that bill {{ $exp->expense_number }} has been checked and verified?')">
                                    @csrf
                                    <button class="btn btn-primary btn-sm" type="submit">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
                                        Confirm &amp; Verify
                                    </button>
                                </form>
                            @else
                                <span class="bill-muted">Awaiting Accountant</span>
                            @endcan
                        </div>
                    </li>
                @empty
                    <li class="bill-empty">No approved or rejected bills waiting for confirmation.</li>
                @endforelse
            </ul>
            {{ $awaitingVerificationExpenses->links() }}
        </div>

        {{-- Tab: Confirmed Bills --}}
        <div class="bill-panel" data-expense-tab="confirmed" hidden>
            <ul class="bill-cards">
                @forelse($verifiedExpenses as $exp)
                    <li class="bill-card is-verified">
                        <div class="bill-top">
                            <div class="bill-id">
                                <strong>{{ $exp->expense_number }}</strong>
                                <small>{{ $exp->date->format('d M Y') }}</small>
                            </div>
                            <span class="pill pill-green">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
                                Verified
                            </span>
                        </div>

                        <div class="bill-amount">
                            <small>Amount</small>
                            <b>AED {{ number_format($exp->grand_total, 2) }}</b>
                        </div>

                        <dl class="bill-figs">
                            <div>
                                <dt>Submitted By</dt>
                                <dd>{{ $exp->user->name }}</dd>
                            </div>
                            <div>
                                <dt>Project</dt>
                                <dd>
                                    @if($exp->project)
                                        <a href="{{ route('projects.show', $exp->project) }}">{{ $exp->project->project_number }}</a>
                                    @else
                                        <span class="bill-muted">General / Overhead</span>
                                    @endif
                                </dd>
                            </div>
                            <div class="bill-wide">
                                <dt>Vendor</dt>
                                <dd>{{ $exp->vendor_name ?: '—' }}</dd>
                            </div>
                            <div>
                                <dt>Decision</dt>
                                <dd><span class="pill pill-{{ $exp->statusTone() }}">{{ ucfirst($exp->status) }}</span><small>{{ $exp->approvedBy?->name ?? '—' }}</small></dd>
                            </div>
                            <div>
                                <dt>Verified By</dt>
                                <dd>{{ $exp->verifiedBy?->name ?? '—' }}<small><time data-local-dt="datetime" datetime="{{ $exp->verified_at->toIso8601String() }}">{{ $exp->verified_at->format('d M Y, h:i A') }}</time></small></dd>
                            </div>
                        </dl>

                        <div class="bill-files-row">
                            @include('finance.partials.bill-files', ['exp' => $exp])
                        </div>
                    </li>
                @empty
                    <li class="bill-empty">No confirmed bills yet.</li>
                @endforelse
            </ul>
            {{ $verifiedExpenses->links() }}
        </div>
    </section>

    {{-- Pending Internal Transfers Feed (cards share the Expense Bills .bill-* styles) --}}
    <section class="card" id="pendingTransfersTable">
        <header class="card-head">
            <h2>
                Pending Internal Transfers
                @if($pendingTransfers->total() > 0)
                    <span class="pill pill-warning">{{ $pendingTransfers->total() }} Pending</span>
                @endif
            </h2>
        </header>

        <ul class="bill-cards">
            @forelse($pendingTransfers as $tr)
                @php
                    $transferDetails = $tr->detailsPayload(auth()->user());
                    $needsMyAction = collect($transferDetails['can'])->except('edit')->contains(true);
                    $receiverAccepted = $tr->status === \App\Models\Transfer::STATUS_RECEIVER_APPROVED;
                @endphp
                <li class="bill-card clickable {{ $receiverAccepted ? 'is-approved' : 'is-pending' }}" data-transfer='@json($transferDetails)' onclick="onTransferRowClick(event, this)">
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
                            <dt>Recipient Engineer</dt>
                            <dd>{{ $tr->toUser->name }}<small>Balance: AED {{ number_format($tr->toUser->cash_balance, 2) }}</small></dd>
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
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    No pending transfer requests. Float distributions are up to date!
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

{{-- Reject Expense Modal --}}
<div class="modal-backdrop" id="rejectExpenseModal" style="display:none;" onclick="if(event.target === this) closeRejectExpenseModal()">
    <div class="modal modal-md">
        <header class="modal-head">
            <h2>Reject Expense</h2>
            <button class="btn btn-ghost icon-only" type="button" onclick="closeRejectExpenseModal()">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </header>

        <form id="rejectExpenseForm" method="POST" action="">
            @csrf
            <div class="modal-body">
                <p style="font-size: 13px; color: var(--text); margin-bottom: 12px;">
                    Please state the reason for rejecting expense <strong id="rejectExpenseNumber"></strong>. This reason will be logged and visible to the engineer.
                </p>

                <div class="form-row">
                    <label class="form-label required" for="expRejectReason">Rejection Reason</label>
                    <textarea class="textarea" id="expRejectReason" name="reason" rows="3" required placeholder="e.g. Receipt unreadable, missing tax invoice number, or wrong project code."></textarea>
                </div>
            </div>

            <footer class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeRejectExpenseModal()">Cancel</button>
                <button class="btn btn-danger" type="submit">Confirm Rejection</button>
            </footer>
        </form>
    </div>
</div>

@include('transfers.partials.modals')

{{-- Edit Transfer Modal (Accountant Privilege) --}}
<div class="modal-backdrop" id="editTransferModal" style="display:none;" onclick="if(event.target === this) closeEditTransferModal()">
    <div class="modal modal-md">
        <header class="modal-head">
            <h2>Edit Transfer (Accountant Adjust)</h2>
            <button class="btn btn-ghost icon-only" type="button" onclick="closeEditTransferModal()">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </header>

        <form id="editTransferForm" method="POST" action="">
            @csrf
            @method('PUT')
            <div class="modal-body">
                <p class="lock-note" style="margin-bottom: 14px; font-size: 11.5px; color: var(--muted);">
                    As Accountant, you may adjust the approved disbursement amount, payment method, or notes before finalizing.
                </p>

                <div class="form-row">
                    <label class="form-label required" for="editTransferAmount">Amount (AED)</label>
                    <input class="input" type="number" step="0.01" min="0.01" id="editTransferAmount" name="amount" required>
                </div>

                <div class="form-row">
                    <label class="form-label required" for="editTransferMethod">Payment Method</label>
                    <select class="input" id="editTransferMethod" name="payment_method" required>
                        <option value="cash">Cash</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="cheque">Cheque</option>
                    </select>
                </div>

                <div class="form-row">
                    <label class="form-label" for="editTransferNotes">Notes</label>
                    <textarea class="textarea" id="editTransferNotes" name="notes" rows="2"></textarea>
                </div>
            </div>

            <footer class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeEditTransferModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">Save Changes</button>
            </footer>
        </form>
    </div>
</div>

@push('scripts')
<script>
    // Expense Bills tabs; the chosen tab is remembered so it stays open after approve / confirm / upload reloads the page.
    function showExpenseTab(tab) {
        document.querySelectorAll('[data-expense-tab]').forEach(function (panel) {
            panel.hidden = panel.dataset.expenseTab !== tab;
        });
        sessionStorage.setItem('financeExpenseTab', tab);
    }

    (function restoreExpenseTab() {
        const params = new URLSearchParams(location.search);
        const fromPager = params.has('confirmed_page') ? 'confirmed' : (params.has('awaiting_page') ? 'awaiting' : null);
        const saved = fromPager || sessionStorage.getItem('financeExpenseTab');
        const radio = saved && document.querySelector('input[name="expense_tab"][value="' + saved + '"]');
        if (radio) {
            radio.checked = true;
            showExpenseTab(saved);
        }
    })();

    // Clicking a pending expense row opens it for editing; links, buttons and forms keep their own behaviour.
    function onPendingExpenseRowClick(event, row) {
        if (event.target.closest('a, button, form, input, select, textarea')) return;
        openEditExpenseModal(JSON.parse(row.dataset.expense));
    }

    function openRejectExpenseModal(expense) {
        document.getElementById('rejectExpenseNumber').innerText = expense.expense_number;
        document.getElementById('rejectExpenseForm').action = '/finance/expenses/' + expense.id + '/reject';
        document.getElementById('expRejectReason').value = '';
        document.getElementById('rejectExpenseModal').style.display = 'flex';
    }

    function closeRejectExpenseModal() {
        document.getElementById('rejectExpenseModal').style.display = 'none';
    }

    function openEditTransferModal(transfer) {
        document.getElementById('editTransferForm').action = '/transfers/' + transfer.id;
        document.getElementById('editTransferAmount').value = transfer.amount;
        document.getElementById('editTransferMethod').value = transfer.payment_method;
        document.getElementById('editTransferNotes').value = transfer.notes || '';
        document.getElementById('editTransferModal').style.display = 'flex';
    }

    function closeEditTransferModal() {
        document.getElementById('editTransferModal').style.display = 'none';
    }
</script>
@endpush
@endsection

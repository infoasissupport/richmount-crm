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
        <h1>Finance & Approval Feed</h1>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="{{ route('expenses.index') }}">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-receipt"/></svg>
            All Expenses
        </a>
        <a class="btn btn-ghost" href="{{ route('reports.index') }}">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-bar-chart"/></svg>
            Financial Reports
        </a>
        @can('invoices.create')
        <a class="btn btn-primary" href="{{ route('projects.index') }}" title="Raise invoice from active project">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-invoice"/></svg>
            Create Invoice
        </a>
        @endcan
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
        <header class="card-head" style="flex-wrap: wrap; gap: 10px;">
            <h2>
                <span class="head-ic">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-receipt"/></svg>
                </span>
                Expense Bills
            </h2>
            <div class="seg" role="tablist" aria-label="Expense bill stage" style="margin-left: auto;">
                <label><input type="radio" name="expense_tab" value="pending" checked onchange="showExpenseTab(this.value)"><span>Pending Approval <b>({{ $pendingExpenses->count() }})</b></span></label>
                <label><input type="radio" name="expense_tab" value="awaiting" onchange="showExpenseTab(this.value)"><span>Awaiting Confirmation <b>({{ $awaitingVerificationExpenses->count() }})</b></span></label>
                <label><input type="radio" name="expense_tab" value="confirmed" onchange="showExpenseTab(this.value)"><span>Confirmed Bills <b>({{ $verifiedExpenses->count() }})</b></span></label>
            </div>
        </header>

        {{-- Tab: Pending Approval --}}
        <div class="table-wrap" data-expense-tab="pending">
            <table class="table" style="font-size: 11.5px;">
                <thead>
                    <tr>
                        <th>Expense No</th>
                        <th>Date</th>
                        <th>Submitted By</th>
                        <th>Branch</th>
                        <th>Project</th>
                        <th>Vendor / Description</th>
                        <th>Type</th>
                        <th class="num">Amount (AED)</th>
                        <th class="ta-c">Receipt / Physical Bill</th>
                        <th class="ta-c">Decision</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pendingExpenses as $exp)
                        @php
                            $canEditExpense = auth()->user()->can('update', $exp);
                            $editPayload = $canEditExpense ? $exp->editPayload() : null;
                        @endphp
                        <tr @if($canEditExpense) class="clickable" title="Click to edit {{ $exp->expense_number }}" data-expense='@json($editPayload)' onclick="onPendingExpenseRowClick(event, this)" @endif>
                            <td class="strong">{{ $exp->expense_number }}</td>
                            <td>{{ $exp->date->format('d M Y') }}</td>
                            <td>
                                <b>{{ $exp->user->name }}</b>
                                <div style="font-size: 10px; color: var(--muted);">Balance: AED {{ number_format($exp->user->cash_balance, 2) }}</div>
                            </td>
                            <td>{{ $exp->branch->name }}</td>
                            <td>
                                @if($exp->project)
                                    <a href="{{ route('projects.show', $exp->project) }}" style="color: var(--primary); text-decoration: none; font-weight: 500;">
                                        {{ $exp->project->project_number }}
                                    </a>
                                @else
                                    <span style="color: var(--muted);">General / Overhead</span>
                                @endif
                            </td>
                            <td>
                                <div><b>{{ $exp->vendor_name }}</b></div>
                                <div style="font-size: 10.5px; color: var(--muted); max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                    {{ $exp->description }}
                                </div>
                            </td>
                            <td>
                                <span class="pill {{ $exp->type === 'cash' ? 'pill-info' : 'pill-purple' }}">
                                    {{ ucfirst($exp->type) }}
                                </span>
                            </td>
                            <td class="num">
                                <b>{{ number_format($exp->grand_total, 2) }}</b>
                                @if($exp->vat_amount > 0)
                                    <div style="font-size: 9.5px; color: var(--muted);">VAT: {{ number_format($exp->vat_amount, 2) }}</div>
                                @endif
                            </td>
                            <td class="ta-c">
                                @include('finance.partials.bill-files', ['exp' => $exp])
                            </td>
                            <td class="ta-c">
                                @can('expenses.approve')
                                <div style="display: flex; gap: 6px; justify-content: center;">
                                    <form action="{{ route('finance.expenses.approve', $exp) }}" method="POST" style="display:inline;">
                                        @csrf
                                        <button class="btn btn-success btn-sm" type="submit">
                                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                                            Approve
                                        </button>
                                    </form>
                                    <button class="btn btn-danger btn-sm" type="button" onclick="openRejectExpenseModal({{ json_encode($exp) }})">
                                        Reject
                                    </button>
                                </div>
                                @else
                                <span style="color: var(--muted); font-size: 11px;">Awaiting Accountant</span>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="ta-c" style="padding: 32px; color: var(--muted);">
                                <svg class="ic" style="width: 28px; height: 28px; stroke: #10b981; margin-bottom: 6px;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-check"/></svg>
                                <div>No pending expenses! All submitted expenses have been processed.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Tab: Awaiting Confirmation (approved or rejected, not yet verified) --}}
        <div class="table-wrap" data-expense-tab="awaiting" hidden>
            <table class="table" style="font-size: 11.5px;">
                <thead>
                    <tr>
                        <th>Expense No</th>
                        <th>Date</th>
                        <th>Submitted By</th>
                        <th>Project</th>
                        <th>Vendor</th>
                        <th class="num">Amount (AED)</th>
                        <th>Decision</th>
                        <th class="ta-c">Receipt / Physical Bill</th>
                        <th class="ta-c">Confirm</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($awaitingVerificationExpenses as $exp)
                        <tr>
                            <td class="strong">{{ $exp->expense_number }}</td>
                            <td>{{ $exp->date->format('d M Y') }}</td>
                            <td><b>{{ $exp->user->name }}</b></td>
                            <td>
                                @if($exp->project)
                                    <a href="{{ route('projects.show', $exp->project) }}" style="color: var(--primary); text-decoration: none; font-weight: 500;">{{ $exp->project->project_number }}</a>
                                @else
                                    <span style="color: var(--muted);">General / Overhead</span>
                                @endif
                            </td>
                            <td><b>{{ $exp->vendor_name ?: '—' }}</b></td>
                            <td class="num"><b>{{ number_format($exp->grand_total, 2) }}</b></td>
                            <td>
                                <span class="pill pill-{{ $exp->statusTone() }}">{{ ucfirst($exp->status) }}</span>
                                <div style="font-size: 10px; color: var(--muted); margin-top: 2px;">
                                    {{ $exp->approvedBy?->name ?? '—' }} · {{ $exp->approved_at?->format('d M Y') }}
                                </div>
                                @if($exp->status === 'rejected' && $exp->rejection_reason)
                                    <div style="font-size: 10px; color: var(--muted); max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="{{ $exp->rejection_reason }}">{{ $exp->rejection_reason }}</div>
                                @endif
                            </td>
                            <td class="ta-c">
                                @include('finance.partials.bill-files', ['exp' => $exp])
                            </td>
                            <td class="ta-c">
                                @can('verify', $exp)
                                    <form action="{{ route('finance.expenses.verify', $exp) }}" method="POST" style="display: inline;" onsubmit="return confirm('Confirm that bill {{ $exp->expense_number }} has been checked and verified?')">
                                        @csrf
                                        <button class="btn btn-primary btn-sm" type="submit">
                                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
                                            Confirm &amp; Verify
                                        </button>
                                    </form>
                                @else
                                    <span style="color: var(--muted); font-size: 11px;">Awaiting Accountant</span>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="ta-c" style="padding: 32px; color: var(--muted);">No approved or rejected bills waiting for confirmation.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Tab: Confirmed Bills --}}
        <div class="table-wrap" data-expense-tab="confirmed" hidden>
            <table class="table" style="font-size: 11.5px;">
                <thead>
                    <tr>
                        <th>Expense No</th>
                        <th>Date</th>
                        <th>Submitted By</th>
                        <th>Project</th>
                        <th>Vendor</th>
                        <th class="num">Amount (AED)</th>
                        <th>Decision</th>
                        <th>Verified By</th>
                        <th class="ta-c">Receipt / Physical Bill</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($verifiedExpenses as $exp)
                        <tr>
                            <td class="strong">{{ $exp->expense_number }}</td>
                            <td>{{ $exp->date->format('d M Y') }}</td>
                            <td><b>{{ $exp->user->name }}</b></td>
                            <td>
                                @if($exp->project)
                                    <a href="{{ route('projects.show', $exp->project) }}" style="color: var(--primary); text-decoration: none; font-weight: 500;">{{ $exp->project->project_number }}</a>
                                @else
                                    <span style="color: var(--muted);">General / Overhead</span>
                                @endif
                            </td>
                            <td><b>{{ $exp->vendor_name ?: '—' }}</b></td>
                            <td class="num"><b>{{ number_format($exp->grand_total, 2) }}</b></td>
                            <td>
                                <span class="pill pill-{{ $exp->statusTone() }}">{{ ucfirst($exp->status) }}</span>
                                <div style="font-size: 10px; color: var(--muted); margin-top: 2px;">{{ $exp->approvedBy?->name ?? '—' }}</div>
                            </td>
                            <td>
                                <span class="pill pill-green">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
                                    Verified
                                </span>
                                <div style="font-size: 10px; color: var(--muted); margin-top: 2px;">
                                    {{ $exp->verifiedBy?->name ?? '—' }} · <time data-local-dt="datetime" datetime="{{ $exp->verified_at->toIso8601String() }}">{{ $exp->verified_at->format('d M Y, h:i A') }}</time>
                                </div>
                            </td>
                            <td class="ta-c">
                                @include('finance.partials.bill-files', ['exp' => $exp])
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="ta-c" style="padding: 32px; color: var(--muted);">No confirmed bills yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if($verifiedExpenses->count() >= 100)
                <div style="padding: 10px 14px; font-size: 11px; color: var(--muted);">Showing the 100 most recently confirmed bills.</div>
            @endif
        </div>
    </section>

    {{-- Pending Internal Transfers Feed --}}
    <section class="card" id="pendingTransfersTable" >
        <header class="card-head">
            <h2>
                <span class="head-ic">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
                </span>
                Pending Internal Transfers
                @if($pendingTransfers->count() > 0)
                    <span class="pill pill-warning" style="margin-left: 8px;">{{ $pendingTransfers->count() }} Pending</span>
                @endif
            </h2>
        </header>

        <div class="table-wrap">
            <table class="table" style="font-size: 11.5px;">
                <thead>
                    <tr>
                        <th>Transfer No</th>
                        <th>Date</th>
                        <th>Disbursed From</th>
                        <th>Recipient Engineer</th>
                        <th>Branch</th>
                        <th>Payment Method</th>
                        <th class="num">Amount (AED)</th>
                        <th>Stage</th>
                        <th class="ta-c">Decision</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pendingTransfers as $tr)
                        @php
                            $transferDetails = $tr->detailsPayload(auth()->user());
                            $needsMyAction = collect($transferDetails['can'])->except('edit')->contains(true);
                        @endphp
                        <tr class="clickable" data-transfer='@json($transferDetails)' onclick="onTransferRowClick(event, this)" @if($tr->status === \App\Models\Transfer::STATUS_RECEIVER_APPROVED) style="background: var(--blue-soft, #eef4ff);" @endif>
                            <td class="strong">{{ $tr->transfer_number }}</td>
                            <td>{{ $tr->date->format('d M Y') }}</td>
                            <td>{{ $transferDetails['from'] }}</td>
                            <td>
                                <b>{{ $tr->toUser->name }}</b>
                                <div style="font-size: 10px; color: var(--muted);">Current Balance: AED {{ number_format($tr->toUser->cash_balance, 2) }}</div>
                            </td>
                            <td>{{ $tr->branch->name }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $tr->payment_method)) }}</td>
                            <td class="num"><b>{{ number_format($tr->amount, 2) }}</b></td>
                            <td>
                                <span class="pill pill-{{ $tr->statusTone() }}">{{ $tr->statusLabel() }}</span>
                                @if($tr->receiverApprovedBy)
                                    <div style="font-size: 10px; color: var(--muted); margin-top: 2px;">
                                        Accepted by {{ $tr->receiverApprovedBy->name }}
                                        @if($tr->receiver_approved_at)
                                            · <time data-local-dt="datetime" datetime="{{ $tr->receiver_approved_at->toIso8601String() }}">{{ $tr->receiver_approved_at->format('d M Y, h:i A') }}</time>
                                        @endif
                                    </div>
                                @endif
                                @if($tr->notes)
                                    <div style="font-size: 10px; color: var(--muted); max-width: 180px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="{{ $tr->notes }}">{{ $tr->notes }}</div>
                                @endif
                            </td>
                            <td class="ta-c">
                                <button class="btn {{ $needsMyAction ? 'btn-primary' : 'btn-ghost' }} btn-sm" type="button" onclick='openTransferDetails(@json($transferDetails))'>
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    {{ $needsMyAction ? 'View & Action' : 'View' }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="ta-c" style="padding: 32px; color: var(--muted);">
                                <svg class="ic" style="width: 28px; height: 28px; stroke: #10b981; margin-bottom: 6px;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-check"/></svg>
                                <div>No pending transfer requests. Float distributions are up to date!</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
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
        const saved = sessionStorage.getItem('financeExpenseTab');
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

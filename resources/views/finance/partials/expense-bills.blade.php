{{--
    Expense Bills card (pending approval → awaiting confirmation → confirmed) with its Reject popup and tab script.
    Shown on the Finance page, and on the Expenses page for accountants. Needs $pendingExpenses, $awaitingVerificationExpenses
    and $verifiedExpenses (ExpenseService::paginatedBillQueues), and the shared expenses.partials.form-modal on the page.
--}}
    {{-- Expense Bills: pending approval → awaiting confirmation → confirmed --}}
    <section class="card" id="pendingExpensesTable">
        <header class="card-head bill-head">
            <h2>Expense Bills</h2>
            <form method="GET" action="{{ url()->current() }}#pendingExpensesTable" class="bill-search" role="search">
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="bill_search" value="{{ request('bill_search') }}" placeholder="Search bills, vendor, engineer..." aria-label="Search expense bills by expense no, vendor, bill no or engineer" title="Search by expense no, vendor, bill no or engineer" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                    <select name="bill_status" aria-label="Filter expense bills by status" onchange="this.form.submit()">
                        @foreach(\App\Services\ExpenseService::BILL_STATUS_FILTERS as $statusKey => $statusLabel)
                            <option value="{{ $statusKey }}" @selected(request('bill_status', 'all') === $statusKey)>{{ $statusLabel }}</option>
                        @endforeach
                    </select>
                </span>
            </form>
            <div class="seg bill-tabs" role="tablist" aria-label="Expense bill stage">
                <label><input type="radio" name="expense_tab" value="pending" checked onchange="showExpenseTab(this.value)"><span><em class="bt-long">Pending Approval/Confirmation</em><small class="bt-short">Pending</small><b>{{ $pendingExpenses->total() }}</b></span></label>
                <label><input type="radio" name="expense_tab" value="awaiting" onchange="showExpenseTab(this.value)"><span><em class="bt-long">Confirmed (Awaiting Bills)</em><small class="bt-short">Awaiting Bills</small><b>{{ $awaitingVerificationExpenses->total() }}</b></span></label>
                <label><input type="radio" name="expense_tab" value="confirmed" onchange="showExpenseTab(this.value)"><span><em class="bt-long">Approved (Bills Received)</em><small class="bt-short">Bills Received</small><b>{{ $verifiedExpenses->total() }}</b></span></label>
            </div>
        </header>

        {{-- Tab: Pending Approval/Confirmation --}}
        <div class="bill-panel" data-expense-tab="pending">
            <ul class="bill-cards">
                @forelse($pendingExpenses as $exp)
                    @php
                        $canEditExpense = auth()->user()->can('update', $exp) && ! ($isTransferLocked ?? false);
                        $editPayload = $canEditExpense ? $exp->editPayload() : null;
                    @endphp
                    <li class="bill-card is-pending {{ $canEditExpense ? 'clickable' : '' }}" @if($canEditExpense) title="Click to edit {{ $exp->expense_number }}" data-expense='@json($editPayload)' onclick="onPendingExpenseRowClick(event, this)" @endif>
                        <div class="bill-top">
                            <div class="bill-id">
                                <strong>{{ $exp->expense_number }}</strong>
                                <small>{{ $exp->date->format('d M Y') }} · {{ $exp->branch->name }}</small>
                            </div>
                            <span class="pill {{ match ($exp->type) { 'cash' => 'pill-info', 'credit_bill' => 'pill-amber', default => 'pill-purple' } }}">{{ $exp->paymentLabel() }}</span>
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
                            @if(auth()->user()->can('expenses.approve') && ! ($isTransferLocked ?? false))
                                <button class="btn btn-danger btn-sm" type="button" onclick="openRejectExpenseModal({{ json_encode($exp) }})">
                                    Reject
                                </button>
                                {{-- physical bill in hand and correct: approve and verify in one step, straight to Approved (Bills Received) --}}
                                <form action="{{ route('finance.expenses.approve', $exp) }}" method="POST" data-confirm="The physical bill for {{ $exp->expense_number }} has been received and checked. The expense will be approved and moved to Approved (Bills Received)." data-confirm-title="Approve expense?" data-confirm-ok="Approve" data-confirm-tone="success">
                                    @csrf
                                    <input type="hidden" name="verify_bill" value="1">
                                    <button class="btn btn-success btn-sm" type="submit">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                                        Approve
                                    </button>
                                </form>
                                {{-- physical bill is late: approve now, the card waits in Confirmed (Awaiting Bills) --}}
                                <form action="{{ route('finance.expenses.approve', $exp) }}" method="POST" data-confirm="The physical bill for {{ $exp->expense_number }} has not been checked yet. The expense will be confirmed and moved to Confirmed (Awaiting Bills) until the bill arrives." data-confirm-title="Confirm without bill?" data-confirm-ok="Confirm &amp; Verify" data-confirm-icon="clock">
                                    @csrf
                                    <button class="btn btn-primary btn-sm" type="submit">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
                                        Confirm &amp; Verify
                                    </button>
                                </form>
                            @elseif($isTransferLocked ?? false)
                                <span class="bill-muted">Locked until pending transfer resolved</span>
                            @else
                                <span class="bill-muted">Awaiting Accountant</span>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="bill-empty">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                        {{ request('bill_search') || request('bill_status', 'all') !== 'all' ? 'No pending bills match your search.' : 'No pending expenses! All submitted expenses have been processed.' }}
                    </li>
                @endforelse
            </ul>
            {{ $pendingExpenses->links() }}
        </div>

        {{-- Tab: Confirmed (Awaiting Bills): approved, bill not yet verified --}}
        <div class="bill-panel" data-expense-tab="awaiting" hidden>
            <ul class="bill-cards">
                @forelse($awaitingVerificationExpenses as $exp)
                    <li class="bill-card is-{{ $exp->status }} clickable" title="Click to view {{ $exp->expense_number }}" data-expense-view='@json($exp->viewPayload())' onclick="onExpenseBillViewClick(event, this)">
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
                                </dd>
                            </div>
                        </dl>

                        <div class="bill-files-row">
                            @include('finance.partials.bill-files', ['exp' => $exp])
                        </div>

                        {{-- the late physical bill has arrived: approve it, the card moves to Approved (Bills Received) --}}
                        <div class="bill-actions">
                            <button class="btn btn-ghost btn-sm" type="button" onclick="openExpenseViewModal(this.closest('[data-expense-view]'))">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                View
                            </button>
                            @if(auth()->user()->can('verify', $exp) && ! ($isTransferLocked ?? false))
                                <form action="{{ route('finance.expenses.verify', $exp) }}" method="POST" data-confirm="The physical bill for {{ $exp->expense_number }} has been received and checked. The expense will move to Approved (Bills Received)." data-confirm-title="Approve expense?" data-confirm-ok="Approve" data-confirm-tone="success">
                                    @csrf
                                    <button class="btn btn-success btn-sm" type="submit">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                                        Approve
                                    </button>
                                </form>
                            @endif
                        </div>

                    </li>
                @empty
                    <li class="bill-empty">{{ request('bill_search') || request('bill_status', 'all') !== 'all' ? 'No bills awaiting receipt match your search.' : 'No bills awaiting receipt.' }}</li>
                @endforelse
            </ul>
            {{ $awaitingVerificationExpenses->links() }}
        </div>

        {{-- Tab: Approved (Bills Received) --}}
        <div class="bill-panel" data-expense-tab="confirmed" hidden>
            <ul class="bill-cards">
                @forelse($verifiedExpenses as $exp)
                    <li class="bill-card is-verified clickable" title="Click to view {{ $exp->expense_number }}" data-expense-view='@json($exp->viewPayload())' onclick="onExpenseBillViewClick(event, this)">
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

                        <div class="bill-actions">
                            <button class="btn btn-ghost btn-sm" type="button" onclick="openExpenseViewModal(this.closest('[data-expense-view]'))">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                View Details
                            </button>
                        </div>
                    </li>
                @empty
                    <li class="bill-empty">{{ request('bill_search') || request('bill_status', 'all') !== 'all' ? 'No received bills match your search.' : 'No bills received yet.' }}</li>
                @endforelse
            </ul>
            {{ $verifiedExpenses->links() }}
        </div>
    </section>

{{-- Reject Expense popup: same look as the app confirm popups, with the reason box --}}
<div class="modal-wrap confirm-wrap" id="rejectExpenseModal" style="display: none;" onclick="if(event.target === this) closeRejectExpenseModal()">
    <div class="modal confirm-modal reject-modal" role="dialog" aria-modal="true" aria-labelledby="rejectExpenseTitle">
        <span class="confirm-icon tone-danger" aria-hidden="true">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-x"/></svg>
        </span>
        <h3 id="rejectExpenseTitle">Reject Expense?</h3>
        <p>Expense <strong id="rejectExpenseNumber"></strong> will be rejected. The reason is logged and shown to the engineer.</p>

        <form id="rejectExpenseForm" method="POST" action="">
            @csrf
            <div class="field">
                <label class="label req" for="expRejectReason">Rejection Reason</label>
                <textarea class="textarea" id="expRejectReason" name="reason" rows="3" required placeholder="e.g. Receipt unreadable, missing tax invoice number, or wrong project code."></textarea>
            </div>
            <div class="confirm-actions">
                <button class="btn btn-ghost" type="button" onclick="closeRejectExpenseModal()">Cancel</button>
                <button class="btn btn-danger" type="submit">Reject Expense</button>
            </div>
        </form>
    </div>
</div>

{{-- View Expense Modal (shared with Expense History) --}}
@include('expenses.partials.view-modal')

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

    // Clicking an approved/verified expense bill card opens its detailed read-only View Expense modal.
    function onExpenseBillViewClick(event, card) {
        if (event.target.closest('a, button, form, input, select, textarea')) return;
        openExpenseViewModal(card);
    }

    function openRejectExpenseModal(expense) {
        document.getElementById('rejectExpenseNumber').innerText = expense.expense_number;
        document.getElementById('rejectExpenseForm').action = '/finance/expenses/' + expense.id + '/reject';
        document.getElementById('expRejectReason').value = '';
        document.getElementById('rejectExpenseModal').style.display = 'grid';
        document.getElementById('expRejectReason').focus();
    }

    function closeRejectExpenseModal() {
        document.getElementById('rejectExpenseModal').style.display = 'none';
    }
</script>
@endpush

{{-- Expense History table with its View popup; on Expenses for most users, on Finance for accountants.
     Needs $expenses (paginator) and $tab, plus the Edit Expense popup (expenses.partials.form-modal) on the page. --}}
{{-- Expense History: same layout as the dashboard's Recent Leads table (search + icon filters, avatar cells, cards on mobile) --}}
<section class="card" id="expensesTable">
    <header class="card-head recent-head">
        <h2>Expense History</h2>
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#expensesTable" id="expenseFilterForm" class="recent-filters">
                @include('partials.keep-sort')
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
                            'void' => 'Voided',
                            'cash' => 'Cash Only',
                            'card' => 'Card Only',
                            'credit_bill' => 'Credit Bills Only',
                        ] as $tKey => $tLabel)
                            <option value="{{ $tKey }}" {{ $tab === $tKey ? 'selected' : '' }}>{{ $tLabel }}</option>
                        @endforeach
                    </select>
                </span>

                @php $expensePeriod = request('period', 'all'); @endphp
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                    <select name="period" id="expensePeriod" aria-label="Date period" onchange="document.getElementById('expenseFilterForm').submit()">
                        @foreach([
                            'all' => 'All Time',
                            'month' => 'This Month',
                            '7' => 'Last 7 Days',
                            '30' => 'Last 30 Days',
                            'year' => 'This Year',
                        ] as $pKey => $pLabel)
                            <option value="{{ $pKey }}" @selected($expensePeriod === (string) $pKey)>{{ $pLabel }}</option>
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

    <div class="table-wrap recent-wrap">
        <table class="table" id="expenseHistoryTable">
            <thead>
                <tr>
                    <th class="dt-no">Sl No</th>
                    <th>Exp No</th>
                    <th>Submitted By</th>
                    <th>Project</th>
                    <th>Vendor</th>
                    <th>Type</th>
                    <th class="num">Amount (AED)</th>
                    <th>Status</th>
                    @include('partials.date-sort', ['sortKey' => 'expense_sort', 'sortPage' => 'page', 'sortAnchor' => 'expensesTable'])
                    <th class="ta-c">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($expenses as $exp)
                    @php
                        $canEditExpense = auth()->user()->can('update', $exp) && ! ($isTransferLocked ?? false);
                        $receiptUrl = $exp->receipt_file ? asset('storage/' . $exp->receipt_file) : null;
                    @endphp
                    <tr class="clickable" title="Click to {{ $canEditExpense ? 'edit' : 'view' }} {{ $exp->expense_number }}" data-expense-view='@json($exp->viewPayload())' @if($canEditExpense) data-expense='@json($exp->editPayload())' @endif>
                        <td class="dt-no" data-label="Sl No">{{ $loop->iteration + ($expenses->currentPage() - 1) * $expenses->perPage() }}</td>
                        <td class="strong x-no">{{ $exp->expense_number }}</td>
                        <td class="x-who">
                            <span class="cell-who">
                                <span class="avatar sm av-{{ $avTone($exp->user->name) }}" aria-hidden="true">{{ $initials($exp->user->name) }}</span>
                                <span class="cell-text">
                                    {{ $exp->user->name }}
                                    <small>{{ $exp->branch?->name ?? '—' }}</small>
                                </span>
                            </span>
                        </td>
                        <td class="x-proj">
                            <span class="cell-text">
                                @if($exp->project)
                                    <a href="{{ route('projects.show', $exp->project) }}" class="rl-link">{{ $exp->project->project_number }}</a>
                                @else
                                    <span style="color: var(--muted);">General / Overhead</span>
                                @endif
                                <small>{{ $exp->categoryLabel() }}{{ $exp->wages_party ? ' · ' . $exp->wages_party : '' }}{{ $exp->travelModeLabel() ? ' · ' . $exp->travelModeLabel() : '' }}{{ $exp->vehicle ? ' · ' . $exp->vehicle->display_label : '' }}</small>
                            </span>
                        </td>
                        <td class="x-vendor" data-label="Vendor">
                            <span class="cell-text" data-tip-overflow="{{ trim(($exp->vendor_name ?: '') . ($exp->description ? ' — ' . $exp->description : ''), ' —') }}">
                                {{ $exp->vendor_name ?: '—' }}
                                @if($exp->bill_number)<small>Ref {{ $exp->bill_number }}</small>@endif
                            </span>
                        </td>
                        <td class="x-type">
                            @php [$payTone, $payIcon] = $exp->paymentStyle(); @endphp
                            <span class="pill pill-{{ $payTone }} src-pill">
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $payIcon }}"/></svg>
                                {{ $exp->paymentLabel() }}
                            </span>
                        </td>
                        <td class="num x-amt">
                            <b>{{ number_format($exp->grand_total, 2) }}</b>
                        </td>
                        <td class="x-status">
                            <span class="pill pill-{{ $exp->statusTone() }}" title="{{ $exp->rejection_reason }}"><i></i>{{ ucfirst($exp->status) }}</span>
                        </td>
                        <td class="x-date">
                            <span class="cell-date">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                {{ $exp->date->format('d M Y') }}
                            </span>
                        </td>
                        <td class="ta-c cell-act x-act">
                            <span class="row-actions">
                                <button type="button" class="act view" title="View Expense" aria-label="View {{ $exp->expense_number }}" data-view-expense>
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                </button>
                                @if($canEditExpense)
                                    <button type="button" class="act edit" title="{{ $exp->status === 'rejected' ? 'Edit & Resubmit' : 'Edit Expense' }}" aria-label="{{ $exp->status === 'rejected' ? 'Edit & Resubmit' : 'Edit' }} {{ $exp->expense_number }}" data-edit-expense>
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                    </button>
                                @endif
                                @if($receiptUrl)
                                    <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" data-attachment-window class="act attach" title="View Attachment" aria-label="View attachment for {{ $exp->expense_number }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-paperclip"/></svg>
                                    </a>
                                @endif
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td class="empty" colspan="10" style="padding: 24px; text-align: center; color: var(--muted);">
                            {{ request('search') || $tab !== 'all' || request('period', 'all') !== 'all' ? 'No expenses match your search criteria.' : 'No expenses recorded yet.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- outside the scrolling table box, so it stays pinned under the rows --}}
    {{ $expenses->withQueryString()->links() }}
</section>

{{-- View Expense Modal (shared with Expense Bills) --}}
@include('expenses.partials.view-modal')

@push('scripts')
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
</script>
@endpush

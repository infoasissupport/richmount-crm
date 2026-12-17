{{-- Expense History table with its View popup; on Expenses for most users, on Finance for accountants.
     Needs $expenses (paginator) and $tab, plus the Edit Expense popup (expenses.partials.form-modal) on the page. --}}
{{-- Expense History: same layout as the dashboard's Recent Leads table (search + icon filters, avatar cells, cards on mobile) --}}
<section class="card" id="expensesTable">
    <header class="card-head recent-head">
        <h2>Expense History</h2>
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#expensesTable" id="expenseFilterForm" class="recent-filters">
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
                                <small>{{ $exp->categoryLabel() }}{{ $exp->wages_party ? ' · ' . $exp->wages_party : '' }}{{ $exp->vehicle ? ' · ' . $exp->vehicle->display_label : '' }}</small>
                            </span>
                        </td>
                        <td class="x-vendor" data-label="Vendor">
                            <span class="cell-text" data-tip-overflow="{{ trim(($exp->vendor_name ?: '') . ($exp->description ? ' — ' . $exp->description : ''), ' —') }}">
                                {{ $exp->vendor_name ?: '—' }}
                                @if($exp->bill_number)<small>Ref {{ $exp->bill_number }}</small>@endif
                            </span>
                        </td>
                        <td class="x-type">
                            <span class="pill pill-{{ $exp->type === 'cash' ? 'blue' : 'purple' }} src-pill">
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $exp->type === 'cash' ? 'wallet' : 'credit-card' }}"/></svg>
                                {{ ucfirst($exp->type) }}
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
                                    <a href="{{ $receiptUrl }}" target="_blank" rel="noopener" @if($attachmentPreview = \App\Support\FilePreview::type($exp->receipt_file)) data-preview="{{ $attachmentPreview }}" data-preview-title="Attachment · {{ $exp->expense_number }}" @endif class="act attach" title="View Attachment" aria-label="View attachment for {{ $exp->expense_number }}">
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
        const summary = data.summary || {};

        // header strip: expense type, date · branch | total (incl. VAT)
        const hero = el('div', 'xv-hero');
        const heroMain = el('div', 'xv-hero-main');
        heroMain.appendChild(el('span', 'xv-eyebrow', 'Expense Type'));
        heroMain.appendChild(el('strong', 'xv-type', summary.category || 'Expense'));
        heroMain.appendChild(el('span', 'xv-meta', [summary.date, summary.branch].filter(Boolean).join(' · ')));
        const heroTotal = el('div', 'xv-hero-total');
        heroTotal.appendChild(el('span', 'xv-eyebrow', 'Total'));
        heroTotal.appendChild(el('strong', 'xv-amount', data.totals.total));
        heroTotal.appendChild(el('span', 'xv-meta', 'incl. ' + data.totals.vat_label + ' ' + data.totals.vat));
        hero.append(heroMain, heroTotal);
        body.appendChild(hero);

        // detail boxes (rows already shown in the header are left out)
        const shownAbove = ['Expense Type', 'Date', 'Branch', 'Approved By'];
        Object.entries(data.sections || {}).forEach(([title, rows]) => {
            rows = rows.filter(([label]) => !shownAbove.includes(label));
            if (!rows.length) return;
            const section = el('section', 'xv-box');
            section.appendChild(el('h4', 'xv-box-title', title === 'Expense' ? 'Details' : title));
            const grid = el('dl', 'xv-grid');
            rows.forEach(([label, value]) => {
                const item = el('div', 'xv-item' + (label === 'Vendor Address' ? ' wide' : ''));
                item.appendChild(el('dt', null, label));
                item.appendChild(el('dd', null, value));
                grid.appendChild(item);
            });
            section.appendChild(grid);
            body.appendChild(section);
        });

        if (data.items && data.items.length) {
            const section = el('section', 'xv-box');
            section.appendChild(el('h4', 'xv-box-title', 'Line Items'));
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

        // amount: subtotal | VAT | total
        const amounts = el('div', 'xv-amounts');
        [['Subtotal', data.totals.subtotal], [data.totals.vat_label, data.totals.vat], ['Total', data.totals.total]].forEach(([label, value], i) => {
            const cell = el('div', 'xv-amount-cell' + (i === 2 ? ' grand' : ''));
            cell.appendChild(el('span', null, label));
            cell.appendChild(el('b', null, value));
            amounts.appendChild(cell);
        });
        body.appendChild(amounts);

        if (data.description) {
            const section = el('section', 'xv-box');
            section.appendChild(el('h4', 'xv-box-title', 'Notes'));
            section.appendChild(el('p', 'exp-view-note', data.description));
            body.appendChild(section);
        }

        if (summary.approval) {
            const approved = el('div', 'xv-approval');
            approved.innerHTML = '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>';
            approved.appendChild(el('span', null, 'Approved by ' + summary.approval));
            body.appendChild(approved);
        }

        const attach = document.getElementById('expenseViewAttachment');
        attach.hidden = !data.receipt_url;
        if (data.receipt_url) {
            attach.href = data.receipt_url;
            // images and PDFs open in the preview popup (public/js/file-preview.js) instead of a new tab
            const ext = (data.receipt_url.split(/[?#]/)[0].split('.').pop() || '').toLowerCase();
            const previewType = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg'].includes(ext) ? 'image' : (ext === 'pdf' ? 'pdf' : '');
            if (previewType) {
                attach.dataset.preview = previewType;
                attach.dataset.previewTitle = 'Attachment · ' + data.expense_number;
            } else {
                delete attach.dataset.preview;
                delete attach.dataset.previewTitle;
            }
        }

        document.getElementById('expenseViewModal').style.display = 'grid';
    }

    function closeExpenseViewModal() {
        document.getElementById('expenseViewModal').style.display = 'none';
    }
</script>
@endpush

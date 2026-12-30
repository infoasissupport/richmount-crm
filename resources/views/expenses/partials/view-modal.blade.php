{{-- Read-only View Expense Modal (opened via openExpenseViewModal(el) where el has data-expense-view JSON). --}}
@once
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
            <button id="expenseViewVoidBtn" class="btn btn-danger" type="button" style="margin-right: auto;" hidden>Void</button>
            <a id="expenseViewAttachment" class="btn btn-ghost" href="#" target="_blank" rel="noopener" data-attachment-window hidden>
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-paperclip"/></svg>
                View Attachment
            </a>
            <button class="btn btn-primary" type="button" onclick="closeExpenseViewModal()">Close</button>
        </div>
    </div>
</div>
@endonce

@pushOnce('scripts')
<script>
    // Fills the read-only View Expense popup (textContent only — values come from the database).
    function openExpenseViewModal(row) {
        if (!row || !row.dataset.expenseView) return;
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
        const shownAbove = ['Expense Type', 'Date', 'Branch', 'Approved By', 'Rejected By'];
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
        } else if (summary.rejection) {
            const rejected = el('div', 'xv-rejection');
            rejected.innerHTML = '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>';
            rejected.appendChild(el('span', null, 'Rejected by ' + summary.rejection));
            body.appendChild(rejected);
        }

        const attach = document.getElementById('expenseViewAttachment');
        attach.hidden = !data.receipt_url;
        if (data.receipt_url) {
            attach.href = data.receipt_url;
        }

        const viewVoidBtn = document.getElementById('expenseViewVoidBtn');
        if (viewVoidBtn) {
            const canVoid = Boolean(data.can_void && data.void_url);
            viewVoidBtn.hidden = !canVoid;
            viewVoidBtn.onclick = canVoid
                ? () => window.submitExpenseVoid && window.submitExpenseVoid(data.void_url, data.expense_number)
                : null;
        }

        document.getElementById('expenseViewModal').style.display = 'grid';
    }

    function closeExpenseViewModal() {
        document.getElementById('expenseViewModal').style.display = 'none';
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeExpenseViewModal();
    });
</script>
@endPushOnce

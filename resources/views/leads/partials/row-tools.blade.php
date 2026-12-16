{{--
    Behaviour for leads.partials.table rows: the ⋮ row menu, the Quick view drawer and the edit buttons
    (edit opens leads.partials.form-modal, which the page must include for users who can edit). Include once per page.
--}}
<div class="drawer-wrap" id="leadDrawer" style="display: none;">
    <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="leadDrawerTitle">
        <div class="drawer-head">
            <h3 id="leadDrawerTitle">Lead Details</h3>
            <button class="icon-btn" type="button" data-drawer-close aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div class="drawer-body">
            <div class="dr-hero">
                <span class="avatar lg" data-f="avatar"></span>
                <div><h4 data-f="name"></h4><p data-f="subject"></p></div>
                <span class="pill" data-f="status"></span>
            </div>
            <ol class="stepper" data-f="stepper"></ol>
            <dl class="kv" data-f="rows"></dl>
        </div>
        <div class="drawer-foot">
            <a class="btn btn-primary" data-f="quote" hidden>
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-plus"/></svg>
                <span data-f="quoteLabel">Create Quotation</span>
            </a>
            <a class="btn btn-ghost" data-f="open">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                Open lead
            </a>
            <button type="button" class="btn btn-ghost" data-f="edit">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                Edit lead
            </button>
        </div>
    </aside>
</div>

{{-- Close Lead from a row: one popup for the whole table, filled from the clicked button's data-close-lead --}}
<div class="modal-wrap confirm-wrap" id="rowCloseLeadModal" style="display: none;" onclick="if(event.target === this) closeRowCloseLead()">
    <div class="modal confirm-modal reject-modal" role="dialog" aria-modal="true" aria-labelledby="rowCloseLeadTitle">
        <span class="confirm-icon tone-danger" aria-hidden="true">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-x"/></svg>
        </span>
        <h3 id="rowCloseLeadTitle">Close Lead?</h3>
        <p>Lead <strong data-close-number>{{ old('close_lead_number') }}</strong> will be marked <strong>Closed</strong>. Tell us why it can't be taken on.</p>
        <form id="rowCloseLeadForm" method="POST" action="{{ old('close_lead_url') }}">
            @csrf
            <input type="hidden" name="close_lead_url" value="{{ old('close_lead_url') }}">
            <input type="hidden" name="close_lead_number" value="{{ old('close_lead_number') }}">
            <div class="field">
                <label class="label req" for="rowCloseLeadReason">Reason for Closing</label>
                <textarea class="textarea" id="rowCloseLeadReason" name="close_reason" rows="3" required minlength="3" maxlength="1000" placeholder="e.g. Outside our scope of work, client cancelled the enquiry, or no capacity in this period.">{{ old('close_reason') }}</textarea>
                @error('close_reason')<small class="field-error" style="color: var(--red); font-size: 12px;">{{ $message }}</small>@enderror
            </div>
            <div class="confirm-actions">
                <button class="btn btn-ghost" type="button" onclick="closeRowCloseLead()">Cancel</button>
                <button class="btn btn-danger" type="submit">Close Lead</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    function openRowCloseLead(d) {
        const wrap = document.getElementById('rowCloseLeadModal');
        const form = document.getElementById('rowCloseLeadForm');
        if (d) {
            form.action = d.url;
            form.close_lead_url.value = d.url;
            form.close_lead_number.value = d.number;
            wrap.querySelector('[data-close-number]').textContent = d.number;
            form.close_reason.value = '';
            wrap.querySelectorAll('.field-error').forEach(el => el.remove());
        }
        wrap.style.display = 'flex';
        wrap.classList.add('open');
        setTimeout(() => form.close_reason.focus(), 50);
    }
    function closeRowCloseLead() {
        const wrap = document.getElementById('rowCloseLeadModal');
        wrap.classList.remove('open');
        wrap.style.display = 'none';
    }
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-close-lead]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        openRowCloseLead(JSON.parse(btn.dataset.closeLead));
    }, true);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && document.getElementById('rowCloseLeadModal').style.display !== 'none') closeRowCloseLead();
    });
    // a rejected reason sends the user back here: reopen the popup with the message
    @if($errors->has('close_reason') && old('close_lead_url'))
        document.addEventListener('DOMContentLoaded', () => openRowCloseLead(null));
    @endif

    // Row "more" menus: .popover is position:fixed, so place it under the button (flip up near the bottom edge)
    let openRowMenu = null;
    function closeRowMenu() {
        if (!openRowMenu) return;
        openRowMenu.menu.hidden = true;
        openRowMenu.btn.setAttribute('aria-expanded', 'false');
        openRowMenu = null;
    }
    function openRowMenuFor(btn) {
        const menu = btn.nextElementSibling;
        menu.hidden = false;
        const r = btn.getBoundingClientRect(), w = menu.offsetWidth, h = menu.offsetHeight;
        let top = r.bottom + 6;
        if (top + h > window.innerHeight - 8) top = Math.max(8, r.top - h - 6);
        menu.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
        menu.style.top = top + 'px';
        btn.setAttribute('aria-expanded', 'true');
        openRowMenu = { btn, menu };
    }

    // Lead Quick view drawer
    const LEAD_STAGES = [['new', 'New'], ['draft', 'Draft'], ['sent', 'Sent'], ['awarded', 'Awarded']];
    const svgIcon = (name, cls) => `<svg class="ic${cls ? ' ' + cls : ''}" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-${name}"/></svg>`;
    const escHtml = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    function openLeadDrawer(d) {
        const wrap = document.getElementById('leadDrawer');
        const f = name => wrap.querySelector(`[data-f="${name}"]`);
        const avatar = f('avatar');
        avatar.className = `avatar lg av-${d.tone}`;
        avatar.textContent = d.initials;
        f('name').textContent = d.name;
        f('subject').textContent = d.subject || '';
        f('status').className = `pill pill-${d.statusTone}`;
        f('status').innerHTML = `<i></i>${escHtml(d.status)}`;
        const idx = LEAD_STAGES.findIndex(s => s[0] === d.stage);
        f('stepper').innerHTML = LEAD_STAGES.map((s, i) =>
            `<li class="${i < idx ? 'done' : i === idx ? 'current' : ''}"><span>${i < idx ? svgIcon('check', 'xs') : i + 1}</span>${s[1]}</li>`).join('');
        f('rows').innerHTML = d.rows.map(r => `<dt>${escHtml(r[0])}</dt><dd>${escHtml(r[1])}</dd>`).join('');
        f('open').href = d.url;
        const qBtn = f('quote');
        if (qBtn) {
            qBtn.hidden = !d.createQuoteUrl;
            if (d.createQuoteUrl) qBtn.href = d.createQuoteUrl;
            const qLabel = f('quoteLabel');
            if (qLabel) qLabel.textContent = d.createQuoteLabel || 'Create Quotation';
        }
        f('edit').hidden = !d.edit;
        f('edit').onclick = d.edit ? () => { closeLeadDrawer(); openEditLeadModal(d.edit); } : null;
        wrap.style.display = 'flex';
        requestAnimationFrame(() => wrap.classList.add('open'));
        wrap.querySelector('[data-drawer-close]').focus();
    }
    function closeLeadDrawer() {
        const wrap = document.getElementById('leadDrawer');
        if (wrap.style.display === 'none') return;
        wrap.classList.remove('open');
        setTimeout(() => { wrap.style.display = 'none'; }, 200);
    }
    document.getElementById('leadDrawer').addEventListener('mousedown', e => { if (e.target.id === 'leadDrawer') closeLeadDrawer(); });
    document.querySelector('#leadDrawer [data-drawer-close]').addEventListener('click', closeLeadDrawer);

    document.addEventListener('click', function (e) {
        // Direct edit buttons (.act.edit or menu edit item)
        const edBtn = e.target.closest('button[data-edit-lead], .pop-item[data-edit-lead]');
        if (edBtn) {
            closeRowMenu();
            openEditLeadModal(JSON.parse(edBtn.dataset.editLead));
            return;
        }

        // Action cell buttons, menus, and drawer triggers
        const inActions = e.target.closest('.rl-act, .row-actions, [data-row-menu], .row-menu');
        if (inActions) {
            const qv = e.target.closest('[data-quick-view]');
            if (qv) {
                closeRowMenu();
                openLeadDrawer(JSON.parse(qv.dataset.quickView));
                return;
            }
            const btn = e.target.closest('[data-row-menu]');
            if (btn) {
                const same = openRowMenu && openRowMenu.btn === btn;
                closeRowMenu();
                if (!same) openRowMenuFor(btn);
            } else if (!e.target.closest('.row-menu')) {
                closeRowMenu();
            }
            return;
        }

        // Clicking on any table text/cell in a lead row
        const leadRow = e.target.closest('tr[data-edit-lead]');
        if (leadRow && typeof openEditLeadModal === 'function') {
            // Ignore if user is selecting/highlighting text
            const selection = window.getSelection ? window.getSelection().toString() : '';
            if (selection && selection.length > 0) {
                return;
            }

            // Allow Ctrl / Cmd / Shift or middle click on links to open in a new tab
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) {
                return;
            }

            e.preventDefault();
            closeRowMenu();
            openEditLeadModal(JSON.parse(leadRow.dataset.editLead));
            return;
        }

        if (!e.target.closest('.row-menu')) {
            closeRowMenu();
        }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeRowMenu(); closeLeadDrawer(); } });
    // fixed-position menus would drift away from their button, so close them on any scroll or resize
    document.addEventListener('scroll', closeRowMenu, { passive: true, capture: true });
    window.addEventListener('resize', closeRowMenu);
</script>
@endpush

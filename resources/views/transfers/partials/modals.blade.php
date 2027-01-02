{{--
    Internal Transfer popups shared by the Expenses and Finance pages.
    Rows carry data-transfer='@json($transfer->detailsPayload(auth()->user()))' and call openTransferDetails(...).
    Approve / reject / verify / adjust are only reachable from the details popup, and each asks for confirmation.
--}}

{{-- 1. Internal Transfer Details --}}
<div class="modal-wrap" id="trDetailsModal" style="display: none;" onclick="if (event.target === this) closeTransferPopup('trDetailsModal')">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="trdTitle" style="max-width: 640px;">
        <div class="modal-head">
            <div>
                <h3 id="trdTitle">Internal Transfer Details</h3>
                <p><span id="trdNumber"></span> · <span class="pill" id="trdStatus"></span></p>
            </div>
            <button class="icon-btn" type="button" onclick="closeTransferPopup('trDetailsModal')" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <div class="modal-body" style="display: grid; gap: 14px; grid-auto-rows: max-content; align-content: start; overflow-y: auto;">
            <div style="text-align: center; padding: 14px; border-radius: 10px; background: var(--primary-soft);">
                <div style="font-size: 11px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; color: var(--primary);">Transfer Amount</div>
                <div style="font-size: 26px; font-weight: 800; margin-top: 2px;">AED <span id="trdAmount"></span></div>
                <div id="trdOriginal" style="font-size: 12px; color: var(--muted);" hidden></div>
            </div>

            <dl class="kv cols-2">
                <dt>Transfer No</dt><dd id="trdNumber2"></dd>
                <dt>Date</dt><dd id="trdDate"></dd>
                <dt>Sender</dt><dd id="trdFrom"></dd>
                <dt>Receiver</dt><dd id="trdTo"></dd>
                <dt>Method</dt><dd id="trdMethod"></dd>
                <dt>Status</dt><dd id="trdStatusText"></dd>
            </dl>

            <dl class="kv cols-2" id="trdAllocation" style="display: none;">
                <dt>Initiated By</dt><dd id="trdInitiatedBy"></dd>
                <dt>Submitted</dt><dd id="trdSubmittedAt"></dd>
                <dt>Original Amount</dt><dd id="trdOriginalAmount"></dd>
                <dt>Cash Received</dt><dd id="trdReceivedAt"></dd>
            </dl>

            <dl class="kv" style="grid-template-columns: 140px 1fr;">
                <dt>Notes</dt><dd id="trdNotes" style="text-transform: none;"></dd>
                <dt>Remarks</dt><dd id="trdRemarks" style="text-transform: none;"></dd>
            </dl>

            <div>
                <div class="label" style="margin-bottom: 8px; font-weight: 700;">Approval History</div>
                <ol id="trdHistory" style="list-style: none; margin: 0; padding: 0; display: grid; gap: 8px;"></ol>
            </div>
        </div>

        <div class="modal-foot" style="flex-wrap: wrap;">
            <button class="btn btn-ghost" type="button" onclick="closeTransferPopup('trDetailsModal')">Close</button>
            <span style="flex: 1;"></span>
            <button class="btn btn-primary" type="button" id="trdResubmitBtn" hidden onclick="openTransferResubmit()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                Correct &amp; Resubmit
            </button>
            <button class="btn btn-ghost" type="button" id="trdEditBtn" hidden onclick="trdEdit()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                Edit
            </button>
            <button class="btn btn-ghost" type="button" id="trdAdjustBtn" hidden onclick="openTransferAdjust()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                Adjust Amount
            </button>
            <button class="btn btn-danger" type="button" id="trdRejectBtn" hidden onclick="openTransferReject()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                <span id="trdRejectLabel">Reject Transfer</span>
            </button>
            <button class="btn btn-success" type="button" id="trdApproveBtn" hidden onclick="openTransferApprove()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                <span id="trdApproveLabel">Approve Transfer</span>
            </button>
            <button class="btn btn-success" type="button" id="trdVerifyBtn" hidden onclick="openTransferVerify()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-shield"/></svg>
                Verify &amp; Approve
            </button>
        </div>
    </div>
</div>

{{-- 2. Approve confirmation --}}
<div class="modal-wrap" id="trApproveModal" style="display: none;" onclick="if (event.target === this) closeTransferPopup('trApproveModal')">
    <div class="modal modal-sm" role="dialog" aria-modal="true" aria-labelledby="traTitle">
        <div class="modal-head">
            <div style="display: flex; align-items: center; gap: 12px;">
                <span style="width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; background: var(--green-soft); color: var(--green); flex: none;">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
                </span>
                <div>
                    <h3 id="traTitle">Confirm Approval</h3>
                    <p id="traSummary"></p>
                </div>
            </div>
        </div>
        <form id="trApproveForm" method="POST" action="" onsubmit="this.querySelector('[type=submit]').disabled = true">
            @csrf
            <div class="modal-body" style="display: grid; gap: 12px;">
                <p id="traNote" style="margin: 0; font-size: 12.5px; color: var(--text-2);"></p>
                <div class="field">
                    <label class="label" for="traRemarks">Remarks</label>
                    <textarea class="textarea" id="traRemarks" name="remarks" rows="2" maxlength="500" placeholder="Optional remarks for the approval history"></textarea>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeTransferPopup('trApproveModal')">Cancel</button>
                <button class="btn btn-success" type="submit">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    <span id="traSubmitLabel">Yes, Approve</span>
                </button>
            </div>
        </form>
    </div>
</div>

{{-- 3. Reject confirmation --}}
<div class="modal-wrap" id="trRejectModal" style="display: none;" onclick="if (event.target === this) closeTransferPopup('trRejectModal')">
    <div class="modal modal-sm" role="dialog" aria-modal="true" aria-labelledby="trrTitle">
        <div class="modal-head">
            <div style="display: flex; align-items: center; gap: 12px;">
                <span style="width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; background: var(--red-soft, #fdecec); color: var(--red); flex: none;">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                </span>
                <div>
                    <h3 id="trrTitle">Confirm Rejection</h3>
                    <p id="trrSummary"></p>
                </div>
            </div>
        </div>
        <form id="trRejectForm" method="POST" action="" onsubmit="this.querySelector('[type=submit]').disabled = true">
            @csrf
            <div class="modal-body" style="display: grid; gap: 12px;">
                <p id="trrNote" style="margin: 0; font-size: 12.5px; color: var(--text-2);">The transfer will be marked Rejected. No cash balances change.</p>
                <div class="field">
                    <label class="label req" for="trrReason">Reason / Remarks</label>
                    <textarea class="textarea" id="trrReason" name="reason" rows="3" maxlength="500" required placeholder="e.g. Cash was not received."></textarea>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeTransferPopup('trRejectModal')">Cancel</button>
                <button class="btn btn-danger" type="submit">Yes, Reject</button>
            </div>
        </form>
    </div>
</div>

{{-- 4. Accountant verification & final approval --}}
<div class="modal-wrap" id="trVerifyModal" style="display: none;" onclick="if (event.target === this) closeTransferPopup('trVerifyModal')">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="trvTitle">
        <div class="modal-head">
            <div>
                <h3 id="trvTitle">Verify &amp; Final Approve</h3>
                <p id="trvSummary"></p>
            </div>
            <button class="icon-btn" type="button" onclick="closeTransferPopup('trVerifyModal')" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form id="trVerifyForm" method="POST" action="" onsubmit="return submitTransferVerify()">
            @csrf
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="trvAmount">Final Amount (AED)</label>
                        <input class="input" type="number" step="0.01" min="1" id="trvAmount" name="amount" required oninput="updateTransferVerify()">
                    </div>
                    <div class="field">
                        <span class="label">Sender Balance</span>
                        <div class="input" id="trvBalance"></div>
                    </div>
                    <div class="field span-2" id="trvReasonRow" hidden>
                        <label class="label req" for="trvReason">Correction Reason</label>
                        <textarea class="textarea" id="trvReason" name="correction_reason" rows="2" maxlength="500" placeholder="e.g. Only AED 500 was handed over."></textarea>
                    </div>
                    <div class="field span-2">
                        <label class="label" for="trvRemarks">Verification Remarks</label>
                        <textarea class="textarea" id="trvRemarks" name="verification_remarks" rows="2" maxlength="1000" placeholder="e.g. Verified with cash handover slip."></textarea>
                    </div>
                    <div class="sum-box">
                        <div><span>Original Amount</span><b id="trvSumOriginal"></b></div>
                        <div><span>Corrected Amount</span><b id="trvSumFinal"></b></div>
                        <div><span>Difference</span><b id="trvSumDiff"></b></div>
                        <div class="total"><span>Sender balance after approval</span><b id="trvSumBalance"></b></div>
                    </div>
                    <div class="info-box" id="trvError" style="background: var(--red-soft, #fdecec); color: var(--red);" hidden>
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                        <span>The sender does not have enough cash for this amount.</span>
                    </div>
                    <label class="span-2" style="display: flex; gap: 8px; align-items: flex-start; font-size: 12.5px; cursor: pointer;">
                        <input type="checkbox" name="confirm" value="1" id="trvConfirm" required style="margin-top: 2px;">
                        <span>I have verified the final amount and confirm this transaction. Cash balances will be updated and the transfer will be locked.</span>
                    </label>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeTransferPopup('trVerifyModal')">Cancel</button>
                <button class="btn btn-success" type="submit" id="trvSubmit">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Confirm &amp; Final Approve
                </button>
            </div>
        </form>
    </div>
</div>

{{-- 5. Accountant adjustment of an approved transfer --}}
<div class="modal-wrap" id="trAdjustModal" style="display: none;" onclick="if (event.target === this) closeTransferPopup('trAdjustModal')">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="trjTitle">
        <div class="modal-head">
            <div>
                <h3 id="trjTitle">Adjust Approved Transfer</h3>
                <p id="trjSummary"></p>
            </div>
            <button class="icon-btn" type="button" onclick="closeTransferPopup('trAdjustModal')" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form id="trAdjustForm" method="POST" action="" onsubmit="return submitTransferAdjust()">
            @csrf
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="trjAmount">New Amount (AED)</label>
                        <input class="input" id="trjAmount" name="amount" type="number" step="0.01" min="1" required oninput="updateTransferAdjust()">
                    </div>
                    <div class="field">
                        <span class="label">Difference</span>
                        <div class="input" id="trjDiff" style="font-weight: 700;"></div>
                    </div>
                    <div class="field span-2">
                        <label class="label req" for="trjReason">Adjustment Reason</label>
                        <textarea class="textarea" id="trjReason" name="adjustment_reason" rows="2" maxlength="500" required placeholder="e.g. Receiver returned AED 100 unused cash."></textarea>
                    </div>
                    <div class="sum-box" id="trjEffect"></div>
                    <div class="info-box" id="trjError" style="background: var(--red-soft, #fdecec); color: var(--red);" hidden>
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                        <span id="trjErrorText"></span>
                    </div>
                    <label class="span-2" style="display: flex; gap: 8px; align-items: flex-start; font-size: 12.5px; cursor: pointer;">
                        <input type="checkbox" name="confirm" value="1" id="trjConfirm" required style="margin-top: 2px;">
                        <span>I confirm this adjustment. Only the difference moves between the cash balances, and the original amount stays in the history.</span>
                    </label>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeTransferPopup('trAdjustModal')">Cancel</button>
                <button class="btn btn-primary" type="submit" id="trjSubmit">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Save Adjustment
                </button>
            </div>
        </form>
    </div>
</div>

{{-- 6. Correct & Resubmit a rejected transfer --}}
<div class="modal-wrap" id="trResubmitModal" style="display: none;" onclick="if (event.target === this) closeTransferPopup('trResubmitModal')">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="trrsTitle">
        <div class="modal-head">
            <div>
                <h3 id="trrsTitle">Correct &amp; Resubmit Transfer</h3>
                <p id="trrsSummary"></p>
            </div>
            <button class="icon-btn" type="button" onclick="closeTransferPopup('trResubmitModal')" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form id="trResubmitForm" method="POST" action="" onsubmit="this.querySelector('[type=submit]').disabled = true">
            @csrf
            <div class="modal-body">
                <div class="info-box" id="trrsRejectBox" style="background: var(--red-soft, #fdecec); color: var(--red); margin-bottom: 12px;" hidden>
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                    <span id="trrsRejectText"></span>
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="trrsAmount">Corrected Amount (AED)</label>
                        <input class="input" id="trrsAmount" name="amount" type="number" step="0.01" min="1" required>
                    </div>
                    <div class="field">
                        <label class="label req" for="trrsDate">Date</label>
                        <input class="input" id="trrsDate" name="date" type="date" required min="{{ now()->startOfYear()->toDateString() }}" max="{{ now()->toDateString() }}">
                    </div>
                    <div class="field">
                        <label class="label req" for="trrsMethod">Payment Method</label>
                        <select class="select" id="trrsMethod" name="payment_method" required>
                            <option value="cash">Cash</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="card">Card</option>
                            <option value="cheque" hidden>Cheque</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="trrsRef">Reference No.</label>
                        <input class="input" id="trrsRef" name="reference_number" type="text" maxlength="100" placeholder="Optional bank / slip reference">
                    </div>
                    <div class="field span-2">
                        <label class="label" for="trrsNotes">Correction Notes / Remarks</label>
                        <textarea class="textarea" id="trrsNotes" name="notes" rows="2" maxlength="500" placeholder="Explain the correction for the receiver..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeTransferPopup('trResubmitModal')">Cancel</button>
                <button class="btn btn-primary" type="submit" id="trrsSubmit">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Resubmit for Approval
                </button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    (function () {
        let current = null;
        const $id = id => document.getElementById(id);
        const aed = n => 'AED ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const money = n => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const show = id => { $id(id).style.display = 'grid'; };
        const setText = (id, text) => { $id(id).textContent = text == null || text === '' ? '—' : text; };
        const withBranch = (name, branch) => name + (branch ? ' · ' + branch : '');

        window.closeTransferPopup = id => {
            $id(id).style.display = 'none';
            window.dispatchEvent(new CustomEvent('rm:transfer-modal-closed'));
        };

        /** Refresh an open Transfer Details modal if a live update replaces its row underneath. */
        window.syncOpenTransferDetails = function (root) {
            const modal = $id('trDetailsModal');
            if (!modal || modal.style.display === 'none' || !current) return;
            const row = (root || document).querySelector('[data-transfer-id="' + current.id + '"][data-transfer]');
            if (!row) return;
            try {
                const updated = JSON.parse(row.dataset.transfer);
                if (JSON.stringify(updated) !== JSON.stringify(current)) {
                    window.openTransferDetails(updated);
                }
            } catch (e) {}
        };

        /** Clicking a transfer row (but not a link or button inside it) opens the details popup. */
        window.onTransferRowClick = function (event, row) {
            if (event.target.closest('a, button, form, input, select, textarea, label')) return;
            openTransferDetails(JSON.parse(row.dataset.transfer));
        };

        window.openTransferDetails = function (t) {
            current = t;
            setText('trdNumber', t.number);
            setText('trdNumber2', t.number);
            const pill = $id('trdStatus');
            pill.className = 'pill pill-' + t.statusTone;
            pill.textContent = t.statusLabel;
            setText('trdStatusText', t.statusLabel);
            $id('trdAmount').textContent = money(t.amount);
            $id('trdOriginal').hidden = !t.corrected;
            $id('trdOriginal').textContent = t.corrected ? 'Originally ' + aed(t.original) + (t.correctionReason ? ' · ' + t.correctionReason : '') : '';
            setText('trdDate', t.date);
            setText('trdFrom', withBranch(t.from, t.fromBranch));
            setText('trdTo', withBranch(t.to, t.toBranch));
            setText('trdMethod', t.method);
            setText('trdNotes', t.notes);
            setText('trdRemarks', [t.remarks, t.status === 'rejected' ? t.rejectionReason : null].filter(Boolean).join(' · '));

            $id('trdTitle').textContent = t.isCardPayment ? 'Credit Card Bill Payment Details' : (t.isAllocation ? 'Cash Allocation Details' : 'Internal Transfer Details');
            $id('trdAllocation').style.display = t.isAllocation ? '' : 'none';
            setText('trdInitiatedBy', t.initiatedBy);
            setText('trdSubmittedAt', (t.submittedAtIso && window.formatLocalDateTime(t.submittedAtIso, 'datetime')) || t.submittedAt);
            setText('trdOriginalAmount', aed(t.original));
            setText('trdReceivedAt', (t.receivedAtIso && window.formatLocalDateTime(t.receivedAtIso, 'datetime')) || t.receivedAt || (t.status === 'rejected' ? 'Rejected' : 'Not yet confirmed'));
            $id('trdApproveLabel').textContent = t.isAllocation ? 'Confirm Cash Received' : 'Approve Transfer';
            $id('trdRejectLabel').textContent = t.isAllocation ? 'Reject Cash Transfer' : 'Reject Transfer';

            const list = $id('trdHistory');
            list.replaceChildren();
            (t.history.length ? t.history : [{ description: 'No history recorded.' }]).forEach(function (h) {
                const li = document.createElement('li');
                li.style.cssText = 'border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px; font-size: 12px;';
                const head = document.createElement('div');
                head.style.cssText = 'display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap;';
                const who = document.createElement('b');
                who.textContent = h.by ? h.by + (h.role ? ' (' + h.role + ')' : '') : '';
                const when = document.createElement('span');
                when.style.color = 'var(--muted)';
                when.textContent = (h.atIso && window.formatLocalDateTime(h.atIso, 'datetime')) || h.at || '';
                head.append(who, when);
                const what = document.createElement('div');
                what.style.color = 'var(--text-2)';
                what.textContent = (h.description || '') + (h.from && h.to && h.from !== h.to ? ' — ' + h.from + ' → ' + h.to : (!h.from && h.to ? ' — ' + h.to : ''));
                li.append(head, what);
                if (h.remarks) {
                    const r = document.createElement('div');
                    r.style.cssText = 'color: var(--muted); font-style: italic; margin-top: 2px;';
                    r.textContent = '“' + h.remarks + '”';
                    li.append(r);
                }
                list.append(li);
            });

            $id('trdApproveBtn').hidden = !t.can.approve;
            $id('trdRejectBtn').hidden = !t.can.reject;
            $id('trdVerifyBtn').hidden = !t.can.verify;
            $id('trdAdjustBtn').hidden = !t.can.adjust;
            $id('trdEditBtn').hidden = !(t.can.edit && typeof window.openEditTransferModal === 'function');
            $id('trdResubmitBtn').hidden = !t.can.resubmit;
            show('trDetailsModal');
        };

        window.openTransferResubmit = function () {
            if (!current || !current.urls || !current.urls.resubmit) return;
            const raw = current.raw || {};
            $id('trResubmitForm').action = current.urls.resubmit;
            $id('trrsSummary').textContent = current.number + ' · ' + current.from + ' → ' + current.to;
            $id('trrsAmount').value = raw.amount ?? current.amount ?? '';
            $id('trrsDate').value = raw.date || new Date().toISOString().slice(0, 10);
            const methodEl = $id('trrsMethod');
            methodEl.value = current.isCardPayment ? 'cash' : (raw.payment_method || 'cash');
            Array.from(methodEl.options).forEach(function (opt) {
                if (opt.value === 'cheque') return;
                opt.hidden = !!(current.isCardPayment && opt.value !== 'cash');
            });
            $id('trrsRef').value = raw.reference_number || '';
            $id('trrsNotes').value = raw.notes || '';
            const reason = (current.rejectionReason || '').trim();
            $id('trrsRejectBox').hidden = !reason;
            $id('trrsRejectText').textContent = reason ? 'Rejection reason: ' + reason : '';
            $id('trrsSubmit').disabled = false;
            closeTransferPopup('trDetailsModal');
            show('trResubmitModal');
            $id('trrsAmount').focus();
        };

        window.trdEdit = function () {
            closeTransferPopup('trDetailsModal');
            window.openEditTransferModal(current.raw);
        };

        window.openTransferApprove = function () {
            $id('trApproveForm').action = current.urls.approve;
            $id('traSummary').textContent = current.number + ' · ' + aed(current.amount);
            $id('traTitle').textContent = current.isAllocation ? 'Confirm Cash Received' : 'Confirm Approval';
            $id('traSubmitLabel').textContent = current.isAllocation ? 'Yes, Cash Received' : 'Yes, Approve';
            $id('traNote').textContent = current.isCardPayment
                ? 'Approve credit card bill payment of ' + aed(current.amount) + ' for ' + current.to + '?' + (current.fromIsEngineer ? ' Cash will be deducted from ' + current.from + "'s petty cash balance and synced to Zoho Books." : ' It will be synced to Zoho Books.')
                : current.isAllocation
                ? 'Confirm you have received ' + aed(current.amount) + ' from Main Float / Company? It will be added to your petty cash balance.'
                : current.isPeer && current.viewerIsReceiver
                ? 'Confirm approval of ' + aed(current.amount) + ' from ' + current.from + ' to ' + current.to + '? Cash balances will update immediately.'
                : current.isPeer
                ? 'Give final approval? ' + aed(current.amount) + ' will move from ' + current.from + ' to ' + current.to + ' now, without waiting for the receiver.'
                :'Approve this transfer? ' + aed(current.amount) + ' will be added to ' + current.to + "'s cash.";
            $id('traRemarks').value = '';
            $id('trApproveForm').querySelector('[type=submit]').disabled = false;
            show('trApproveModal');
        };

        window.openTransferReject = function () {
            $id('trRejectForm').action = current.urls.reject;
            $id('trrSummary').textContent = current.number + ' · ' + aed(current.amount) + ' · ' + current.from + ' → ' + current.to;
            $id('trrNote').textContent = current.isAllocation
                ? 'The cash allocation will be marked Rejected. Your petty cash balance will not change.'
                : 'The transfer will be marked Rejected. No cash balances change.';
            $id('trrReason').value = '';
            $id('trRejectForm').querySelector('[type=submit]').disabled = false;
            show('trRejectModal');
        };

        // ---- Verify & final approve ----
        window.openTransferVerify = function () {
            $id('trVerifyForm').action = current.urls.verify;
            $id('trvSummary').textContent = current.number + ' · ' + current.from + ' → ' + current.to;
            $id('trvAmount').value = current.amount;
            $id('trvBalance').textContent = aed(current.fromBalance);
            $id('trvReason').value = '';
            $id('trvRemarks').value = '';
            $id('trvConfirm').checked = false;
            $id('trvSubmit').disabled = false;
            updateTransferVerify();
            show('trVerifyModal');
        };

        window.updateTransferVerify = function () {
            const final = parseFloat($id('trvAmount').value) || 0;
            const corrected = Math.round(final * 100) !== Math.round(current.amount * 100);
            const diff = current.original - final;
            const after = current.fromBalance - final;
            $id('trvSumOriginal').textContent = aed(current.original);
            $id('trvSumFinal').textContent = aed(final);
            $id('trvSumDiff').textContent = (diff > 0 ? '− ' : diff < 0 ? '+ ' : '') + aed(Math.abs(diff));
            $id('trvSumBalance').textContent = aed(after);
            $id('trvSumBalance').style.color = after < 0 ? 'var(--red)' : '';
            $id('trvReasonRow').hidden = !corrected;
            $id('trvReason').required = corrected;
            $id('trvError').hidden = after >= 0;
        };

        window.submitTransferVerify = function () {
            if (current.fromBalance - (parseFloat($id('trvAmount').value) || 0) < 0) {
                $id('trvError').hidden = false;
                return false;
            }
            $id('trvSubmit').disabled = true;
            return true;
        };

        // ---- Adjust an approved transfer ----
        const adjustDiff = () => Math.round(((parseFloat($id('trjAmount').value) || 0) - current.amount) * 100) / 100;
        const adjustProblem = function () {
            const diff = adjustDiff();
            if (diff === 0) return 'Enter a new amount different from the current amount.';
            if (diff > 0 && current.fromIsEngineer && current.fromBalance < diff) return current.from + ' has only ' + aed(current.fromBalance) + '; ' + aed(diff) + ' more is needed.';
            if (diff < 0 && !current.isCardPayment && current.toBalance < -diff) return current.to + ' has only ' + aed(current.toBalance) + '; ' + aed(-diff) + ' must be returned.';
            return null;
        };

        window.openTransferAdjust = function () {
            $id('trAdjustForm').action = current.urls.adjust;
            $id('trjSummary').textContent = current.number + ' · current ' + aed(current.amount) + (current.corrected ? ' (originally ' + aed(current.original) + ')' : '');
            $id('trjAmount').value = current.amount;
            $id('trjReason').value = '';
            $id('trjConfirm').checked = false;
            $id('trjSubmit').disabled = false;
            updateTransferAdjust();
            show('trAdjustModal');
        };

        window.updateTransferAdjust = function () {
            const diff = adjustDiff();
            $id('trjDiff').textContent = (diff > 0 ? '+ ' : diff < 0 ? '− ' : '') + aed(Math.abs(diff));
            const effect = $id('trjEffect');
            effect.replaceChildren();
            const row = (label, value) => {
                const div = document.createElement('div');
                const l = document.createElement('span');
                const v = document.createElement('b');
                l.textContent = label;
                v.textContent = value;
                div.append(l, v);
                effect.append(div);
            };
            if (current.fromIsEngineer) row(current.from + ' (sender)', aed(current.fromBalance) + ' → ' + aed(current.fromBalance - diff));
            if (!current.isCardPayment && current.to) row(current.to + ' (receiver)', aed(current.toBalance) + ' → ' + aed(current.toBalance + diff));
            const problem = adjustProblem();
            $id('trjError').hidden = !problem || diff === 0;
            $id('trjErrorText').textContent = problem || '';
        };

        window.submitTransferAdjust = function () {
            const problem = adjustProblem();
            if (problem) {
                $id('trjError').hidden = false;
                $id('trjErrorText').textContent = problem;
                return false;
            }
            $id('trjSubmit').disabled = true;
            return true;
        };

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            ['trResubmitModal', 'trApproveModal', 'trRejectModal', 'trVerifyModal', 'trAdjustModal', 'trDetailsModal'].some(function (id) {
                if ($id(id).style.display !== 'none') { closeTransferPopup(id); return true; }
                return false;
            });
        });
    })();
</script>
@endpush

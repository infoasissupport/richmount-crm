{{--
    Payment Received / Payment Paid popups on the Expenses page. Design only: there is no route behind them yet,
    so Save and Sync from Zoho tell the user that nothing was stored or fetched. Needs $openProjects.
--}}
@foreach([
    'received' => ['title' => 'Payment Received', 'party' => 'Received From', 'placeholder' => 'Client or person who paid', 'button' => 'btn-pay-in', 'date' => 'Received Date'],
    'paid' => ['title' => 'Payment Paid', 'party' => 'Paid To', 'placeholder' => 'Vendor or person paid', 'button' => 'btn-pay-out', 'date' => 'Paid Date'],
] as $kind => $popup)
<div class="modal-wrap payment-popup" id="payment-{{ $kind }}" style="display: none;" onclick="if (event.target === this) closePaymentModal('{{ $kind }}')">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="payment-{{ $kind }}-title">
        <div class="modal-head">
            <div>
                <h3 id="payment-{{ $kind }}-title">{{ $popup['title'] }}</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closePaymentModal('{{ $kind }}')" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form onsubmit="event.preventDefault(); showPaymentNote(this, 'Saving is not available yet. This payment was not recorded.');">
            <div class="modal-body">
                <button class="btn payment-sync" type="button" onclick="showPaymentNote(this.form, 'Zoho sync is not available yet. Nothing was synced.')">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
                    Sync from Zoho
                </button>
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="{{ $kind }}Party">{{ $popup['party'] }}</label>
                        <input class="input" id="{{ $kind }}Party" type="text" maxlength="255" required placeholder="{{ $popup['placeholder'] }}">
                    </div>

                    <div class="field">
                        <label class="label req" for="{{ $kind }}Amount">Amount (AED)</label>
                        <input class="input" id="{{ $kind }}Amount" type="text" inputmode="decimal" pattern="(?=.*[1-9])[0-9]+([.][0-9]{1,2})?" title="Enter an amount such as 1500 or 1500.50" autocomplete="off" required placeholder="Enter amount">
                    </div>

                    <div class="field">
                        <label class="label req" for="{{ $kind }}Date">{{ $popup['date'] }}</label>
                        <input class="input" id="{{ $kind }}Date" type="date" required value="{{ now()->toDateString() }}">
                    </div>

                    <div class="field">
                        <label class="label req" for="{{ $kind }}Method">Payment Method</label>
                        <select class="select" id="{{ $kind }}Method" required>
                            <option value="cash">Cash</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="card">Card</option>
                            <option value="cheque">Cheque</option>
                        </select>
                    </div>

                    <div class="field">
                        <label class="label" for="{{ $kind }}Invoice">Invoice Number</label>
                        <input class="input" id="{{ $kind }}Invoice" type="text" maxlength="100" placeholder="Enter invoice number">
                    </div>

                    <div class="field">
                        <label class="label" for="{{ $kind }}Reference">Reference No</label>
                        <input class="input" id="{{ $kind }}Reference" type="text" maxlength="100" placeholder="Receipt, cheque or bank ref">
                    </div>

                    <div class="field span-2">
                        <label class="label" for="{{ $kind }}Project">Project</label>
                        <select class="select" id="{{ $kind }}Project">
                            <option value="">No project</option>
                            @foreach($openProjects as $project)
                                <option value="{{ $project->id }}">{{ $project->project_number }} - {{ $project->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field span-2">
                        <label class="label" for="{{ $kind }}Notes">Notes & Remarks</label>
                        <textarea class="textarea" id="{{ $kind }}Notes" rows="2" placeholder="Enter payment details..."></textarea>
                    </div>
                </div>

                <div class="info-box payment-note" role="status" style="margin-top: 12px;" hidden>
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
                    <span></span>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closePaymentModal('{{ $kind }}')">Cancel</button>
                <button class="btn {{ $popup['button'] }}" type="submit">Save Payment</button>
            </div>
        </form>
    </div>
</div>
@endforeach

<script>
    function openPaymentModal(kind) {
        var popup = document.getElementById('payment-' + kind);
        popup.querySelector('form').reset();
        popup.querySelector('.payment-note').hidden = true;
        popup.style.display = 'grid';
    }
    function showPaymentNote(form, message) {
        var note = form.querySelector('.payment-note');
        note.querySelector('span').textContent = message;
        note.hidden = false;
        note.scrollIntoView({ block: 'nearest' });
    }
    function closePaymentModal(kind) {
        document.getElementById('payment-' + kind).style.display = 'none';
    }
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') ['received', 'paid'].forEach(closePaymentModal);
    });
</script>

@php
    $companyCards = $companyCards ?? \App\Models\CompanyCard::active()->orderBy('card_name')->get();
    $canManageVehiclesAndCards = auth()->user()?->isSuperAdmin() || auth()->user()?->isAccountant();
    $canDeleteVehiclesAndCards = (bool) auth()->user()?->isSuperAdmin();
    $autoApprovesExpense = $canManageVehiclesAndCards || (bool) auth()->user()?->can('expenses.approve');
    $defaultSubmitLabel = $autoApprovesExpense ? 'Save Expense' : 'Submit for Approval';
    $zohoVendorService = app(\App\Services\ZohoService::class);
    $canSyncZohoVendors = (bool) auth()->user()?->can('expenses.approve') && $zohoVendorService->isConnected() && ! $zohoVendorService->isMockMode();
@endphp

<div class="modal-wrap expense-modal" id="expenseModal" data-auto-open="{{ $autoOpen ? '1' : '0' }}" data-selected-project-id="{{ $selectedProjectId ?? '' }}" data-vehicle-store-url="{{ route('vehicles.store') }}" data-vehicle-destroy-url="{{ url('/vehicles/__ID__') }}" data-card-store-url="{{ route('company-cards.store') }}" data-card-destroy-url="{{ url('/company-cards/__ID__') }}" data-vendor-sync-url="{{ route('zoho.vendors.sync') }}" data-receipt-scan-url="{{ route('expenses.scan') }}" aria-hidden="true" onclick="if(event.target === this) closeExpenseModal()">
    <div class="modal modal-lg project-expense-form" role="dialog" aria-modal="true" aria-labelledby="expenseModalTitle">
        <div class="modal-head">
            <div>
                <h3 id="expenseModalTitle">Add Expense</h3>
                @if($projectContext)
                    <p id="expenseModalSubtitle">Project expenses need an officially opened project. Fuel and vehicle maintenance are booked to a vehicle.</p>
                @endif
            </div>
            <button class="icon-btn" type="button" onclick="closeExpenseModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form action="{{ route('expenses.store') }}" data-store-url="{{ route('expenses.store') }}" method="POST" enctype="multipart/form-data" id="expenseForm">
            @csrf
            <input type="hidden" name="_method" id="expMethod" value="PUT" disabled>
            <input type="hidden" id="expOcrData" name="ocr_data" value="">
            <div class="modal-body">
                <div id="expRejectBanner" hidden style="background: rgba(220, 38, 38, 0.08); border: 1px solid rgba(220, 38, 38, 0.25); color: #991B1B; padding: 10px 12px; border-radius: 10px; margin-bottom: 12px; font-size: 12.5px; font-weight: 600;"></div>
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="expCat">Expense Type</label>
                        <select class="select" id="expCat" name="category" required>
                            @foreach(\App\Support\ExpenseCategory::options() as $categoryValue => $categoryLabel)
                                <option value="{{ $categoryValue }}">{{ $categoryLabel }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Wages (Outside Labour) & Travelling Expense: Party Name --}}
                    <div class="field" id="expWagesPartyField" hidden>
                        <label class="label req" for="expWagesParty" id="expWagesPartyLabel">Party Name</label>
                        @can('expenses.approve')
                            <div id="expWagesPartySyncWrap" hidden style="margin-bottom: 6px;">
                                <div style="display: flex; gap: 8px; align-items: center;">
                                    <select class="select" id="expWagesPartyPick" onchange="syncWagesPartyPick(true)" style="flex: 1;">
                                        <option value="">Select Party from Zoho Books</option>
                                        @foreach($vendors ?? [] as $vendorOption)
                                            <option value="{{ $vendorOption->id }}" data-name="{{ $vendorOption->name }}" data-trn="{{ $vendorOption->trn }}" data-address="{{ $vendorOption->address }}">{{ $vendorOption->displayLabel() }}</option>
                                        @endforeach
                                        <option value="custom">+ Enter party name manually</option>
                                    </select>
                                    @if($canSyncZohoVendors)
                                        <button class="btn btn-soft btn-sm" type="button" onclick="syncZohoVendorsFromExpense(this)" title="Refresh party list from Zoho Books" style="white-space: nowrap;">
                                            Sync Zoho
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endcan
                        <input class="input" id="expWagesParty" name="wages_party" type="text" maxlength="150" placeholder="Labour supplier / worker name" disabled>
                        <span class="hint" id="expWagesPartyHint">Helps Accounts post the wages to the correct ledger.</span>
                    </div>

                    {{-- Travelling Expense: Mode (Air / Metro / Taxi / Others) --}}
                    <div class="field" id="expTravelModeField" hidden>
                        <label class="label req" for="expTravelMode">Travel Mode</label>
                        <select class="select" id="expTravelMode" name="travel_mode" disabled>
                            <option value="">Select Mode</option>
                            @foreach(\App\Models\Expense::TRAVEL_MODES as $modeValue => $modeLabel)
                                <option value="{{ $modeValue }}">{{ $modeLabel }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field" id="expProjectField">
                        <label class="label req" for="expProject">Project</label>
                        <select class="select" id="expProject" name="project_id">
                            @if($projectContext)
                                <option value="{{ $projectContext->id }}" selected>{{ $projectContext->project_number }} · {{ $projectContext->name }}</option>
                            @else
                                <option value="">General Overhead (No Project)</option>
                                @foreach($openProjects as $openProject)
                                    <option value="{{ $openProject->id }}" {{ (string) $selectedProjectId === (string) $openProject->id ? 'selected' : '' }}>{{ $openProject->project_number }} · {{ $openProject->name }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>

                    <div class="field" id="expVehicleField" hidden>
                        <label class="label req" for="expVehicle">Vehicle</label>
                        <div class="field-inline">
                            <select class="select" id="expVehicle" name="vehicle_id" style="flex: 1; min-width: 0;" disabled>
                                <option value="">Select Vehicle</option>
                                @foreach(\App\Models\Vehicle::OWNERSHIPS as $ownershipKey => $ownershipLabel)
                                    <optgroup label="{{ $ownershipLabel }}" data-ownership="{{ $ownershipKey }}">
                                        @foreach($vehicles->where('ownership', $ownershipKey) as $vehicle)
                                            <option value="{{ $vehicle->id }}">{{ $vehicle->display_label }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                                @if($canManageVehiclesAndCards)
                                    <option value="__add_new_vehicle__">+ Add New Vehicle...</option>
                                @endif
                            </select>
                            @if($canDeleteVehiclesAndCards)
                                <button class="btn btn-danger btn-sm" id="deleteExpenseVehicleButton" type="button" hidden onclick="deleteVehicleFromExpense()" title="Delete selected vehicle">
                                    Delete
                                </button>
                            @endif
                        </div>
                        @if($canManageVehiclesAndCards)
                            <div class="vehicle-quick-add" id="expNewVehicleField" hidden>
                                <label class="label" for="expNewVehicleRegistration">New Vehicle Number</label>
                                <div class="field-inline">
                                    <input class="input" id="expNewVehicleRegistration" type="text" maxlength="32" placeholder="e.g. DD 58759" onkeydown="if(event.key === 'Enter'){event.preventDefault(); addVehicleFromExpense();}">
                                    <input class="input" id="expNewVehicleModel" type="text" maxlength="100" aria-label="Make / Model" placeholder="e.g. NISSAN NAVARA" onkeydown="if(event.key === 'Enter'){event.preventDefault(); addVehicleFromExpense();}">
                                </div>
                                <div class="field-inline" style="margin-top: 8px;">
                                    <select class="select" id="expNewVehicleOwnership" aria-label="Vehicle type" style="flex: 1 1 0;">
                                        @foreach(\App\Models\Vehicle::OWNERSHIPS as $ownershipKey => $ownershipLabel)
                                            <option value="{{ $ownershipKey }}">{{ $ownershipLabel }}</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-soft btn-sm" id="addExpenseVehicleButton" type="button" onclick="addVehicleFromExpense()">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                                        Add
                                    </button>
                                </div>
                                <span class="hint" id="expNewVehicleMessage" aria-live="polite"></span>
                            </div>
                        @endif
                    </div>

                    <div class="field span-2">
                        <label class="label req">Payment Method</label>
                        <div class="seg project-expense-method">
                            <label>
                                <input id="expTypeCash" name="type" type="radio" value="cash" checked>
                                <span><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-wallet"/></svg>Cash</span>
                            </label>
                            <label>
                                <input id="expTypeCard" name="type" type="radio" value="card">
                                <span><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-credit-card"/></svg>Company Card</span>
                            </label>
                            <label>
                                <input id="expTypeCreditBill" name="type" type="radio" value="credit_bill">
                                <span><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>Credit Bill</span>
                            </label>
                        </div>
                    </div>

                    <div class="field span-2" id="expCompanyCardField" hidden>
                        <label class="label req" for="expCompanyCard">Select Company Card</label>
                        <div class="field-inline">
                            <select class="select" id="expCompanyCard" name="company_card_id" style="flex: 1; min-width: 0;" disabled>
                                <option value="">Select saved card</option>
                                @foreach($companyCards as $card)
                                    <option value="{{ $card->id }}">{{ $card->displayLabel() }}</option>
                                @endforeach
                                @if($canManageVehiclesAndCards)
                                    <option value="__add_new_card__">+ Add New Card...</option>
                                @endif
                            </select>
                            @if($canDeleteVehiclesAndCards)
                                <button class="btn btn-danger btn-sm" id="deleteExpenseCardButton" type="button" hidden onclick="deleteCompanyCardFromExpense()" title="Delete selected card">
                                    Delete
                                </button>
                            @endif
                        </div>
                        @if($canManageVehiclesAndCards)
                            <div class="vehicle-quick-add" id="expNewCardField" hidden>
                                <label class="label" for="expNewCardName">New Company Card</label>
                                <div class="field-inline">
                                    <input class="input" id="expNewCardName" type="text" maxlength="100" placeholder="Card name (e.g. Emirates NBD Corporate)" onkeydown="if(event.key === 'Enter'){event.preventDefault(); addCompanyCardFromExpense();}">
                                    <input class="input" id="expNewCardLastFour" type="text" maxlength="4" inputmode="numeric" placeholder="Last 4 (optional)" style="max-width: 140px;" onkeydown="if(event.key === 'Enter'){event.preventDefault(); addCompanyCardFromExpense();}">
                                    <button class="btn btn-soft btn-sm" id="addExpenseCardButton" type="button" onclick="addCompanyCardFromExpense()">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                                        Add
                                    </button>
                                </div>
                                <span class="hint" id="expNewCardMessage" aria-live="polite"></span>
                            </div>
                        @endif
                    </div>

                    {{-- Credit Bill: bought from the vendor now, paid later; petty cash and cards are not charged --}}
                    <div class="field span-2" id="expCreditBillField" hidden>
                        <label class="label" for="expPaymentDueDate">Payment Due Date</label>
                        <input class="input" id="expPaymentDueDate" name="payment_due_date" type="date" disabled>
                        <span class="hint">Not paid yet: petty cash is not deducted. Enter the vendor this bill is owed to below.</span>
                    </div>

                    <div class="field span-2">
                        <label class="label req" id="expReceiptLabel" for="expReceipt">Receipt</label>
                        <div class="receipt-row">
                            <input class="input" id="expReceipt" name="receipt" type="file" accept=".pdf,.png,.jpg,.jpeg,.webp" aria-describedby="expReceiptHint" required>
                            <button class="btn btn-soft btn-sm" id="expScanBtn" type="button" onclick="handleScanReceiptClick()">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-scan"/></svg>
                                Scan Receipt
                            </button>
                        </div>
                        <span class="hint" id="expReceiptCurrent" hidden></span>
                        <span class="hint" id="expReceiptHint">Upload a receipt image or PDF — fields auto-fill automatically when scanned.</span>
                    </div>

                    <div class="ocr-steps full" id="expOcrSteps" hidden>
                        <span data-s="1">1. Upload</span>
                        <span data-s="2">2. Reading</span>
                        <span data-s="3">3. Extracting</span>
                        <span data-s="4">4. Review</span>
                    </div>
                    <div class="info-box full" id="expOcrNote" hidden></div>

                    @can('expenses.approve')
                        {{-- Accounts: book the bill to a vendor-list entry (TRN and address then locked), or add a new vendor --}}
                        <div class="field span-2">
                            <label class="label" for="expVendorPick">Vendor List</label>
                            <div style="display: flex; gap: 8px; align-items: center;">
                                <select class="select" id="expVendorPick" onchange="syncVendorPick(true)" style="flex: 1;">
                                    <option value="">Not linked (keep vendor as entered)</option>
                                    @foreach($vendors ?? [] as $vendorOption)
                                        <option value="{{ $vendorOption->id }}" data-name="{{ $vendorOption->name }}" data-trn="{{ $vendorOption->trn }}" data-address="{{ $vendorOption->address }}">{{ $vendorOption->displayLabel() }}</option>
                                    @endforeach
                                    <option value="new">+ Create new vendor</option>
                                </select>
                                @if($canSyncZohoVendors)
                                    <button class="btn btn-soft btn-sm" type="button" id="syncZohoVendorsBtn" onclick="syncZohoVendorsFromExpense(this)" title="Refresh vendors from Zoho Books" style="white-space: nowrap;">
                                        Sync Zoho
                                    </button>
                                @endif
                            </div>
                            <input type="hidden" name="vendor_id" id="expVendorId" value="">
                            <input type="hidden" name="create_vendor" id="expCreateVendor" value="">
                            <span class="hint" id="expVendorPickHint" aria-live="polite"></span>
                        </div>
                    @endcan

                    <div class="field">
                        <label class="label" id="expVendorLabel" for="expVendor">Vendor</label>
                        <input class="input" id="expVendor" name="vendor_name" type="text" placeholder="e.g. Danube Building Materials, Emarat, ENOC">
                    </div>

                    <div class="field">
                        <label class="label" for="expVendorTrn">Vendor TRN</label>
                        <input class="input" id="expVendorTrn" name="vendor_trn" type="text" maxlength="50" inputmode="numeric" placeholder="15-digit Tax Registration No.">
                    </div>

                    <div class="field span-2">
                        <label class="label" for="expVendorAddress">Vendor Address</label>
                        <textarea class="textarea" id="expVendorAddress" name="vendor_address" rows="2" maxlength="500" placeholder="e.g. Office No.102, Zakhir Business Centre, PO Box 98925, Abu Hail, Dubai, UAE"></textarea>
                    </div>

                    <div class="field">
                        <label class="label req" for="expDate">Invoice Date</label>
                        <input class="input" id="expDate" name="date" type="date" required value="{{ now()->toDateString() }}" min="{{ now()->startOfYear()->toDateString() }}" max="{{ now()->toDateString() }}">
                    </div>

                    <div class="field">
                        <label class="label" for="expBillNumber">Invoice / Receipt No.</label>
                        <input class="input" id="expBillNumber" name="bill_number" type="text" maxlength="100" placeholder="e.g. PLF-5783/2026">
                    </div>

                    <div class="field">
                        <label class="label req" for="expAmountInclVat">Amount Incl. VAT (AED)</label>
                        <input class="input" id="expAmountInclVat" name="grand_total" type="number" inputmode="decimal" step="0.01" min="0.01" required placeholder="0.00">
                    </div>

                    <div class="field">
                        <label class="label" for="expVatRate">VAT Rate</label>
                        <select class="select" id="expVatRate" name="vat_rate">
                            <option value="0.05" selected>5% UAE VAT</option>
                            <option value="0">0% Exempt / Zero-rated</option>
                        </select>
                    </div>

                    {{-- Invoice line items: when any line is filled, Amount Incl. VAT is their total --}}
                    <div class="field span-2 exp-items">
                        <div class="exp-items-head">
                            <span class="label">Line Items <small>(optional — as printed on the invoice)</small></span>
                            <button class="btn btn-soft btn-sm" type="button" id="expAddItemBtn" onclick="addExpenseItemRow()">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                                Add Line
                            </button>
                        </div>
                        <div class="exp-items-wrap" id="expItemsWrap" hidden>
                            <table class="exp-items-table">
                                <thead>
                                    <tr>
                                        <th class="col-desc">Description</th>
                                        <th class="num col-qty">Qty.</th>
                                        <th class="num col-rate">Rate</th>
                                        <th class="num">Gross</th>
                                        <th class="num">VAT</th>
                                        <th class="num">Amount Inc. VAT</th>
                                        <th aria-label="Remove"></th>
                                    </tr>
                                </thead>
                                <tbody id="expItemsBody"></tbody>
                                <tfoot>
                                    <tr>
                                        <td colspan="3" class="num">Total</td>
                                        <td class="num" id="expItemsGross">0.00</td>
                                        <td class="num" id="expItemsVat">0.00</td>
                                        <td class="num" id="expItemsAmount">0.00</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="sum-box" id="expAmountSummary" hidden>
                        <div><span>Subtotal (Excl. VAT)</span><span id="expSumSubtotal">AED 0.00</span></div>
                        <div><span id="expSumVatLabel">VAT (5%)</span><span id="expSumVat">AED 0.00</span></div>
                        <div class="total"><span>Grand Total (Incl. VAT)</span><span id="expSumTotal">AED 0.00</span></div>
                    </div>

                    <div class="field">
                        <label class="label" for="expLpoNumber">LPO No.</label>
                        <input class="input" id="expLpoNumber" name="lpo_number" type="text" maxlength="100" placeholder="Purchase order no.">
                    </div>

                    <div class="field">
                        <label class="label" for="expPaymentTerms">Terms</label>
                        <input class="input" id="expPaymentTerms" name="payment_terms" type="text" maxlength="100" placeholder="e.g. 0, 30 days, Cash">
                    </div>

                    <div class="field span-2">
                        <label class="label" for="expJobReference">Job Details</label>
                        <input class="input" id="expJobReference" name="job_reference" type="text" maxlength="100" placeholder="Job / site reference on the invoice, e.g. P-5445">
                    </div>

                    <div class="field span-2">
                        <label class="label" for="expDesc">Description</label>
                        <textarea class="textarea" id="expDesc" name="description" rows="3" placeholder="What was purchased and why"></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-danger" type="button" id="expVoidBtn" hidden style="margin-right: auto;" onclick="voidExpenseFromModal()">Void</button>
                <button class="btn btn-ghost" type="button" onclick="closeExpenseModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-send"/></svg>
                    <span id="expSubmitLabel" data-default-label="{{ $defaultSubmitLabel }}">{{ $defaultSubmitLabel }}</span>
                </button>
            </div>
        </form>
        <form id="expenseVoidForm" method="POST" style="display: none;" data-confirm="This rejected expense will be marked as Void and can no longer be resubmitted." data-confirm-title="Void expense?" data-confirm-ok="Void" data-confirm-tone="danger">
            @csrf
        </form>
    </div>
</div>

@push('scripts')
<script>
    // Switch the shared form between "add" (POST /expenses) and "edit" (PUT /expenses/{id}).
    function setExpenseFormMode(expense) {
        const form = document.getElementById('expenseForm');
        window.resetFormSubmissionState && window.resetFormSubmissionState(form);
        const isEdit = !!expense;
        const isResubmit = isEdit && expense.status === 'rejected';

        form.action = isEdit ? expense.update_url : form.dataset.storeUrl;
        document.getElementById('expMethod').disabled = !isEdit;
        document.getElementById('expenseModalTitle').textContent = isResubmit
            ? 'Edit & Resubmit ' + expense.expense_number
            : (isEdit ? 'Edit Expense ' + expense.expense_number : 'Add Expense');
        const subtitle = document.getElementById('expenseModalSubtitle'); // project page only
        if (subtitle) subtitle.hidden = isEdit;
        const submitLabelEl = document.getElementById('expSubmitLabel');
        submitLabelEl.textContent = isResubmit
            ? 'Resubmit for Approval'
            : (isEdit ? 'Save Changes' : (submitLabelEl.dataset.defaultLabel || 'Submit for Approval'));

        const voidBtn = document.getElementById('expVoidBtn');
        if (voidBtn) {
            const canVoid = isResubmit && !!expense.void_url;
            voidBtn.hidden = !canVoid;
            voidBtn.dataset.voidUrl = canVoid ? expense.void_url : '';
            voidBtn.dataset.expenseNumber = expense?.expense_number || '';
        }

        const rejectBanner = document.getElementById('expRejectBanner');
        if (rejectBanner) {
            const hasReason = isResubmit && !!expense.rejection_reason;
            rejectBanner.hidden = !hasReason;
            rejectBanner.textContent = hasReason ? 'Rejected: ' + expense.rejection_reason : '';
        }

        // a new expense needs its receipt; an edit keeps the saved one
        document.getElementById('expReceipt').required = !isEdit;
        document.getElementById('expReceiptLabel').classList.toggle('req', !isEdit);

        const receiptNote = document.getElementById('expReceiptCurrent');
        receiptNote.hidden = !(isEdit && expense.receipt_url);
        receiptNote.innerHTML = isEdit && expense.receipt_url
            ? 'Current receipt: <a href="' + expense.receipt_url + '" target="_blank" rel="noopener" data-attachment-window>view</a>. Upload a file only to replace it.'
            : '';
        syncVendorPick(false);
    }

    /**
     * Vendor List (Accounts): a picked vendor fills name, TRN and address and locks them;
     * "Create new vendor" leaves them editable and adds the vendor to the list on save.
     * Without the picker (other users), an expense Accounts already linked shows its vendor locked.
     */
    function syncVendorPick(fromUser, linkedVendorId = null) {
        const pick = document.getElementById('expVendorPick');
        const fields = ['expVendor', 'expVendorTrn', 'expVendorAddress'].map(id => document.getElementById(id));
        const [nameInput, trnInput, addressInput] = fields;
        let locked;

        if (pick) {
            const option = pick.selectedOptions[0];
            const value = pick.value;
            locked = value !== '' && value !== 'new';
            if (locked) {
                nameInput.value = option.dataset.name || '';
                trnInput.value = option.dataset.trn || '';
                addressInput.value = option.dataset.address || '';
            } else if (fromUser && pick.dataset.locked === '1') {
                fields.forEach(el => { el.value = ''; });
            }
            document.getElementById('expVendorId').value = locked ? value : '';
            document.getElementById('expCreateVendor').value = value === 'new' ? '1' : '';
            pick.dataset.locked = locked ? '1' : '';
            document.getElementById('expVendorPickHint').textContent = locked
                ? 'Name, TRN and address come from the vendor list and cannot be changed here.'
                : (value === 'new' ? 'This vendor will be added to the vendor list when you save.' : '');
        } else {
            locked = !!linkedVendorId;
        }

        fields.forEach(el => {
            el.readOnly = locked;
            el.classList.toggle('is-locked', locked);
        });
        syncVendorRequired();
    }

    async function syncZohoVendorsFromExpense(btn) {
        const pick = document.getElementById('expVendorPick');
        const hint = document.getElementById('expVendorPickHint');
        const url = document.getElementById('expenseModal')?.dataset.vendorSyncUrl;
        if (!pick || !url) return;

        const prevLabel = btn ? btn.textContent : '';
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Syncing...';
        }
        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok || !Array.isArray(result.vendors)) {
                if (hint) hint.textContent = result.message || 'Could not sync vendors from Zoho Books.';
                return;
            }
            const currentVal = pick.value;
            const partyPick = document.getElementById('expWagesPartyPick');
            const currentPartyVal = partyPick ? partyPick.value : '';
            pick.innerHTML = '';
            const unlinked = new Option('Not linked (keep vendor as entered)', '');
            pick.add(unlinked);
            if (partyPick) {
                partyPick.innerHTML = '';
                partyPick.add(new Option('Select Party from Zoho Books', ''));
            }
            result.vendors.forEach(v => {
                const opt = new Option(v.label || v.name, String(v.id));
                opt.dataset.name = v.name || '';
                opt.dataset.trn = v.trn || '';
                opt.dataset.address = v.address || '';
                pick.add(opt);
                if (partyPick) {
                    const pOpt = new Option(v.label || v.name, String(v.id));
                    pOpt.dataset.name = v.name || '';
                    pOpt.dataset.trn = v.trn || '';
                    pOpt.dataset.address = v.address || '';
                    partyPick.add(pOpt);
                }
            });
            pick.add(new Option('+ Create new vendor', 'new'));
            if (partyPick) {
                partyPick.add(new Option('+ Enter party name manually', 'custom'));
                if (currentPartyVal && Array.from(partyPick.options).some(o => o.value === currentPartyVal)) {
                    partyPick.value = currentPartyVal;
                }
            }
            if (currentVal && Array.from(pick.options).some(o => o.value === currentVal)) {
                pick.value = currentVal;
                syncVendorPick(false);
            }
            if (hint) hint.textContent = result.message || 'Vendors synced from Zoho Books.';
        } catch (error) {
            if (hint) hint.textContent = 'Could not sync vendors from Zoho Books.';
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = prevLabel || 'Sync Zoho';
            }
        }
    }

    // the vendor name is needed for a new vendor-list entry and for a credit bill (who it is owed to)
    function syncVendorRequired() {
        const required = document.getElementById('expVendorPick')?.value === 'new' || document.getElementById('expTypeCreditBill').checked;
        document.getElementById('expVendor').required = required;
        document.getElementById('expVendorLabel').classList.toggle('req', required);
    }

    function setSelectValue(select, value, label) {
        if (!select) return;
        value = value == null ? '' : String(value);
        if (value && !Array.from(select.options).some(o => o.value === value)) {
            // e.g. the expense's project is no longer "open" — keep it selectable
            const option = new Option(label || value, value);
            select.add(option, select.options[1] ?? null);
        }
        select.value = value;
    }

    function openEditExpenseModal(expense) {
        const form = document.getElementById('expenseForm');
        form.reset();
        resetOcrUi();
        form.querySelectorAll('.ocr-filled').forEach(el => el.classList.remove('ocr-filled'));
        setExpenseFormMode(expense);

        document.getElementById('expCat').value = expense.category;
        document.getElementById('expWagesParty').value = expense.wages_party || '';
        document.getElementById('expTravelMode').value = expense.travel_mode || '';
        const wagesPartyPick = document.getElementById('expWagesPartyPick');
        if (wagesPartyPick) {
            if (expense.category === 'wages' && expense.vendor_id && Array.from(wagesPartyPick.options).some(o => o.value === String(expense.vendor_id))) {
                wagesPartyPick.value = String(expense.vendor_id);
            } else if (expense.category === 'wages' && expense.wages_party) {
                const matchedParty = Array.from(wagesPartyPick.options).find(o => o.value && o.value !== 'custom' && (o.dataset.name || '').trim().toLowerCase() === expense.wages_party.trim().toLowerCase());
                wagesPartyPick.value = matchedParty ? matchedParty.value : 'custom';
            } else {
                wagesPartyPick.value = '';
            }
        }
        syncFuelVehicleField();
        setSelectValue(document.getElementById('expVehicle'), expense.vehicle_id, expense.vehicle_label);
        syncVehicleDeleteButton();

        setSelectValue(document.getElementById('expProject'), expense.project_id, expense.project_label);

        document.getElementById({ card: 'expTypeCard', credit_bill: 'expTypeCreditBill' }[expense.type] || 'expTypeCash').checked = true;
        syncPaymentFields();
        document.getElementById('expPaymentDueDate').value = expense.payment_due_date || '';
        setSelectValue(document.getElementById('expCompanyCard'), expense.company_card_id, expense.company_card_label);
        syncCompanyCardDeleteButton();

        document.getElementById('expVendor').value = expense.vendor_name || '';
        document.getElementById('expVendorTrn').value = expense.vendor_trn || '';
        document.getElementById('expVendorAddress').value = expense.vendor_address || '';
        const vendorPick = document.getElementById('expVendorPick');
        if (vendorPick) {
            vendorPick.value = expense.vendor_id && Array.from(vendorPick.options).some(o => o.value === String(expense.vendor_id))
                ? String(expense.vendor_id)
                : '';
        }
        syncVendorPick(false, expense.vendor_id);
        document.getElementById('expAmountInclVat').value = expense.grand_total ?? expense.subtotal;
        if (document.getElementById('expVatRate') && expense.vat_rate !== undefined && expense.vat_rate !== null) {
            document.getElementById('expVatRate').value = Number(expense.vat_rate) === 0 ? '0' : '0.05';
        }
        document.getElementById('expDate').value = expense.date;
        document.getElementById('expBillNumber').value = expense.bill_number || '';
        document.getElementById('expLpoNumber').value = expense.lpo_number || '';
        document.getElementById('expPaymentTerms').value = expense.payment_terms || '';
        document.getElementById('expJobReference').value = expense.job_reference || '';
        document.getElementById('expDesc').value = expense.description || '';
        clearExpenseItems();
        (expense.items || []).forEach(item => addExpenseItemRow(item));
        updateExpenseAmountSummary();

        const expenseModal = document.getElementById('expenseModal');
        expenseModal.classList.add('open');
        expenseModal.setAttribute('aria-hidden', 'false');
    }

    function openExpenseModal(selectedProjectId = null) {
        const expenseModal = document.getElementById('expenseModal');
        const projectSelect = document.getElementById('expProject');
        const projectId = selectedProjectId ?? expenseModal.dataset.selectedProjectId;

        if (document.getElementById('expMethod') && !document.getElementById('expMethod').disabled) {
            // coming from an edit: start from a clean form
            document.getElementById('expenseForm').reset();
            setExpenseFormMode(null);
            syncFuelVehicleField();
            syncPaymentFields();
            clearExpenseItems();
        }

        resetOcrUi();
        document.getElementById('expenseForm')?.querySelectorAll('.ocr-filled').forEach(el => el.classList.remove('ocr-filled'));
        updateExpenseAmountSummary();

        if (projectSelect && projectId) {
            projectSelect.value = projectId;
        }

        expenseModal.classList.add('open');
        expenseModal.setAttribute('aria-hidden', 'false');
    }

    function closeExpenseModal() {
        const expenseModal = document.getElementById('expenseModal');
        expenseModal.classList.remove('open');
        expenseModal.setAttribute('aria-hidden', 'true');
    }

    const expenseModalEl = document.getElementById('expenseModal');
    const expenseCategorySelect = document.getElementById('expCat');
    const vehicleField = document.getElementById('expVehicleField');
    const vehicleSelect = document.getElementById('expVehicle');
    const newVehicleField = document.getElementById('expNewVehicleField');
    const newVehicleInput = document.getElementById('expNewVehicleRegistration');
    const newVehicleMessage = document.getElementById('expNewVehicleMessage');
    const addExpenseVehicleButton = document.getElementById('addExpenseVehicleButton');
    const deleteExpenseVehicleButton = document.getElementById('deleteExpenseVehicleButton');

    const companyCardField = document.getElementById('expCompanyCardField');
    const companyCardSelect = document.getElementById('expCompanyCard');
    const newCardField = document.getElementById('expNewCardField');
    const newCardNameInput = document.getElementById('expNewCardName');
    const newCardLastFourInput = document.getElementById('expNewCardLastFour');
    const newCardMessage = document.getElementById('expNewCardMessage');
    const addExpenseCardButton = document.getElementById('addExpenseCardButton');
    const deleteExpenseCardButton = document.getElementById('deleteExpenseCardButton');

    const projectField = document.getElementById('expProjectField');
    const projectSelect = document.getElementById('expProject');
    const wagesPartyField = document.getElementById('expWagesPartyField');
    const wagesPartyInput = document.getElementById('expWagesParty');
    const wagesPartySyncWrap = document.getElementById('expWagesPartySyncWrap');
    const wagesPartyPick = document.getElementById('expWagesPartyPick');
    const wagesPartyHint = document.getElementById('expWagesPartyHint');
    const travelModeField = document.getElementById('expTravelModeField');
    const travelModeSelect = document.getElementById('expTravelMode');

    function syncWagesPartyPick(fromUser = false) {
        if (!wagesPartyPick || !wagesPartyInput) return;
        const val = wagesPartyPick.value;
        const opt = wagesPartyPick.selectedOptions[0];
        const isZohoLinked = val !== '' && val !== 'custom';
        const isCustom = val === 'custom';

        if (expenseCategorySelect.value !== 'wages') {
            wagesPartyInput.hidden = false;
            wagesPartyInput.readOnly = false;
            return;
        }

        if (isZohoLinked && opt) {
            wagesPartyInput.value = opt.dataset.name || '';
            wagesPartyInput.readOnly = true;
            wagesPartyInput.hidden = false;
            const vendorPick = document.getElementById('expVendorPick');
            if (vendorPick && Array.from(vendorPick.options).some(o => o.value === val)) {
                vendorPick.value = val;
                syncVendorPick(false);
            }
        } else {
            if (fromUser && isCustom && wagesPartyInput.readOnly) {
                wagesPartyInput.value = '';
            }
            wagesPartyInput.readOnly = false;
            wagesPartyInput.hidden = false;
        }
    }

    /**
     * Shows the fields the chosen expense type needs:
     * - Vehicle Fuel & Vehicle Parking -> Select Vehicle (Project hidden)
     * - Travelling Expense -> Party Name (text) + Travel Mode (Air/Metro/Taxi/Others)
     * - Wages (Outside Labour) -> Party Name (Zoho-synced picker for Accountants; text input otherwise)
     */
    function syncFuelVehicleField() {
        const category = expenseCategorySelect.value;
        const isFuel = category === 'fuel';
        const isParking = category === 'parking';
        const isWages = category === 'wages';
        const isTravelling = category === 'travelling';
        const requiresVehicle = isFuel || isParking;

        vehicleField.hidden = !requiresVehicle;
        vehicleSelect.disabled = !requiresVehicle;
        vehicleSelect.required = requiresVehicle;
        if (!requiresVehicle) {
            vehicleSelect.value = '';
            if (newVehicleField) newVehicleField.hidden = true;
        }

        // Vehicle Fuel & Vehicle Parking charge to a vehicle, not a project
        projectField.hidden = requiresVehicle;
        projectSelect.disabled = requiresVehicle;
        projectSelect.required = false;
        if (requiresVehicle && projectSelect.querySelector('option[value=""]')) {
            projectSelect.value = '';
        }

        const requiresParty = isWages || isTravelling;
        wagesPartyField.hidden = !requiresParty;
        wagesPartyInput.disabled = !requiresParty;
        wagesPartyInput.required = requiresParty;
        wagesPartyInput.placeholder = isTravelling ? 'Traveller / passenger / party name' : 'Labour supplier / worker name';
        if (wagesPartyHint) {
            wagesPartyHint.textContent = isTravelling
                ? 'Mandatory for Travelling Expense.'
                : (wagesPartySyncWrap ? 'Select the outside labour party from Zoho sync or enter manually.' : 'Helps Accounts post the wages to the correct ledger.');
        }

        if (wagesPartySyncWrap) {
            wagesPartySyncWrap.hidden = !isWages;
            if (wagesPartyPick) {
                wagesPartyPick.disabled = !isWages;
            }
        }
        if (isWages && wagesPartySyncWrap) {
            syncWagesPartyPick(false);
        } else if (wagesPartyInput) {
            wagesPartyInput.hidden = false;
            wagesPartyInput.readOnly = false;
        }

        if (travelModeField && travelModeSelect) {
            travelModeField.hidden = !isTravelling;
            travelModeSelect.disabled = !isTravelling;
            travelModeSelect.required = isTravelling;
            if (!isTravelling) {
                travelModeSelect.value = '';
            }
        }

        syncVehicleDeleteButton();
    }

    function syncVehicleDeleteButton() {
        if (!deleteExpenseVehicleButton || !vehicleSelect) return;
        const val = vehicleSelect.value;
        deleteExpenseVehicleButton.hidden = vehicleField.hidden || !val || val === '__add_new_vehicle__';
    }

    function syncCompanyCardDeleteButton() {
        if (!deleteExpenseCardButton || !companyCardSelect) return;
        const val = companyCardSelect.value;
        deleteExpenseCardButton.hidden = companyCardField.hidden || !val || val === '__add_new_card__';
    }

    // fields that belong to one payment method only: the company card, or a credit bill's due date and vendor
    function syncPaymentFields() {
        syncCompanyCardField();

        const isCreditBill = document.getElementById('expTypeCreditBill').checked;
        const dueDateInput = document.getElementById('expPaymentDueDate');
        document.getElementById('expCreditBillField').hidden = !isCreditBill;
        dueDateInput.disabled = !isCreditBill;
        if (!isCreditBill) dueDateInput.value = '';
        syncVendorRequired();
    }

    function syncCompanyCardField() {
        const isCard = document.querySelector('#expenseModal input[name="type"]:checked')?.value === 'card';
        if (!companyCardField || !companyCardSelect) return;

        companyCardField.hidden = !isCard;
        companyCardSelect.disabled = !isCard;
        companyCardSelect.required = isCard;

        if (!isCard) {
            companyCardSelect.value = '';
            if (newCardField) newCardField.hidden = true;
        }
        syncCompanyCardDeleteButton();
    }

    vehicleSelect.addEventListener('change', function () {
        if (vehicleSelect.value === '__add_new_vehicle__') {
            vehicleSelect.value = '';
            newVehicleField.hidden = false;
            newVehicleMessage.textContent = '';
            newVehicleInput.focus();
        } else if (newVehicleField) {
            newVehicleField.hidden = true;
        }
        syncVehicleDeleteButton();
    });

    if (companyCardSelect) {
        companyCardSelect.addEventListener('change', function () {
            if (companyCardSelect.value === '__add_new_card__') {
                companyCardSelect.value = '';
                newCardField.hidden = false;
                newCardMessage.textContent = '';
                newCardNameInput.focus();
            } else if (newCardField) {
                newCardField.hidden = true;
            }
            syncCompanyCardDeleteButton();
        });
    }

    document.querySelectorAll('#expenseModal input[name="type"]').forEach(function (radio) {
        radio.addEventListener('change', syncPaymentFields);
    });

    expenseCategorySelect.addEventListener('change', syncFuelVehicleField);
    syncFuelVehicleField();
    syncPaymentFields();

    async function addVehicleFromExpense() {
        const registrationNumber = newVehicleInput.value.trim();
        if (!registrationNumber) {
            newVehicleMessage.textContent = 'Enter a vehicle number.';
            newVehicleInput.focus();
            return;
        }

        const ownershipSelect = document.getElementById('expNewVehicleOwnership');
        const modelInput = document.getElementById('expNewVehicleModel');
        const makeModel = modelInput.value.trim();
        if (!makeModel) {
            newVehicleMessage.textContent = 'Enter the make / model.';
            modelInput.focus();
            return;
        }

        addExpenseVehicleButton.disabled = true;
        newVehicleMessage.textContent = '';

        try {
            const response = await fetch(expenseModalEl.dataset.vehicleStoreUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ registration_number: registrationNumber, make_model: makeModel, ownership: ownershipSelect.value }),
            });
            const result = await response.json();

            if (!response.ok) {
                const errorMessage = Object.values(result.errors ?? {}).flat()[0];
                newVehicleMessage.textContent = errorMessage ?? result.message ?? 'Could not add this vehicle.';
                return;
            }

            const option = document.createElement('option');
            option.value = result.vehicle.id;
            option.textContent = result.vehicle.display_label;
            vehicleSelect.querySelector('optgroup[data-ownership="' + result.vehicle.ownership + '"]').appendChild(option);
            vehicleSelect.value = String(result.vehicle.id);
            newVehicleField.hidden = true;
            newVehicleInput.value = '';
            modelInput.value = '';
            ownershipSelect.selectedIndex = 0;
            syncVehicleDeleteButton();
        } catch (error) {
            newVehicleMessage.textContent = 'Could not add this vehicle. Please try again.';
        } finally {
            addExpenseVehicleButton.disabled = false;
        }
    }

    async function addCompanyCardFromExpense() {
        const cardName = newCardNameInput.value.trim();
        const lastFour = newCardLastFourInput.value.trim();
        if (!cardName) {
            newCardMessage.textContent = 'Enter a card name.';
            newCardNameInput.focus();
            return;
        }
        if (lastFour && !/^\d{4}$/.test(lastFour)) {
            newCardMessage.textContent = 'Last 4 digits must be 4 numbers.';
            newCardLastFourInput.focus();
            return;
        }

        addExpenseCardButton.disabled = true;
        newCardMessage.textContent = '';

        try {
            const response = await fetch(expenseModalEl.dataset.cardStoreUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    card_name: cardName,
                    last_four: lastFour || null,
                }),
            });
            const result = await response.json();

            if (!response.ok) {
                const errorMessage = Object.values(result.errors ?? {}).flat()[0];
                newCardMessage.textContent = errorMessage ?? result.message ?? 'Could not add this card.';
                return;
            }

            const option = document.createElement('option');
            option.value = result.card.id;
            option.textContent = result.card.label;
            const addNewOption = companyCardSelect.querySelector('option[value="__add_new_card__"]');
            companyCardSelect.add(option, addNewOption ?? null);
            companyCardSelect.value = String(result.card.id);
            newCardField.hidden = true;
            newCardNameInput.value = '';
            newCardLastFourInput.value = '';
            syncCompanyCardDeleteButton();
        } catch (error) {
            newCardMessage.textContent = 'Could not add this card. Please try again.';
        } finally {
            addExpenseCardButton.disabled = false;
        }
    }

    async function deleteVehicleFromExpense() {
        const vehicleId = vehicleSelect?.value;
        if (!vehicleId || vehicleId === '__add_new_vehicle__' || !deleteExpenseVehicleButton) return;
        const label = vehicleSelect.selectedOptions[0]?.textContent || 'this vehicle';
        if (!window.confirm('Delete vehicle "' + label + '"?')) return;

        deleteExpenseVehicleButton.disabled = true;
        try {
            const url = (expenseModalEl.dataset.vehicleDestroyUrl || '').replace('__ID__', encodeURIComponent(vehicleId));
            const response = await fetch(url, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                window.alert(result.message || 'Could not delete this vehicle.');
                return;
            }
            const opt = vehicleSelect.querySelector('option[value="' + vehicleId + '"]');
            if (opt) opt.remove();
            vehicleSelect.value = '';
            syncVehicleDeleteButton();
        } catch (error) {
            window.alert('Could not delete this vehicle. Please try again.');
        } finally {
            deleteExpenseVehicleButton.disabled = false;
        }
    }

    async function deleteCompanyCardFromExpense() {
        const cardId = companyCardSelect?.value;
        if (!cardId || cardId === '__add_new_card__' || !deleteExpenseCardButton) return;
        const label = companyCardSelect.selectedOptions[0]?.textContent || 'this card';
        if (!window.confirm('Delete company card "' + label + '"?')) return;

        deleteExpenseCardButton.disabled = true;
        try {
            const url = (expenseModalEl.dataset.cardDestroyUrl || '').replace('__ID__', encodeURIComponent(cardId));
            const response = await fetch(url, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                window.alert(result.message || 'Could not delete this company card.');
                return;
            }
            const opt = companyCardSelect.querySelector('option[value="' + cardId + '"]');
            if (opt) opt.remove();
            companyCardSelect.value = '';
            syncCompanyCardDeleteButton();
        } catch (error) {
            window.alert('Could not delete this company card. Please try again.');
        } finally {
            deleteExpenseCardButton.disabled = false;
        }
    }

    const expenseForm = document.getElementById('expenseForm');
    const expReceiptInput = document.getElementById('expReceipt');
    const expScanBtn = document.getElementById('expScanBtn');
    const expOcrSteps = document.getElementById('expOcrSteps');
    const expOcrNote = document.getElementById('expOcrNote');
    const expVendorInput = document.getElementById('expVendor');
    const expVendorTrnInput = document.getElementById('expVendorTrn');
    const expOcrDataInput = document.getElementById('expOcrData');
    const expAmountInput = document.getElementById('expAmountInclVat');
    const expVatRateSelect = document.getElementById('expVatRate');
    const expDateInput = document.getElementById('expDate');
    const expBillNumberInput = document.getElementById('expBillNumber');
    const expDescInput = document.getElementById('expDesc');
    const expAmountSummary = document.getElementById('expAmountSummary');
    const expSumSubtotal = document.getElementById('expSumSubtotal');
    const expSumVatLabel = document.getElementById('expSumVatLabel');
    const expSumVat = document.getElementById('expSumVat');
    const expSumTotal = document.getElementById('expSumTotal');

    const scanIconSvg = '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-scan"/></svg>';
    const refreshIconSvg = '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>';

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    let lastLineTotals = null;

    function updateExpenseAmountSummary() {
        if (!expAmountInput || !expVatRateSelect || !expAmountSummary) return;
        const enteredTotal = parseFloat(expAmountInput.value);
        if (!Number.isFinite(enteredTotal) || enteredTotal <= 0) {
            expAmountSummary.hidden = true;
            return;
        }

        const vatRate = parseFloat(expVatRateSelect.value || '0');
        let subtotal, vat, grandTotal;
        if (lastLineTotals && lastLineTotals.total > 0) {
            subtotal = lastLineTotals.subtotal;
            vat = lastLineTotals.vat;
            grandTotal = lastLineTotals.total;
        } else {
            grandTotal = Math.round(enteredTotal * 100) / 100;
            subtotal = vatRate > 0 ? Math.round((grandTotal / (1 + vatRate)) * 100) / 100 : grandTotal;
            vat = Math.round((grandTotal - subtotal) * 100) / 100;
        }

        expSumSubtotal.textContent = 'AED ' + subtotal.toFixed(2);
        expSumVatLabel.textContent = vatRate > 0 ? 'VAT (' + (vatRate * 100).toFixed(0) + '%)' : 'VAT (0%)';
        expSumVat.textContent = 'AED ' + vat.toFixed(2);
        expSumTotal.textContent = 'AED ' + grandTotal.toFixed(2);
        expAmountSummary.hidden = false;
    }

    if (expAmountInput) expAmountInput.addEventListener('input', updateExpenseAmountSummary);
    if (expVatRateSelect) expVatRateSelect.addEventListener('change', function () {
        recalcExpenseItems();
        updateExpenseAmountSummary();
    });

    // ---- Invoice line items (Description, Qty, Rate → Gross, VAT, Amount Inc. VAT) ----
    const expItemsBody = document.getElementById('expItemsBody');
    const expItemsWrap = document.getElementById('expItemsWrap');
    let expItemSeq = 0;

    function formatMoney(value) {
        return (Math.round(value * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function addExpenseItemRow(item = {}) {
        if (!expItemsBody) return;
        const i = expItemSeq++;
        const row = document.createElement('tr');
        row.innerHTML =
            '<td><input class="input" type="text" maxlength="255" name="items[' + i + '][description]" placeholder="e.g. PVC Cylindrical Vertical Tank"></td>' +
            '<td class="num"><input class="input" type="number" step="0.001" min="0.001" name="items[' + i + '][quantity]" value="1"></td>' +
            '<td class="num"><input class="input" type="number" step="0.01" min="0" name="items[' + i + '][rate]" placeholder="0.00"></td>' +
            '<td class="num" data-cell="gross">0.00</td>' +
            '<td class="num" data-cell="vat">0.00</td>' +
            '<td class="num" data-cell="amount"><b>0.00</b></td>' +
            '<td class="num"><button type="button" class="act" title="Remove line" aria-label="Remove line">' +
            '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg></button></td>';

        // set values via properties so scanned text is never parsed as HTML
        row.querySelector('[name$="[description]"]').value = item.description ?? '';
        if (item.quantity !== undefined && item.quantity !== null) row.querySelector('[name$="[quantity]"]').value = item.quantity;
        if (item.rate !== undefined && item.rate !== null) row.querySelector('[name$="[rate]"]').value = Number(item.rate).toFixed(2);

        row.querySelector('button').addEventListener('click', function () {
            row.remove();
            recalcExpenseItems();
            updateExpenseAmountSummary();
        });

        expItemsBody.appendChild(row);
        expItemsWrap.hidden = false;
        recalcExpenseItems();
        updateExpenseAmountSummary();
        if (!item.description) row.querySelector('[name$="[description]"]').focus();
    }

    function clearExpenseItems() {
        if (!expItemsBody) return;
        expItemsBody.innerHTML = '';
        expItemsWrap.hidden = true;
        recalcExpenseItems();
    }

    function recalcExpenseItems() {
        if (!expItemsBody) return;
        const vatRate = parseFloat(expVatRateSelect?.value || '0') || 0;
        let gross = 0, vat = 0, hasLines = false;

        expItemsBody.querySelectorAll('tr').forEach(function (row) {
            const desc = row.querySelector('[name$="[description]"]').value.trim();
            const qty = parseFloat(row.querySelector('[name$="[quantity]"]').value) || 1;
            const rate = parseFloat(row.querySelector('[name$="[rate]"]').value) || 0;
            const lineGross = Math.round(qty * rate * 100) / 100;
            const lineVat = Math.round(lineGross * vatRate * 100) / 100;

            row.querySelector('[data-cell="gross"]').textContent = formatMoney(lineGross);
            row.querySelector('[data-cell="vat"]').textContent = formatMoney(lineVat);
            row.querySelector('[data-cell="amount"] b').textContent = formatMoney(lineGross + lineVat);

            if (desc !== '' || rate > 0) hasLines = true;
            gross += lineGross;
            vat += lineVat;
        });

        document.getElementById('expItemsGross').textContent = formatMoney(gross);
        document.getElementById('expItemsVat').textContent = formatMoney(vat);
        document.getElementById('expItemsAmount').textContent = formatMoney(gross + vat);

        const totalWithVat = gross + vat;
        lastLineTotals = hasLines ? { subtotal: gross, vat: vat, total: totalWithVat } : null;

        // with lines, Amount Incl. VAT is their gross + VAT total (the server recalculates it the same way)
        if (expAmountInput) {
            expAmountInput.readOnly = hasLines;
            expAmountInput.title = hasLines ? 'Calculated from the line items' : '';
            if (hasLines) expAmountInput.value = totalWithVat > 0 ? totalWithVat.toFixed(2) : '';
        }
    }

    expItemsBody?.addEventListener('input', function () {
        recalcExpenseItems();
        updateExpenseAmountSummary();
    });

    if (expenseForm) {
        expenseForm.addEventListener('input', function (event) {
            if (event.target && event.target.classList) {
                event.target.classList.remove('ocr-filled');
            }
        });
        expenseForm.addEventListener('change', function (event) {
            if (event.target && event.target !== expReceiptInput && event.target.classList) {
                event.target.classList.remove('ocr-filled');
            }
        });
    }

    function setOcrStep(stepNumber) {
        if (!expOcrSteps) return;
        expOcrSteps.hidden = false;
        expOcrSteps.querySelectorAll('[data-s]').forEach(function (el) {
            const s = Number(el.dataset.s);
            el.classList.toggle('done', s < stepNumber);
            el.classList.toggle('current', s === stepNumber);
        });
    }

    function showOcrNote(toneClass, html) {
        if (!expOcrNote) return;
        expOcrNote.className = 'info-box full' + (toneClass ? ' ' + toneClass : '');
        expOcrNote.innerHTML = scanIconSvg + '<span>' + html + '</span>';
        expOcrNote.hidden = false;
    }

    function resetOcrUi() {
        if (expOcrSteps) expOcrSteps.hidden = true;
        if (expOcrNote) expOcrNote.hidden = true;
        if (expScanBtn) {
            expScanBtn.disabled = false;
            expScanBtn.innerHTML = scanIconSvg + ' Scan Receipt';
        }
    }

    function loadExternalScript(src, globalCheck) {
        if (globalCheck()) return Promise.resolve();
        window.__loadedVendorScripts = window.__loadedVendorScripts || {};
        if (window.__loadedVendorScripts[src]) return window.__loadedVendorScripts[src];

        window.__loadedVendorScripts[src] = new Promise(function (resolve, reject) {
            const script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = resolve;
            script.onerror = function () { reject(new Error('Failed to load OCR library: ' + src)); };
            document.head.appendChild(script);
        });

        return window.__loadedVendorScripts[src];
    }

    async function preprocessReceiptImage(file) {
        const objectUrl = URL.createObjectURL(file);
        try {
            const img = await new Promise(function (resolve, reject) {
                const image = new Image();
                image.onload = function () { resolve(image); };
                image.onerror = function () { reject(new Error('Could not read receipt image.')); };
                image.src = objectUrl;
            });

            // Upscale low-resolution thermal receipt photos (target ~1500px wide, capped at 3200px max dim)
            let scale = Math.min(2.5, Math.max(1, 1500 / Math.max(1, img.width)));
            if (Math.max(img.width, img.height) * scale > 3200) {
                scale = 3200 / Math.max(img.width, img.height);
            }

            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(img.width * scale));
            canvas.height = Math.max(1, Math.round(img.height * scale));
            const ctx = canvas.getContext('2d', { willReadFrequently: true });
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            if ('filter' in ctx) {
                ctx.filter = 'grayscale(1) contrast(1.6) brightness(1.12)';
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                ctx.filter = 'none';
            } else {
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                const imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const d = imgData.data;
                const factor = 1.6;
                for (let i = 0; i < d.length; i += 4) {
                    const gray = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
                    const enhanced = Math.max(0, Math.min(255, (gray - 128) * factor + 142));
                    d[i] = d[i + 1] = d[i + 2] = enhanced;
                }
                ctx.putImageData(imgData, 0, 0);
            }

            return canvas;
        } finally {
            URL.revokeObjectURL(objectUrl);
        }
    }

    function reconstructPdfPageLines(items) {
        const tokens = (items || [])
            .filter(function (it) { return it && typeof it.str === 'string' && it.str.trim() !== ''; })
            .map(function (it) {
                const tr = Array.isArray(it.transform) ? it.transform : [1, 0, 0, 10, 0, 0];
                return {
                    str: it.str,
                    x: Number(tr[4]) || 0,
                    y: Number(tr[5]) || 0,
                    w: Number(it.width) || 0,
                    h: Math.abs(Number(tr[3]) || 10) || 10,
                };
            });

        if (!tokens.length) return '';

        // Sort top-to-bottom (higher PDF Y first), then left-to-right
        tokens.sort(function (a, b) {
            return Math.abs(b.y - a.y) > 2.5 ? b.y - a.y : a.x - b.x;
        });

        const rows = [];
        tokens.forEach(function (tok) {
            const last = rows[rows.length - 1];
            const tol = last ? Math.max(3, last.h * 0.45) : 3;
            if (!last || Math.abs(tok.y - last.y) > tol) {
                rows.push({ y: tok.y, h: tok.h, items: [tok] });
            } else {
                last.items.push(tok);
            }
        });

        return rows.map(function (row) {
            row.items.sort(function (a, b) { return a.x - b.x; });
            let line = '';
            let prevEnd = null;
            let prevH = row.h;
            row.items.forEach(function (tok) {
                if (prevEnd !== null) {
                    const gap = tok.x - prevEnd;
                    if (!/\s$/.test(line) && !/^\s/.test(tok.str) && gap > Math.max(1.2, prevH * 0.15)) {
                        line += ' ';
                    }
                }
                line += tok.str;
                prevEnd = tok.x + tok.w;
                prevH = tok.h;
            });
            return line.trim();
        }).filter(Boolean).join('\n');
    }

    async function extractTextFromPdfFile(file) {
        await loadExternalScript(
            'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js',
            function () { return typeof window.pdfjsLib !== 'undefined'; }
        );
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

        const buffer = await file.arrayBuffer();
        const pdf = await window.pdfjsLib.getDocument({ data: buffer }).promise;
        const pageCount = Math.min(pdf.numPages || 1, 2);
        const pageTexts = [];

        for (let p = 1; p <= pageCount; p++) {
            const pg = await pdf.getPage(p);
            const tc = await pg.getTextContent();
            const txt = reconstructPdfPageLines(tc.items);
            if (txt) pageTexts.push(txt);
        }

        const embeddedText = pageTexts.join('\n').trim();
        if (embeddedText.replace(/\s+/g, '').length >= 25) {
            return { text: embeddedText, canvas: null };
        }

        const page = await pdf.getPage(1);
        const viewport = page.getViewport({ scale: 2.5 });
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(viewport.width);
        canvas.height = Math.round(viewport.height);
        await page.render({ canvasContext: canvas.getContext('2d'), viewport: viewport }).promise;
        return { text: '', canvas: canvas };
    }

    async function extractClientOcrText(file) {
        let ocrTarget = null;
        const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);

        if (isPdf) {
            const pdfResult = await extractTextFromPdfFile(file);
            if (pdfResult.text) {
                return pdfResult.text;
            }
            ocrTarget = pdfResult.canvas;
        } else {
            ocrTarget = await preprocessReceiptImage(file);
        }

        await loadExternalScript(
            'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js',
            function () { return typeof window.Tesseract !== 'undefined'; }
        );

        const worker = await window.Tesseract.createWorker('eng', 1, {
            logger: function (m) {
                if (m.status === 'recognizing text' && typeof m.progress === 'number' && expScanBtn) {
                    expScanBtn.innerHTML = '<span class="spin"></span>Reading ' + Math.round(m.progress * 100) + '%…';
                }
            },
        });

        try {
            const result = await worker.recognize(ocrTarget);
            return result?.data?.text || '';
        } finally {
            await worker.terminate();
        }
    }

    function applyScannedReceiptData(data, fileName) {
        const filledLabels = [];
        const notes = [];

        function markFilled(el, label) {
            if (!el) return;
            el.classList.add('ocr-filled');
            if (label) filledLabels.push(label);
        }

        // 1. Expense Category & Vehicle matching
        if (data.category && expenseCategorySelect) {
            const hasOption = Array.from(expenseCategorySelect.options).some(function (opt) { return opt.value === data.category; });
            if (hasOption) {
                expenseCategorySelect.value = data.category;
                syncFuelVehicleField();
                markFilled(expenseCategorySelect, 'expense type');
            }
        }

        if ((data.category === 'fuel' || data.category === 'parking') && vehicleSelect && !vehicleField.hidden) {
            if (data.vehicle_id) {
                vehicleSelect.value = String(data.vehicle_id);
                if (newVehicleField) newVehicleField.hidden = true;
                markFilled(vehicleSelect, 'vehicle (' + (data.vehicle_registration || data.vehicle_number) + ')');
            } else if (data.vehicle_number && newVehicleField && newVehicleInput) {
                vehicleSelect.value = '';
                newVehicleField.hidden = false;
                newVehicleInput.value = data.vehicle_number;
                if (newVehicleMessage) {
                    newVehicleMessage.textContent = 'Detected vehicle "' + data.vehicle_number + '" — click Add to save it to Vehicles.';
                }
                notes.push('Vehicle #' + escapeHtml(data.vehicle_number) + ' detected (click <b>Add</b> to save)');
            }
        }

        // 2. Payment Method (Cash / Company Card) & Saved Card matching
        // a receipt can't tell a credit bill from cash, so a chosen Credit Bill is kept
        const isCreditBill = document.getElementById('expTypeCreditBill').checked;
        if (!isCreditBill && (data.type === 'card' || data.type === 'cash')) {
            const radio = document.querySelector('#expenseModal input[name="type"][value="' + data.type + '"]');
            if (radio) {
                radio.checked = true;
                syncPaymentFields();
                filledLabels.push('payment method (' + (data.type === 'card' ? 'Company Card' : 'Cash') + ')');
            }
        }

        if (!isCreditBill && data.type === 'card' && companyCardSelect) {
            if (data.company_card_id) {
                companyCardSelect.value = String(data.company_card_id);
                if (newCardField) newCardField.hidden = true;
                markFilled(companyCardSelect, 'company card');
            } else if (data.card_last_four && newCardField && newCardLastFourInput) {
                companyCardSelect.value = '';
                newCardField.hidden = false;
                newCardLastFourInput.value = data.card_last_four;
                if (newCardMessage) {
                    newCardMessage.textContent = 'Detected card ending in ' + data.card_last_four + ' — enter a name and click Add to save it.';
                }
                notes.push('Card •••• ' + escapeHtml(data.card_last_four) + ' detected');
            }
        }

        // 3. Vendor & TRN
        if (data.vendor_name && expVendorInput && !expVendorInput.readOnly) {
            expVendorInput.value = data.vendor_name;
            markFilled(expVendorInput, 'vendor');
        }
        if (data.vendor_trn && expVendorTrnInput && !expVendorTrnInput.readOnly) {
            expVendorTrnInput.value = data.vendor_trn;
            markFilled(expVendorTrnInput, 'TRN');
        }

        // 4. VAT Rate & Amount
        if (expVatRateSelect && data.vat_rate !== undefined && data.vat_rate !== null) {
            expVatRateSelect.value = Number(data.vat_rate) === 0 ? '0' : '0.05';
        }
        const scannedItems = Array.isArray(data.items) ? data.items.filter(it => it && (it.description || Number(it.rate) > 0)) : [];
        if (scannedItems.length) {
            clearExpenseItems();
            scannedItems.forEach(it => addExpenseItemRow({ description: it.description || '', quantity: it.quantity ?? 1, rate: it.rate ?? 0 }));
            filledLabels.push(scannedItems.length + ' line item' + (scannedItems.length > 1 ? 's' : ''));
            markFilled(expAmountInput, 'amount');
        } else if (data.grand_total !== null && data.grand_total !== undefined && Number(data.grand_total) > 0 && expAmountInput) {
            expAmountInput.value = Number(data.grand_total).toFixed(2);
            markFilled(expAmountInput, 'amount');
        } else if (data.subtotal !== null && data.subtotal !== undefined && Number(data.subtotal) > 0 && expAmountInput) {
            const scannedVatRate = Number(data.vat_rate ?? (expVatRateSelect?.value || 0));
            const computedTotal = Number(data.subtotal) * (1 + (Number.isFinite(scannedVatRate) ? scannedVatRate : 0));
            expAmountInput.value = computedTotal.toFixed(2);
            markFilled(expAmountInput, 'amount');
        }
        updateExpenseAmountSummary();

        // 5. Date & Receipt Reference & Description
        if (data.date && expDateInput) {
            const minDate = expDateInput.min || '';
            const maxDate = expDateInput.max || '';
            if ((!minDate || data.date >= minDate) && (!maxDate || data.date <= maxDate)) {
                expDateInput.value = data.date;
                markFilled(expDateInput, 'date');
            }
        }
        if (data.bill_number && expBillNumberInput) {
            expBillNumberInput.value = data.bill_number;
            markFilled(expBillNumberInput, 'invoice no.');
        }
        [
            ['vendor_address', 'expVendorAddress', 'address'],
            ['lpo_number', 'expLpoNumber', 'LPO no.'],
            ['payment_terms', 'expPaymentTerms', 'terms'],
            ['job_reference', 'expJobReference', 'job details'],
        ].forEach(function ([key, id, label]) {
            const input = document.getElementById(id);
            if (data[key] !== null && data[key] !== undefined && String(data[key]).trim() !== '' && input && !input.readOnly) {
                input.value = String(data[key]).trim();
                markFilled(input, label);
            }
        });
        const fallbackDesc = !data.description && scannedItems.length
            ? scannedItems.map(it => it.description).filter(Boolean).slice(0, 3).join(', ')
            : '';
        const finalDesc = data.description || fallbackDesc;
        if (finalDesc && expDescInput) {
            expDescInput.value = finalDesc;
            markFilled(expDescInput, 'description');
        }

        if (expOcrDataInput) {
            expOcrDataInput.value = JSON.stringify({
                vendor_name: data.vendor_name ?? null,
                vendor_trn: data.vendor_trn ?? null,
                vehicle_number: data.vehicle_number ?? null,
                card_last_four: data.card_last_four ?? null,
                grand_total: data.grand_total ?? null,
                vat_amount: data.vat_amount ?? null,
                bill_number: data.bill_number ?? null,
            });
        }

        setOcrStep(4);

        if (filledLabels.length > 0) {
            const totalPart = data.grand_total ? ' (Total AED ' + Number(data.grand_total).toFixed(2) + ')' : '';
            const extraNotes = notes.length ? ' · ' + notes.join(' · ') : '';
            showOcrNote(
                'ok',
                'Extracted from <b>' + escapeHtml(fileName) + '</b>: ' + escapeHtml(filledLabels.join(', ')) + totalPart + extraNotes + '. <b>Review and adjust any field before submitting.</b>'
            );
        } else {
            showOcrNote(
                'bad',
                'Could not clearly read fields from <b>' + escapeHtml(fileName) + '</b>. Please fill the fields manually or upload a clearer photo.'
            );
        }
    }

    function handleScanReceiptClick() {
        if (!expReceiptInput) return;
        if (!expReceiptInput.files || expReceiptInput.files.length === 0) {
            expReceiptInput.click();
            return;
        }
        scanExpenseReceipt();
    }

    async function scanExpenseReceipt() {
        if (!expReceiptInput || !expReceiptInput.files || expReceiptInput.files.length === 0) {
            return;
        }
        const file = expReceiptInput.files[0];
        const scanUrl = expenseModalEl?.dataset.receiptScanUrl;
        if (!scanUrl) return;

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || window.csrfToken || '';

        setOcrStep(1);
        expScanBtn.disabled = true;
        expScanBtn.innerHTML = '<span class="spin"></span>Reading…';
        showOcrNote('', 'Scanning <b>' + escapeHtml(file.name) + '</b>…');

        try {
            // Step 1: Try backend endpoint first (Vision AI or server CLI OCR if configured)
            const uploadForm = new FormData();
            uploadForm.append('receipt', file);

            const initialRes = await fetch(scanUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: uploadForm,
            });
            const initialJson = await initialRes.json();

            if (!initialRes.ok) {
                throw new Error(initialJson.message || 'Receipt scan failed.');
            }

            let extracted = initialJson.data || null;

            // Step 2: Client-side OCR fallback via preprocessed Canvas + Tesseract.js / PDF.js
            if (initialJson.needs_client_ocr) {
                setOcrStep(2);
                const ocrText = await extractClientOcrText(file);
                if (!ocrText || ocrText.trim().length < 4) {
                    throw new Error('No readable text detected in this receipt image. Please enter the details manually.');
                }

                setOcrStep(3);
                expScanBtn.innerHTML = '<span class="spin"></span>Extracting…';

                const parseRes = await fetch(scanUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ ocr_text: ocrText }),
                });
                const parseJson = await parseRes.json();
                if (!parseRes.ok || !parseJson.data) {
                    throw new Error(parseJson.message || 'Could not parse extracted receipt text.');
                }
                extracted = parseJson.data;
            }

            if (!extracted) {
                throw new Error('Could not extract receipt fields.');
            }

            applyScannedReceiptData(extracted, file.name);
        } catch (error) {
            setOcrStep(3);
            showOcrNote('bad', escapeHtml(error?.message || 'Receipt scanning failed. Please fill the fields manually.'));
        } finally {
            expScanBtn.disabled = false;
            expScanBtn.innerHTML = refreshIconSvg + ' Re-scan';
        }
    }

    if (expReceiptInput) {
        expReceiptInput.addEventListener('change', function () {
            if (!expReceiptInput.files || expReceiptInput.files.length === 0) {
                resetOcrUi();
                return;
            }
            scanExpenseReceipt();
        });
    }

    if (document.getElementById('expenseModal')?.dataset.autoOpen === '1') {
        openExpenseModal();
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeExpenseModal();
    });

    window.submitExpenseVoid = function (voidUrl, expenseNumber) {
        const voidForm = document.getElementById('expenseVoidForm');
        if (!voidForm || !voidUrl) return;
        voidForm.action = voidUrl;
        voidForm.dataset.confirm = (expenseNumber ? expenseNumber : 'This expense') + ' will be marked as Void and can no longer be resubmitted.';
        voidForm.requestSubmit();
    };

    function voidExpenseFromModal() {
        const voidBtn = document.getElementById('expVoidBtn');
        if (!voidBtn || !voidBtn.dataset.voidUrl) return;
        window.submitExpenseVoid(voidBtn.dataset.voidUrl, voidBtn.dataset.expenseNumber);
    }
</script>
@endpush
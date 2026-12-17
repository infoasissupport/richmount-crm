@extends('layouts.app')

@section('title', $lead->lead_number . ' · ' . $lead->company_name)
@section('page_id', 'lead')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <a class="crumb" href="{{ route('leads.index') }}">Leads</a>
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">{{ $lead->lead_number }}</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>{{ $lead->company_name }}</h1>
    </div>
    <div class="page-actions">
        {{-- close a lead that can't be taken on; the popup asks for the reason first --}}
        @can('close', $lead)
        <button class="btn btn-ghost lead-close-btn" type="button" id="closeLeadBtn" onclick="openCloseLeadModal()">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            Close Lead
        </button>
        @endcan

        @can('update', $lead)
        <button class="btn btn-ghost" type="button" onclick="openEditLeadModal(editLeadData)">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
            Edit Lead
        </button>
        @endcan

        @can('quotes.create')
        @php
            $existingEditableQuote = $lead->quotations
                ->whereIn('status', ['draft', 'rejected'])
                ->sortByDesc('id')
                ->first(fn ($q) => auth()->user()->can('view', $q));
            $canStartQuote = $existingEditableQuote !== null || $lead->canCreateQuotation();
        @endphp
        @if($canStartQuote)
        <a class="btn btn-primary" href="{{ $existingEditableQuote ? route('quotations.builder', ['id' => $existingEditableQuote->id]) : route('quotations.builder', ['lead' => $lead->id]) }}">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $existingEditableQuote ? 'edit' : 'file-plus' }}"/></svg>
            {{ $existingEditableQuote ? ($existingEditableQuote->status === 'rejected' ? 'Edit Rejected Quotation' : 'Open Draft Quotation') : 'Create Quotation' }}
        </a>
        @endif
        @endcan
    </div>
</section>

<div class="dash-scroll">
    {{-- Status Stepper --}}
    @php
        $steps = ['new' => 1, 'draft' => 2, 'sent' => 3, 'awarded' => 4, 'project' => 5];
        $currentStep = $steps[$lead->stage] ?? 1;
    @endphp
    <section class="card status-bar">
        <ol class="stepper wide" id="leadStepper">
            <li class="{{ $currentStep > 1 ? 'done' : ($currentStep == 1 ? 'current' : '') }}">
                <span>1</span>New Lead
            </li>
            <li class="{{ $currentStep > 2 ? 'done' : ($currentStep == 2 ? 'current' : '') }}">
                <span>2</span>Draft Quotation
            </li>
            <li class="{{ $currentStep > 3 ? 'done' : ($currentStep == 3 ? 'current' : '') }}">
                <span>3</span>Sent Quotation
            </li>
            <li class="{{ $currentStep > 4 ? 'done' : ($currentStep == 4 ? 'current' : '') }}">
                <span>4</span>Awarded
            </li>
            <li class="{{ $currentStep >= 5 ? 'done' : '' }}">
                <span>5</span>Project
            </li>
        </ol>
    </section>

    {{-- closed by hand: who, when and why --}}
    @if($lead->close_reason)
        <div class="info-box bad" id="leadClosedNote">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
            <span>
                <strong>Lead closed</strong>
                by {{ $lead->closedBy?->name ?? 'a user' }}{{ $lead->closed_at ? ' on ' . $lead->closed_at->format('d M Y, h:i A') : '' }}.
                Reason: {{ $lead->close_reason }}
            </span>
        </div>
    @endif

    {{-- Details Grid --}}
    <div class="detail-grid lead-detail-grid">
        {{-- left column: lead details with the activity timeline under it --}}
        <div class="detail-stack">
        <section class="card">
            <header class="card-head">
                <h2>
                    Lead Details
                </h2>
                <span class="pill pill-{{ $lead->statusTone() }}"><i></i>{{ $lead->statusLabel() }}</span>
            </header>
            <dl class="kv" id="leadKv">
                <dt>Lead Number</dt><dd><strong>{{ $lead->lead_number }}</strong></dd>
                <dt>Lead Date</dt><dd>{{ $lead->lead_date ? $lead->lead_date->format('d M Y') : '—' }}</dd>
                <dt>Customer / Company</dt><dd><b>{{ $lead->company_name }}</b></dd>
                <dt>RFQ / PR Number</dt><dd><code>{{ $lead->rfq_number ?: 'N/A' }}</code></dd>
                <dt>Project Subject</dt><dd>{{ $lead->subject }}</dd>
                <dt>Department</dt><dd>{{ ucfirst($lead->department) }}</dd>
                <dt>Branch</dt><dd>{{ $lead->branch->name }} ({{ $lead->branch->quote_format }})</dd>
                <dt>Assigned Engineer</dt>
                <dd>
                    @if($lead->assignedEngineer)
                        <span class="cell-who">
                            <span class="avatar sm av-blue">{{ $lead->assignedEngineer->initials }}</span>
                            <span class="cell-text"><b>{{ $lead->assignedEngineer->name }}</b></span>
                        </span>
                    @else
                        <span style="color: #999; font-style: italic;">Unassigned</span>
                    @endif
                </dd>
                <dt>Lead Source</dt><dd>{{ $lead->source }}</dd>
                <dt>Estimated Value</dt>
                <dd><b style="color: var(--primary);">AED {{ number_format($lead->estimated_value, 2) }}</b></dd>
            </dl>
        </section>

        @include('leads.partials.activity-timeline')
        </div>

        <div class="detail-stack">
        <section class="card">
            <header class="card-head">
                <h2>
                    Contact &amp; Documents
                </h2>
                <button class="btn btn-ghost btn-sm print-hide" type="button" onclick="openLeadPrintModal()" data-tip="Print lead summary" aria-haspopup="dialog" aria-controls="leadPrintModal">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-printer"/></svg>
                    Print
                </button>
            </header>
            <dl class="kv" id="contactKv">
                <dt>Contact Person</dt><dd>{{ $lead->contact_person ?: '—' }}</dd>
                <dt>Phone</dt><dd>{{ $lead->phone ?: '—' }}</dd>
                <dt>Email</dt><dd class="no-caps">{{ $lead->email ?: '—' }}</dd>
            </dl>

            <div class="dr-section" >
                <h5>Notes &amp; Scope Requirements</h5>
                <p class="notes" style="background:#fafafa; border:1px solid #eee; padding:10px; border-radius:4px; font-size:12px;">{{ trim((string) $lead->notes) ?: 'No additional notes provided.' }}</p>
            </div>

            <div class="dr-section" >
                <h5>Attachments ({{ $lead->attachments->count() }})</h5>
                <ul class="file-list">
                    @forelse($lead->attachments as $att)
                        @php
                            $attExt = strtolower(pathinfo($att->file_name ?: $att->file_path, PATHINFO_EXTENSION));
                            $attPreview = in_array($attExt, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg'], true) ? 'image' : ($attExt === 'pdf' ? 'pdf' : null);
                        @endphp
                        <li>
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $attPreview === 'image' ? 'image' : 'file-text' }}"/></svg>
                            <a href="{{ asset('storage/' . $att->file_path) }}" target="_blank" @if($attPreview) data-preview="{{ $attPreview }}" data-preview-title="{{ $att->file_name }}" @endif>{{ $att->file_name }}</a>
                            <small style="color: #888;">({{ round($att->file_size / 1024) }} KB)</small>
                        </li>
                    @empty
                        <li style="color: #888; font-style: italic;">No attached files.</li>
                    @endforelse
                </ul>
            </div>
        </section>

        {{-- engineer notes & comments sit in the right column, under Contact & Documents --}}
        @include('leads.partials.comments')
        </div>
    </div>

</div>

{{-- Edit Lead: the same popup as Lead Management and the dashboard --}}
@can('update', $lead)
    @include('leads.partials.form-modal', ['returnTo' => route('leads.show', $lead)])
@endcan

@include('quotations.partials.preview-modal')

@can('close', $lead)
{{-- Close Lead: the reason is required and is shown on the lead and in its activity timeline --}}
<div class="modal-wrap confirm-wrap" id="closeLeadModal" style="display: none;" onclick="if(event.target === this) closeCloseLeadModal()">
    <div class="modal confirm-modal reject-modal" role="dialog" aria-modal="true" aria-labelledby="closeLeadTitle">
        <span class="confirm-icon tone-danger" aria-hidden="true">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-x"/></svg>
        </span>
        <h3 id="closeLeadTitle">Close Lead?</h3>
        <p>Lead <strong>{{ $lead->lead_number }}</strong> will be marked <strong>Closed</strong>. Tell us why it can't be taken on.</p>

        <form id="closeLeadForm" method="POST" action="{{ route('leads.close', $lead) }}">
            @csrf
            <div class="field">
                <label class="label req" for="closeLeadReason">Reason for Closing</label>
                <textarea class="textarea" id="closeLeadReason" name="close_reason" rows="3" required minlength="3" maxlength="1000" placeholder="e.g. Outside our scope of work, client cancelled the enquiry, or no capacity in this period.">{{ old('close_reason') }}</textarea>
                @error('close_reason')<small class="field-error" style="color: var(--red); font-size: 12px;">{{ $message }}</small>@enderror
            </div>
            <div class="confirm-actions">
                <button class="btn btn-ghost" type="button" onclick="closeCloseLeadModal()">Cancel</button>
                <button class="btn btn-danger" type="submit">Close Lead</button>
            </div>
        </form>
    </div>
</div>
@push('scripts')
<script>
    function openCloseLeadModal() {
        var m = document.getElementById('closeLeadModal');
        m.style.display = 'flex';
        m.classList.add('open');
        setTimeout(function () { document.getElementById('closeLeadReason').focus(); }, 50);
    }
    function closeCloseLeadModal() {
        var m = document.getElementById('closeLeadModal');
        m.classList.remove('open');
        m.style.display = 'none';
    }
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && document.getElementById('closeLeadModal').style.display !== 'none') closeCloseLeadModal();
    });
    // a rejected reason (e.g. too short) reopens the popup with the message
    @if($errors->has('close_reason'))
        document.addEventListener('DOMContentLoaded', openCloseLeadModal);
    @endif
</script>
@endpush
@endcan

{{-- Print lead summary: the popup previews the data, Print confirms and prints #leadPrintSheet --}}
@php
    $leadPrintRows = [
        'Client Name' => $lead->customer_name ?: $lead->company_name,
        'RFQ Number' => $lead->rfq_number,
        'Project Name' => $lead->subject,
        'Contact Person' => $lead->contact_person,
        'Phone Number' => $lead->phone,
    ];
    $leadPrintNotes = trim((string) $lead->notes) ?: 'No additional notes provided.';
@endphp
<div class="modal-wrap" id="leadPrintModal" style="display: none;" onclick="if(event.target === this) closeLeadPrintModal()">
    <div class="modal modal-sm" role="dialog" aria-modal="true" aria-labelledby="leadPrintTitle">
        <div class="modal-head">
            <div>
                <h3 id="leadPrintTitle">Print Lead</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeLeadPrintModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <dl class="kv lead-print-kv">
                @foreach($leadPrintRows as $label => $value)
                    <dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd>
                @endforeach
            </dl>
            <h5 class="lead-print-h">Notes &amp; Scope Requirements</h5>
            <p class="lead-print-notes">{{ $leadPrintNotes }}</p>
        </div>
        <div class="modal-foot">
            <button class="btn btn-ghost" type="button" onclick="closeLeadPrintModal()">Cancel</button>
            <button class="btn btn-primary" type="button" onclick="printLeadSheet()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-printer"/></svg>
                Print
            </button>
        </div>
    </div>
</div>
{{-- printed in the company document format shared with quotations (letterhead, bordered tables, address band) --}}
@include('quotations.partials.document-css')
<style>
    /* only this page's print sheet: no browser header/footer (title, URL, date), A4 */
    @media print { @page { size: A4; margin: 0; } }
</style>
<div class="print-only lead-print-sheet" id="leadPrintSheet">
    <div class="qdoc">
        @include('quotations.partials.document-letterhead')

        <div class="qd-title">LEAD DETAILS</div>

        <table class="qd-box">
            <tr><th colspan="2">LEAD: {{ $lead->lead_number }} &nbsp;|&nbsp; DATE: {{ $lead->lead_date?->format('d M Y') ?? '—' }}</th></tr>
            @foreach($leadPrintRows as $label => $value)
                <tr><td class="k">{{ $label }}:</td><td>{{ $value ?: '—' }}</td></tr>
            @endforeach
        </table>

        <table class="qd-box">
            <tr><th>NOTES &amp; SCOPE REQUIREMENTS:</th></tr>
            <tr><td class="lead-print-notes-cell"><p>{{ $leadPrintNotes }}</p></td></tr>
        </table>

        @include('quotations.partials.document-footer')
    </div>
</div>

{{-- Assign Engineer Modal --}}
@can('leads.assign')
<div class="modal-wrap" id="assignModal" style="display: none;" onclick="if(event.target === this) closeAssignModal()">
    <div class="modal modal-sm" role="dialog" aria-modal="true">
        <div class="modal-head">
            <div>
                <h3>Assign Engineer</h3>
                <p>{{ $lead->lead_number }} &bull; {{ $lead->company_name }}</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeAssignModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form method="POST" action="{{ route('leads.assign', $lead) }}">
            @csrf
            <div class="modal-body">
                <label class="field">
                    <span class="field-label">Project Engineer</span>
                    <span class="select-wrap">
                        <select name="engineer_id" required>
                            @foreach($engineers as $eng)
                                <option value="{{ $eng->id }}" {{ $lead->assigned_engineer_id == $eng->id ? 'selected' : '' }}>
                                    {{ $eng->name }} ({{ $eng->branch?->short_name ?? 'All Branches' }})
                                </option>
                            @endforeach
                        </select>
                    </span>
                </label>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeAssignModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">Assign</button>
            </div>
        </form>
    </div>
</div>
@endcan

@php
    $editLeadData = $lead->only(['id', 'lead_number', 'company_name', 'subject', 'contact_person', 'phone', 'email', 'rfq_number',
        'branch_id', 'assigned_engineer_id', 'source', 'estimated_value', 'notes', 'stage'])
        + ['lead_date' => $lead->lead_date?->format('Y-m-d'), 'recorded_by' => $lead->createdBy?->name];
@endphp
<script>
    // fields for the shared Edit Lead popup (leads.partials.form-modal), same shape as the lead tables use
    var editLeadData = @json($editLeadData);

    function openAssignModal() {
        var m = document.getElementById('assignModal');
        if (m) {
            m.style.display = 'flex';
            m.classList.add('open');
        }
    }
    function closeAssignModal() {
        var m = document.getElementById('assignModal');
        if (m) {
            m.classList.remove('open');
            m.style.display = 'none';
        }
    }

    // ?open=edit / ?open=assign (links from the lead row menus) opens that modal on load;
    // waits for DOMContentLoaded because the Edit popup's script is pushed to the end of the page
    document.addEventListener('DOMContentLoaded', function () {
        var open = new URLSearchParams(window.location.search).get('open');
        if (open === 'edit' && typeof openEditLeadModal === 'function') openEditLeadModal(editLeadData);
        if (open === 'assign') openAssignModal();
    });

    function openLeadPrintModal() {
        const modal = document.getElementById('leadPrintModal');
        modal.style.display = 'flex';
        modal.classList.add('open');
    }
    function closeLeadPrintModal() {
        const modal = document.getElementById('leadPrintModal');
        modal.classList.remove('open');
        modal.style.display = 'none';
    }

    /** Confirmed from the popup: prints only the lead print sheet (the print styles hide the rest of the page while body.print-one-card is set). */
    function printLeadSheet() {
        closeLeadPrintModal();
        const card = document.getElementById('leadPrintSheet');
        // a direct child of <body>, so the print styles can drop everything else (no blank trailing pages)
        document.body.appendChild(card);
        card.classList.add('print-target');
        document.body.classList.add('print-one-card');
        const cleanUp = () => {
            card.classList.remove('print-target');
            document.body.classList.remove('print-one-card');
            window.removeEventListener('afterprint', cleanUp);
        };
        window.addEventListener('afterprint', cleanUp);
        window.print();
    }
</script>
@endsection

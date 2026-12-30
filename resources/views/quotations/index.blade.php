@extends('layouts.app')

@section('title', 'Quotations')
@section('page_id', 'quotations')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Quotations</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Quotations</h1>
    </div>
</section>

<div class="dash-scroll">
    {{-- KPIs --}}
    @include('partials.kpi-cards', ['kpis' => $kpiCards, 'gridClass' => 'four'])

    {{-- Quotations Table Card (same header, filters and cell design as Lead Management) --}}
    <section class="card fill" id="quotesTable">
        <header class="card-head recent-head">
            <h2>Quotations</h2>
            <div class="head-actions">
                <form method="GET" action="{{ route('quotations.index') }}" class="recent-filters">
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search by quote no, client, subject..." aria-label="Search quotations" onchange="this.form.submit()">
                    </label>

                    {{-- the status dropdown replaces the old tabs (same "tab" filter, with counts) --}}
                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="tab" aria-label="Filter by status" onchange="this.form.submit()">
                            @php
                                $tabOptions = auth()->user()->isAccountant()
                                    ? [
                                        'all' => 'All Status',
                                        'approved' => 'Approved',
                                        'awarded' => 'Awarded',
                                        'awaiting_project' => 'Awaiting Project',
                                    ]
                                    : [
                                        'all' => 'All Status',
                                        'draft' => 'Draft',
                                        'pending' => 'Pending Approval',
                                        'approved' => 'Approved',
                                        'rejected' => 'Revision Req.',
                                        'sent' => 'Sent',
                                        'awarded' => 'Awarded',
                                        'awaiting_project' => 'Awaiting Project',
                                    ];
                                // project engineers choose between draft and awarded; another status is listed only while it is open
                                if (auth()->user()->isEngineer()) {
                                    $tabOptions = array_intersect_key($tabOptions, array_flip(['all', 'draft', 'awarded', $tab]));
                                }
                            @endphp
                            @foreach($tabOptions as $tKey => $tLabel)
                                <option value="{{ $tKey }}" {{ $tab === $tKey ? 'selected' : '' }}>{{ $tLabel }} ({{ $tabCounts[$tKey] ?? 0 }})</option>
                            @endforeach
                        </select>
                    </span>

                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                        <select name="period" aria-label="Date period" onchange="this.form.submit()">
                            <option value="month" {{ $period === 'month' ? 'selected' : '' }}>This Month</option>
                            <option value="7" {{ $period === '7' ? 'selected' : '' }}>Last 7 Days</option>
                            <option value="30" {{ $period === '30' ? 'selected' : '' }}>Last 30 Days</option>
                            <option value="year" {{ $period === 'year' ? 'selected' : '' }}>This Year</option>
                            <option value="all" {{ $period === 'all' ? 'selected' : '' }}>All Time</option>
                        </select>
                    </span>
                </form>
            </div>
        </header>

        <div class="table-wrap page">
            <table class="table cards" id="quotesList">
                <thead>
                    <tr>
                        <th class="dt-no">Sl No</th>
                        <th>Quote No</th>
                        <th>Client</th>
                        <th>Project</th>
                        <th>Engineer</th>
                        {{-- project engineers don't get pricing in the list --}}
                        @unless(auth()->user()->isEngineer())
                        <th class="num">Total (AED)</th>
                        @endunless
                        <th>Status</th>
                        <th>
                            Date
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-down"/></svg>
                        </th>
                        <th class="ta-r">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($quotations as $q)
                        @php
                            $qLead = $q->lead;
                            $client = $qLead?->company_name ?: '—';
                            $engineerName = $qLead?->assignedEngineer?->name ?? $q->preparedBy?->name;
                            $qTone = match ($q->status) {
                                'draft' => 'amber',
                                'pending' => 'purple',
                                'approved' => 'blue',
                                'rejected' => 'red',
                                'sent' => 'pink',
                                'awarded' => 'primary',
                                default => 'gray',
                            };
                            $qLabel = match ($q->status) {
                                'pending' => 'Pending Approval',
                                'rejected' => 'Revision Req.',
                                default => ucfirst($q->status),
                            };
                            // data for the shared preview popup (quotations.partials.preview-modal)
                            $quoteDisplay = $q->displayNumber();
                            $quotePreview = [
                                'number' => $quoteDisplay,
                                'doc' => route('quotations.document', $q),
                                'pdf' => route('quotations.pdf', $q),
                                'output' => $q->output_type ?: 'tax',
                            ];
                            // clicking the row opens the edit popup; for project engineers only while they can edit the quotation (not once awarded)
                            $rowOpensEdit = ! auth()->user()->isEngineer() || auth()->user()->can('update', $q);
                        @endphp
                        <tr class="quote-row {{ $rowOpensEdit ? 'clickable' : '' }}"
                            @if($rowOpensEdit)
                            data-edit-quote="{{ route('quotations.builder', ['id' => $q->id, 'embed' => 1]) }}"
                            data-quote-number="{{ $quoteDisplay }}"
                            data-quote-href="{{ route('quotations.builder', ['id' => $q->id]) }}"
                            @endif>
                            <td class="dt-no" data-label="Sl No">{{ $quotations->firstItem() + $loop->index }}</td>
                            <td data-label="Quote No">
                                @if($q->quote_number)
                                    {{ $q->quote_number }}
                                @else
                                    <span class="pill pill-gray" style="font-size: 11px;">Generated on send</span>
                                @endif
                            </td>
                            <td class="strong" data-label="Client" title="{{ $client }}">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($client) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($client) }}</span>
                                    <span class="cell-text">
                                        {{ $client }}
                                        @if($qLead?->contact_person)<small>Attn: {{ $qLead->contact_person }}</small>@endif
                                    </span>
                                </span>
                            </td>
                            <td data-label="Project" title="{{ $qLead?->subject }}">
                                <span class="cell-text">
                                    {{ $qLead?->subject ?: '—' }}
                                    @if($qLead)<small>{{ $qLead->departmentLabel() }}</small>@endif
                                </span>
                            </td>
                            <td data-label="Engineer">
                                @if($engineerName)
                                    <span class="cell-who">
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($engineerName) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($engineerName) }}</span>
                                        <span class="cell-text">
                                            {{ $engineerName }}
                                            <small>Project Engineer</small>
                                        </span>
                                    </span>
                                @else
                                    <span style="color: var(--muted); font-size: 11px;">Unassigned</span>
                                @endif
                            </td>
                            @unless(auth()->user()->isEngineer())
                            <td class="num" data-label="Total (AED)"><b>{{ number_format($q->grand_total, 2) }}</b></td>
                            @endunless
                            <td data-label="Status">
                                <span class="pill pill-{{ $qTone }}" title="{{ $q->rejection_reason }}"><i></i>{{ $qLabel }}</span>
                            </td>
                            <td data-label="Date">
                                <span class="cell-date">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                    {{ $q->quote_date->format('d M Y') }}
                                </span>
                            </td>
                            <td class="ta-r" data-label="Action">
                                <span class="row-actions">
                                    <a class="act view" href="{{ route('quotations.builder', ['id' => $q->id, 'preview' => 1]) }}" title="View Quotation"
                                       aria-label="View {{ $quoteDisplay }}" data-quote-preview='@json($quotePreview)'>
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    </a>
                                    {{-- project engineers edit from "Open in builder" or by clicking the row --}}
                                    @if(! auth()->user()->isEngineer() && (auth()->user()->can('update', $q) || auth()->user()->can('reopen', $q)))
                                    <a class="act edit" href="{{ route('quotations.builder', ['id' => $q->id]) }}" title="Edit Quotation" aria-label="Edit {{ $quoteDisplay }}"
                                       data-edit-quote="{{ route('quotations.builder', ['id' => $q->id, 'embed' => 1]) }}" data-quote-number="{{ $quoteDisplay }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                    </a>
                                    @endif
                                    @if(auth()->user()->isEngineer())
                                    @if($q->status === 'draft')
                                    <a class="act builder" href="{{ route('quotations.builder', ['id' => $q->id]) }}" title="Open in builder" aria-label="Open {{ $quoteDisplay }} in builder">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
                                    </a>
                                    @endif
                                    <a class="act download" href="{{ route('quotations.pdf', $q) }}" title="Download PDF" aria-label="Download PDF of {{ $quoteDisplay }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
                                    </a>
                                    @can('delete', $q)
                                    @php $deleteQuote = ['url' => route('quotations.destroy', $q), 'client' => $client]; @endphp
                                    <button type="button" class="act delete" title="Delete Draft" aria-label="Delete draft quotation for {{ $client }}" data-delete-quote='@json($deleteQuote)'>
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                                    </button>
                                    @endcan
                                    @else
                                    <button type="button" class="act more" data-row-menu title="More" aria-label="More actions for {{ $quoteDisplay }}" aria-haspopup="menu" aria-expanded="false">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-more-vertical"/></svg>
                                    </button>
                                    <div class="popover row-menu" role="menu" hidden>
                                        <a href="{{ route('quotations.builder', ['id' => $q->id]) }}" class="pop-item" role="menuitem">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
                                            <span>Open in builder</span>
                                        </a>
                                        <a href="{{ route('quotations.pdf', $q) }}" class="pop-item" role="menuitem">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
                                            <span>Download PDF</span>
                                        </a>

                                        {{-- next workflow step for this status --}}
                                        @if($q->status === 'approved')
                                            @can('quotes.send')
                                            <div class="pop-div"></div>
                                            <button type="button" class="pop-item" role="menuitem" onclick="closeRowMenu(); openSendModalFor({{ $q->id }}, '{{ $q->quote_number ?? '' }}', '{{ addslashes($client) }}', '{{ addslashes($qLead?->subject ?? '') }}', '{{ number_format($q->subtotal, 2) }}', '{{ number_format($q->vat_amount, 2) }}', '{{ number_format($q->grand_total, 2) }}', '{{ addslashes($qLead?->email ?? '') }}', '{{ addslashes($qLead?->contact_person ?: ($qLead?->customer_name ?: $client)) }}')">
                                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-send"/></svg>
                                                <span>Send to Client</span>
                                            </button>
                                            @endcan
                                        @elseif($q->status === 'pending')
                                            <div class="pop-div"></div>
                                            <a href="{{ route('quotations.builder', ['id' => $q->id]) }}" class="pop-item" role="menuitem">
                                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                                                <span>Review &amp; Approve</span>
                                            </a>
                                        @elseif($q->status === 'sent')
                                            @can('quotes.award')
                                            <div class="pop-div"></div>
                                            <form action="{{ route('quotations.award', $q) }}" method="POST" data-confirm="{{ $q->quote_number ? "Quotation {$q->quote_number}" : 'Draft quotation' }} will be marked as Awarded." data-confirm-title="Mark as awarded?" data-confirm-ok="Mark Awarded" data-confirm-tone="success" data-confirm-icon="award">
                                                @csrf
                                                <button type="submit" class="pop-item" role="menuitem">
                                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-award"/></svg>
                                                    <span>Mark as Awarded</span>
                                                </button>
                                            </form>
                                            @endcan
                                        @elseif($q->status === 'awarded')
                                            @if($q->project)
                                                <div class="pop-div"></div>
                                                <a href="{{ route('projects.show', $q->project) }}" class="pop-item" role="menuitem">
                                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-briefcase"/></svg>
                                                    <span>Open Project</span>
                                                </a>
                                            @else
                                                @can('projects.create')
                                                <div class="pop-div"></div>
                                                <form action="{{ route('projects.create-from-quote', $q) }}" method="POST" data-confirm="A new project will be created from {{ $q->quote_number ? "quotation {$q->quote_number}" : 'this quotation' }}." data-confirm-title="Create project?" data-confirm-ok="Create Project" data-confirm-icon="briefcase">
                                                    @csrf
                                                    <button type="submit" class="pop-item" role="menuitem">
                                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-briefcase"/></svg>
                                                        <span>Create Project</span>
                                                    </button>
                                                </form>
                                                @endcan
                                            @endif
                                        @endif
                                    </div>
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()->isEngineer() ? 8 : 9 }}" class="empty">No quotations found for these filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $quotations->withQueryString()->links() }}
    </section>
</div>

@include('quotations.partials.preview-modal')
@include('leads.partials.row-tools')

@include('quotations.partials.create-modal')

@if(auth()->user()->isEngineer())
    @include('quotations.partials.delete-modal')
@endif

{{-- Edit Quotation popup: the full builder (?embed=1) in a frame; the list refreshes on close if anything was saved --}}
<div class="modal-wrap" id="quoteEditModal" style="display: none;" onclick="if (event.target === this) closeQuoteEdit()">
    <div class="modal quote-edit" role="dialog" aria-modal="true" aria-labelledby="quoteEditTitle">
        <div class="modal-head">
            <div>
                <h3 id="quoteEditTitle">Edit Quotation</h3>
            </div>
            <div class="quote-edit-actions">
                <a class="btn btn-ghost btn-sm" id="quoteEditFull" href="#" title="Open the quotation on its own page">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-right"/></svg>
                    Open full page
                </a>
                <button class="icon-btn" type="button" onclick="closeQuoteEdit()" aria-label="Close">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                </button>
            </div>
        </div>
        <iframe id="quoteEditFrame" class="quote-edit-frame" title="Edit quotation"></iframe>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Edit Quotation popup (pencil): loads the builder in embed mode; each extra page load inside the frame
    // means an action ran (save, submit, approve…), so the list is refreshed when the popup closes
    var quoteEditLoads = 0;
    function openQuoteEdit(link) {
        quoteEditLoads = 0;
        document.getElementById('quoteEditTitle').textContent = 'Edit Quotation · ' + link.dataset.quoteNumber;
        document.getElementById('quoteEditFull').href = link.dataset.quoteHref || link.href;
        document.getElementById('quoteEditFrame').src = link.dataset.editQuote;
        var m = document.getElementById('quoteEditModal');
        m.style.display = 'flex';
        m.classList.add('open');
    }
    function closeQuoteEdit() {
        var m = document.getElementById('quoteEditModal');
        m.classList.remove('open');
        m.style.display = 'none';
        document.getElementById('quoteEditFrame').src = 'about:blank';
        if (quoteEditLoads > 1) location.reload();
    }
    document.getElementById('quoteEditFrame').addEventListener('load', function () {
        if (this.src && this.src !== 'about:blank' && !this.src.endsWith('about:blank')) quoteEditLoads++;
    });
    document.addEventListener('click', function (e) {
        // Direct click on the edit button in the action column
        var editBtn = e.target.closest('.act.edit[data-edit-quote]');
        if (editBtn) {
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
            e.preventDefault();
            openQuoteEdit(editBtn);
            return;
        }

        // Ignore clicks on other action elements (View, More menu button, menu items, or forms)
        if (e.target.closest('.act.view, .act.builder, .act.download, [data-row-menu], .popover, .row-menu, form')) {
            return;
        }

        // Clicking anywhere on table text/cells in a quotation row
        var row = e.target.closest('tr[data-edit-quote]');
        if (row && typeof openQuoteEdit === 'function') {
            // Ignore text selection
            var selection = window.getSelection ? window.getSelection().toString() : '';
            if (selection && selection.length > 0) return;

            if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;

            e.preventDefault();
            if (typeof closeRowMenu === 'function') closeRowMenu();
            openQuoteEdit(row);
            return;
        }
    });
    document.addEventListener('keydown', function (e) {
        var m = document.getElementById('quoteEditModal');
        if (e.key === 'Escape' && m.style.display !== 'none') closeQuoteEdit();
    });

    function openSendModalFor(id, quoteNo, customer, project, subtotal, vat, total, email, contact) {
        var form = document.getElementById('listSendForm');
        if (form) form.action = '/quotations/' + id + '/send';
        document.getElementById('smQuoteNo').textContent = quoteNo || 'Generated when sent';
        document.getElementById('smQuoteNoWrap').classList.toggle('is-pending', !quoteNo);
        document.getElementById('smCustomer').textContent = customer;
        document.getElementById('smProject').textContent = project;
        document.getElementById('smAmount').textContent = 'AED ' + subtotal;
        document.getElementById('smTax').textContent = 'AED ' + vat;
        document.getElementById('smTotal').textContent = 'AED ' + total;
        document.getElementById('smSendToInput').value = email || '';
        document.getElementById('smMessageInput').value = 'Dear ' + (contact || customer) + ',\n\nPlease Find Attached Our Quotation' + (quoteNo ? ' ' + quoteNo : '') + ' For ' + project + '.';
        var modal = document.getElementById('listSendModal');
        if (modal) modal.style.display = 'grid';
    }
    function closeListSendModal() {
        var modal = document.getElementById('listSendModal');
        if (modal) modal.style.display = 'none';
    }
</script>
@endpush

{{-- Send Quotation Modal for List Screen --}}
<div class="modal-wrap" id="listSendModal" style="display: none;" onclick="if(event.target === this) closeListSendModal()">
    <div class="modal modal-md" role="dialog" aria-modal="true" aria-labelledby="listSendModalTitle" style="max-width: 580px;">
        <div class="modal-head">
            <div>
                <h3 id="listSendModalTitle">Send Quotation</h3>
                <p>Review before sending to the customer</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeListSendModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form id="listSendForm" method="POST" action="">
            @csrf
            <div class="modal-body" style="padding-top: 14px;">
                {{-- Quotation Summary Card --}}
                <div class="send-summary">
                    <div class="ss-head">
                        <span class="ss-ic" aria-hidden="true"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-building"/></svg></span>
                        <div class="ss-who">
                            <small>Customer</small>
                            <strong id="smCustomer"></strong>
                            <span class="ss-project"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-briefcase"/></svg><span id="smProject"></span></span>
                        </div>
                        <span class="ss-qno" id="smQuoteNoWrap" title="Quote Number">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
                            <span id="smQuoteNo"></span>
                        </span>
                    </div>
                    <div class="ss-amounts">
                        <div class="ss-row"><span>Amount</span><b id="smAmount"></b></div>
                        <div class="ss-row"><span>Tax (VAT 5%)</span><b id="smTax"></b></div>
                        <div class="ss-grand">
                            <span>Grand Total<small>Including VAT</small></span>
                            <b id="smTotal"></b>
                        </div>
                    </div>
                </div>

                {{-- Fields: Mode of Share & Output --}}
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <label class="field" style="margin: 0;">
                        <span class="field-label">Mode of Share</span>
                        <span class="select-wrap">
                            <select name="share_mode" required>
                                @foreach(\App\Models\Quotation::SHARE_MODES as $shareMode)
                                    <option value="{{ $shareMode }}" @selected($loop->first)>{{ $shareMode }}</option>
                                @endforeach
                            </select>
                        </span>
                    </label>

                    <label class="field" style="margin: 0;">
                        <span class="field-label">Output</span>
                        <span class="select-wrap">
                            <select name="output_mode">
                                <option value="Total + Tax" selected>Total + Tax</option>
                                <option value="Total without Tax">Total without Tax</option>
                                <option value="Technical (No Pricing)">Technical (No Pricing)</option>
                            </select>
                        </span>
                    </label>
                </div>

                {{-- Send to --}}
                <label class="field" style="margin-bottom: 14px;">
                    <span class="field-label">Send to <small style="color: var(--muted); font-weight: 400;">(optional)</small></span>
                    <input type="email" name="recipient" id="smSendToInput" placeholder="name@company.com">
                </label>

                {{-- Message --}}
                <label class="field" style="margin-bottom: 6px;">
                    <span class="field-label">Message</span>
                    <textarea name="message" id="smMessageInput" rows="4" placeholder="Message to customer..."></textarea>
                </label>

                <p style="font-size: 11.5px; color: var(--muted, #71717A); margin: 0 0 8px 0;">Demo: nothing is sent; the quotation status changes to Sent and the share mode is recorded.</p>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeListSendModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-send"/></svg>
                    Confirm Send
                </button>
            </div>
        </form>
    </div>
</div>

{{-- ?embed=1: shown inside the Quotations list's edit popup (layouts.embed, no sidebar / top bar / tabs bar) --}}
@extends(request()->boolean('embed') ? 'layouts.embed' : 'layouts.app')

@section('title', ($quote ? $quote->displayNumber('Draft Quotation') : 'New Quotation') . ' · Builder')
@section('page_id', 'quote')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <a class="crumb" href="{{ route('quotations.index') }}">Quotations</a>
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">{{ $quote ? $quote->displayNumber() : 'New Draft' }}</span>
@endsection

@section('content')
@php
    $statusTone = $quote?->statusTone() ?? 'gray';
    $statusLabel = match($quote?->status) {
        'pending' => 'Pending Approval',
        'rejected' => 'Revision Req.',
        default => ucfirst($quote?->status ?? 'Draft')
    };
    $isReadOnly = $quote && (in_array($quote->status, ['approved', 'sent', 'awarded'], true) || auth()->user()->cannot('update', $quote));
    $canDirectApprove = auth()->user()?->can('quotes.approve')
        && (! $quote || (in_array($quote->status, ['draft', 'rejected'], true) && auth()->user()->can('approve', $quote)));
    $canApproveAndSend = $canDirectApprove
        && auth()->user()?->can('quotes.send')
        && (auth()->user()->isEstimation() || auth()->user()->isSuperAdmin());
@endphp

<section class="page-head q-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <div class="q-title-row">
            <h1 id="qPageHeadTitle">{{ $quote ? ($quote->quote_number ? 'Quotation ' . $quote->quote_number : 'Draft Quotation') : 'New Quotation' }}</h1>
            @if($quote)
                <span class="pill pill-{{ $statusTone }}"><i></i>{{ $statusLabel }}</span>
            @else
                <span class="pill pill-amber" id="qDraftStatusPill"><i></i>New draft</span>
            @endif
        </div>
    </div>
    <div class="page-actions" style="display: flex; align-items: center; gap: 8px;">
        {{-- 1200px and below: Preview PDF, Clone and Save Draft move into the right-hand drawer this button opens --}}
        <button class="btn btn-ghost icon-only q-actions-toggle" type="button" onclick="openQuoteActionsDrawer()" data-tip="More actions" aria-label="More actions" aria-haspopup="dialog" aria-controls="qActionsDrawer">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
            <span class="q-more-label">More</span>
        </button>
        <div class="q-head-secondary">
            @include('quotations.partials.header-secondary-actions')
        </div>

        {{-- Workflow Buttons based on status & role --}}
        @if(! $quote || in_array($quote->status, ['draft', 'rejected']))
            @if($canApproveAndSend)
                {{-- saves edits, approves immediately, and marks as sent --}}
                <button class="btn btn-primary" type="button" onclick="openSubmitConfirm()">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-send"/></svg>
                    Approve &amp; Send
                </button>
            @elseif($canDirectApprove)
                <button class="btn btn-primary" type="button" onclick="openSubmitConfirm()">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Approve Quotation
                </button>
            @else
                @can('quotes.submit')
                {{-- saves the form first, so edits made since the last save are submitted too --}}
                <button class="btn btn-primary" type="button" onclick="openSubmitConfirm()">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-send"/></svg>
                    Submit for Approval
                </button>
                @endcan
            @endif
        @elseif($quote->status === 'pending')
            @can('approve', $quote)
            <button class="btn btn-ghost" type="button" onclick="openRejectModal()" style="color: #DC2626; border-color: #FCA5A5;">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                Reject
            </button>
            <button class="btn btn-primary" type="button" onclick="openApproveModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                Approve
            </button>
            @endcan
        @elseif($quote->status === 'approved')
            @can('reopen', $quote)
            <button class="btn btn-edit" type="button" onclick="openReopenModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                Edit
            </button>
            @endcan
            @can('quotes.send')
            <button class="btn btn-primary" type="button" onclick="openSendModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-send"/></svg>
                Send Quotation
            </button>
            @endcan
        @elseif($quote->status === 'sent')
            @can('reopen', $quote)
            <button class="btn btn-edit" type="button" onclick="openReopenModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                Edit
            </button>
            @endcan
            @can('quotes.award')
            <button class="btn btn-primary" type="button" onclick="openAwardModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-award"/></svg>
                Mark as Awarded
            </button>
            @endcan
        @elseif($quote->status === 'awarded')
            @if($quote->project)
                <a href="{{ route('projects.show', $quote->project) }}" class="btn btn-primary">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-briefcase"/></svg>
                    Open Project
                </a>
            @else
                @can('projects.create')
                <button class="btn btn-primary" type="button" onclick="openCreateProjectModal()">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-briefcase"/></svg>
                    Create Project
                </button>
                @endcan
            @endif
        @endif
    </div>
</section>

<div class="drawer-wrap q-actions-drawer" id="qActionsDrawer" style="display: none;">
    <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="qActionsDrawerTitle">
        <div class="drawer-head">
            <h3 id="qActionsDrawerTitle">Actions</h3>
            <button class="icon-btn" type="button" data-drawer-close aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div class="drawer-body q-actions-list">
            @include('quotations.partials.header-secondary-actions')
        </div>
    </aside>
</div>

<div class="dash-scroll q-builder-scroll">
    {{-- Open Quotation Workspace Tabs (not in the edit popup; left out entirely while no quotation is open as a tab) --}}
    @if(! request()->boolean('embed') && $openQuotes->isNotEmpty())
    <nav class="qtabs" aria-label="Open quotations">
        <div class="qtabs-list" role="tablist">
            @foreach($openQuotes as $oq)
                @php $isActiveTab = $quote && $quote->id === $oq->id; @endphp
                <div class="qtab {{ $isActiveTab ? 'active' : '' }}">
                    <a class="qtab-main" href="{{ route('quotations.builder', ['id' => $oq->id]) }}" role="tab" aria-selected="{{ $isActiveTab ? 'true' : 'false' }}" @if($isActiveTab) aria-current="page" @endif title="{{ $oq->displayNumber() }} · {{ $oq->lead->company_name }} ({{ ucfirst($oq->status) }})">
                        <span class="qtab-dot st-{{ $oq->status }}"></span>
                        <span class="qtab-text">
                            <strong>{{ $oq->displayNumber() }}</strong>
                            <small>{{ $oq->lead->company_name }}</small>
                        </span>
                    </a>
                    @if($isActiveTab)
                    <form class="qtab-close-form" method="POST" action="{{ route('quotations.close-tab', $oq) }}">
                        @csrf
                        <input type="hidden" name="current" value="{{ $quote->id }}">
                        <button class="qtab-close" type="submit" title="Close tab" aria-label="Close {{ $oq->displayNumber() }}">
                            <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                        </button>
                    </form>
                    @endif
                </div>
            @endforeach
        </div>
    </nav>
    @endif

    {{-- Workflow Status Stepper --}}
    @php
        $st = $quote ? $quote->status : 'draft';
        $order = ['draft' => 1, 'pending' => 2, 'approved' => 3, 'sent' => 4, 'awarded' => 5];
        $curr = $order[$st] ?? 1;
    @endphp
    <section class="card status-bar">
        <ol class="stepper wide" id="qStepper">
            <li class="{{ $curr > 1 ? 'done' : ($curr == 1 ? 'current' : '') }}"><span>1</span><em class="st-label">Draft</em></li>
            <li class="{{ $curr > 2 ? 'done' : ($curr == 2 ? 'current' : '') }}"><span>2</span><em class="st-label">Pending Approval</em></li>
            <li class="{{ $curr > 3 ? 'done' : ($curr == 3 ? 'current' : '') }}"><span>3</span><em class="st-label">Approved</em></li>
            <li class="{{ $curr > 4 ? 'done' : ($curr == 4 ? 'current' : '') }}"><span>4</span><em class="st-label">Sent</em></li>
            <li class="{{ $curr >= 5 ? 'done' : '' }}"><span>5</span><em class="st-label">Awarded</em></li>
        </ol>
        @if($isReadOnly)
        <div class="q-readonly-note" style="display: flex; align-items: center; gap: 10px;">
            <span style="font-size: 12px; color: var(--muted, #64748B); display: inline-flex; align-items: center; gap: 5px;">
                <svg class="ic xs" style="width: 13px; height: 13px;" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-bookmark"/></svg>
                Read-only &mdash; {{ $statusLabel }}
            </span>
        </div>
        @endif
    </section>

    {{-- Notification / Info Banner --}}
    {{-- one banner style: icon tile, title + message, status tag; "live" banners (waiting on someone) pulse until acted on --}}
    @if($quote && $quote->status === 'pending')
        @can('approve', $quote)
            <div class="q-banner q-banner-rose is-live" role="status">
                <span class="q-banner-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-bell"/></svg></span>
                <span class="q-banner-body">
                    <strong>Action needed</strong>
                    <span>This quotation is waiting for your approval.</span>
                </span>
                <span class="q-banner-tag"><i></i>Your approval</span>
            </div>
        @else
            <div class="q-banner q-banner-violet is-live" role="status">
                <span class="q-banner-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-clock"/></svg></span>
                <span class="q-banner-body">
                    <strong>Waiting for approval</strong>
                    <span>Submitted &mdash; waiting for approval from Estimation.</span>
                </span>
                <span class="q-banner-tag"><i></i>Pending</span>
            </div>
        @endcan
    @elseif($quote && $quote->status === 'approved')
        <div class="q-banner q-banner-green" role="status">
            <span class="q-banner-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg></span>
            <span class="q-banner-body">
                <strong>Approved</strong>
                <span>Approved {{ $quote->approvedBy ? 'by ' . $quote->approvedBy->name : '' }}. Ready to be sent to the customer.</span>
            </span>
            <span class="q-banner-tag"><i></i>Ready to send</span>
        </div>
    @elseif($quote && $quote->status === 'draft')
        @php
            $reopenedHist = $quote->histories ? $quote->histories->where('action', 'reopened')->last() : null;
        @endphp
        @if($reopenedHist)
            <div class="q-banner q-banner-blue" role="status">
                <span class="q-banner-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg></span>
                <span class="q-banner-body">
                    <strong>Reopened for changes</strong>
                    <span>{{ $reopenedHist->text }}. Make the changes and submit for approval again.</span>
                </span>
                <span class="q-banner-tag"><i></i>Draft</span>
            </div>
        @endif
    @endif

    @if($quote && $quote->rejection_reason)
        <div class="toast error show" style="position: static; margin-bottom: 14px;">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-alert"/></svg>
            <span>Revision Required: {{ $quote->rejection_reason }}</span>
        </div>
    @endif

    <form id="quoteMainForm" class="{{ $isReadOnly ? 'is-readonly' : '' }}" data-readonly="{{ $isReadOnly ? '1' : '0' }}" method="POST" action="{{ $quote ? route('quotations.update', $quote) : route('quotations.store') }}">
        @csrf
        @if($quote)
            @method('PUT')
        @else
            <input type="hidden" name="lead_id" value="{{ $lead->id }}">
        @endif
        <input type="hidden" name="submit_for_approval" id="submitForApproval" value="0">
        @if($canApproveAndSend)
            <input type="hidden" name="share_mode" id="directSendShareMode" value="">
            <input type="hidden" name="output_mode" id="directSendOutputMode" value="">
            <input type="hidden" name="recipient" id="directSendRecipient" value="">
            <input type="hidden" name="message" id="directSendMessage" value="">
        @endif

        <div class="q-layout">
            <div class="q-main">
                @php
                    // a saved quotation keeps its own values; a new one starts from the lead (Quotation::defaultsForLead)
                    $field = fn (string $name) => old($name, $quote ? $quote->{$name} : ($builderDefaults[$name] ?? null));
                    $currentType = old('quote_type', $quote?->resolvedType() ?? $builderDefaults['quote_type']);
                @endphp

                {{-- Customer & Project Card --}}
                <section class="card">
                    <header class="card-head">
                        <h2>
                            Customer &amp; Project
                        </h2>
                        @if(!$quote && isset($availableLeads) && $availableLeads->count() > 1)
                            <div style="display: flex; align-items: center; gap: 8px; margin-left: auto; margin-right: 12px;">
                                <label style="font-size: 12px; color: var(--muted); font-weight: 500;">Select Lead:</label>
                                <span class="select-wrap mini">
                                    <select onchange="window.location.href='{{ route('quotations.builder') }}?lead=' + this.value">
                                        @foreach($availableLeads as $avl)
                                            <option value="{{ $avl->id }}" {{ $avl->id === $lead->id ? 'selected' : '' }}>
                                                {{ $avl->lead_number }} · {{ $avl->company_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </span>
                            </div>
                        @endif
                    </header>

                    <dl class="kv cols-2" id="qLeadKv">
                        <dt>Quote Number</dt><dd><b id="qLeadQuoteNumber">{{ $quote?->quote_number ?: 'Generated when sent' }}</b></dd>
                        <dt>Lead Number</dt><dd>{{ $lead->lead_number }}</dd>
                        <dt>Customer</dt><dd><strong>{{ $lead->company_name }}</strong></dd>
                        <dt>Contact</dt><dd>{{ $lead->contact_person }} ({{ $lead->phone }})</dd>
                        <dt>Project Subject</dt><dd>{{ $lead->subject }}</dd>
                        <dt>RFQ / PR Number</dt><dd>{{ $lead->rfq_number ?: '—' }}</dd>
                        <dt>Branch</dt><dd>{{ $lead->branch->name }}</dd>
                        <dt>Quote Format</dt><dd><span class="pill pill-primary"><i></i>{{ $lead->branch->quote_format }}</span></dd>
                        <dt>Assigned Engineer</dt><dd>{{ $lead->assignedEngineer?->name ?? 'Unassigned' }}</dd>
                    </dl>

                    <div class="form-grid three q-meta q-cols-2-sm" style="margin-top: 14px; padding-top: 14px; border-top: 1px solid #eee;">
                        <label class="field">
                            <span class="field-label">Quote Date</span>
                            <input type="date" name="quote_date" id="quoteDate" value="{{ old('quote_date', $quote ? $quote->quote_date->format('Y-m-d') : date('Y-m-d')) }}" @readonly($isReadOnly) @if($isReadOnly) aria-disabled="true" tabindex="-1" @endif required>
                        </label>
                        <label class="field">
                            <span class="field-label">Validity</span>
                            <span class="select-wrap">
                                <select name="validity_days" id="validityDays" @if($isReadOnly) aria-disabled="true" tabindex="-1" @endif>
                                    <option value="15" {{ ($quote && $quote->validity_days == 15) ? 'selected' : '' }}>15 days</option>
                                    <option value="30" {{ (!$quote || $quote->validity_days == 30) ? 'selected' : '' }}>30 days</option>
                                    <option value="45" {{ ($quote && $quote->validity_days == 45) ? 'selected' : '' }}>45 days</option>
                                    <option value="60" {{ ($quote && $quote->validity_days == 60) ? 'selected' : '' }}>60 days</option>
                                    <option value="90" {{ ($quote && $quote->validity_days == 90) ? 'selected' : '' }}>90 days</option>
                                </select>
                            </span>
                        </label>
                        <label class="field q-span-full-sm">
                            <span class="field-label">Output Mode</span>
                            <span class="select-wrap">
                                <select name="output_type" id="outputType" @if($isReadOnly) aria-disabled="true" tabindex="-1" @endif>
                                    <option value="tax" {{ (!$quote || $quote->output_type == 'tax') ? 'selected' : '' }}>Quote with Total + Tax (5%)</option>
                                    <option value="notax" {{ ($quote && $quote->output_type == 'notax') ? 'selected' : '' }}>Quote with Total without Tax</option>
                                    <option value="tech" {{ ($quote && $quote->output_type == 'tech') ? 'selected' : '' }}>Technical Quote (No Pricing)</option>
                                </select>
                            </span>
                        </label>
                    </div>

                    {{-- printed in the PDF's CLIENT DETAILS / QUOTE DETAILS boxes and its PROJECT / SUBJECT line --}}
                    <div class="form-grid three q-cols-2-sm" style="margin-top: 14px; padding-top: 14px; border-top: 1px solid #eee;">
                        <label class="field">
                            <span class="field-label">Company Name <small class="muted">(client)</small></span>
                            <input type="text" name="client_company" maxlength="150" value="{{ $field('client_company') }}" placeholder="{{ $lead->company_name }}" @readonly($isReadOnly)>
                        </label>
                        @php
                            $addressOptions = \App\Models\Quotation::CLIENT_ADDRESSES;
                            $rawAddress = trim((string) $field('client_address'));
                            $selectedAddress = collect($addressOptions)->first(
                                fn (string $opt) => strcasecmp($opt, $rawAddress) === 0
                                    || strcasecmp((string) strtok($opt, ','), $rawAddress) === 0
                            );
                            if ($selectedAddress === null) {
                                $isLegacyBranch = $rawAddress === '' || preg_match('/^(head\s*office|branch\s*\d+)/i', $rawAddress);
                                $selectedAddress = ! $quote ? 'Dubai, UAE' : ($isLegacyBranch ? '' : $rawAddress);
                            }
                        @endphp
                        <label class="field">
                            <span class="field-label">Address</span>
                            <span class="select-wrap">
                                <select name="client_address" id="clientAddress" @if($isReadOnly) aria-disabled="true" tabindex="-1" @endif>
                                    <option value="">Select Address</option>
                                    @foreach($addressOptions as $addressOption)
                                        <option value="{{ $addressOption }}" @selected($selectedAddress === $addressOption)>{{ $addressOption }}</option>
                                    @endforeach
                                    @if($selectedAddress !== '' && ! in_array($selectedAddress, $addressOptions, true))
                                        <option value="{{ $selectedAddress }}" selected>{{ $selectedAddress }}</option>
                                    @endif
                                </select>
                            </span>
                        </label>
                        <label class="field">
                            <span class="field-label">PR Number</span>
                            <input type="text" name="pr_number" maxlength="100" value="{{ $field('pr_number') }}" placeholder="N/A" @readonly($isReadOnly)>
                        </label>
                        <label class="field">
                            <span class="field-label">Site Visited By</span>
                            <input type="text" name="site_visited_by" maxlength="120" value="{{ $field('site_visited_by') }}" list="engineerNames" placeholder="Engineer name" @readonly($isReadOnly)>
                        </label>
                        <label class="field span-2-of-3">
                            <span class="field-label" id="projectTitleLabel">{{ $currentType === 'simple' ? 'Subject' : 'Project Name' }}</span>
                            <input type="text" name="project_title" maxlength="255" value="{{ $field('project_title') }}" placeholder="{{ $lead->subject }}" @readonly($isReadOnly)>
                        </label>
                    </div>
                    <datalist id="engineerNames">
                        @foreach($branchEngineers as $eng)
                            <option value="{{ $eng->name }}">
                        @endforeach
                    </datalist>
                </section>

                {{-- Quotation type (PDF layout): kept from the quotation, or the branch's format for a new one; no longer chosen here --}}
                <input type="hidden" name="quote_type" id="quoteType" value="{{ $currentType }}">

                {{-- Line Items Card --}}
                <section class="card q-items-card">
                    <header class="card-head">
                        <h2>
                            Line Items
                        </h2>
                        @unless($isReadOnly)
                        <div class="head-actions">
                            @php
                                // catalog menu: the lead's department in full, then two items from each other trade
                                $catalog = config('quotation_catalog', []);
                                $ownDept = array_key_exists($lead->department, $catalog) ? $lead->department : array_key_first($catalog);
                                $otherTrades = collect($catalog)->except($ownDept)->flatMap(fn ($items) => array_slice($items, 0, 2));
                            @endphp
                            <div class="catalog-wrap">
                                <button class="btn btn-ghost btn-sm" type="button" id="catalogBtn" onclick="toggleCatalogMenu(event)" aria-haspopup="menu" aria-expanded="false" aria-controls="catalogMenu">
                                    Add from catalog
                                </button>
                                <div class="popover catalog-menu" id="catalogMenu" role="menu" hidden>
                                    <div class="pop-head">{{ $lead->departmentLabel() }}</div>
                                    @foreach($catalog[$ownDept] ?? [] as [$desc, $unit])
                                        <button type="button" class="pop-item" role="menuitem" data-catalog-desc="{{ $desc }}" data-catalog-unit="{{ $unit }}">
                                            <span>{{ $desc }}<br><small>{{ $unit }}</small></span>
                                        </button>
                                    @endforeach
                                    @if($otherTrades->isNotEmpty())
                                        <div class="pop-div"></div>
                                        <div class="pop-head">Other trades</div>
                                        @foreach($otherTrades as [$desc, $unit])
                                            <button type="button" class="pop-item" role="menuitem" data-catalog-desc="{{ $desc }}" data-catalog-unit="{{ $unit }}">
                                                <span>{{ $desc }}<br><small>{{ $unit }}</small></span>
                                            </button>
                                        @endforeach
                                    @endif
                                </div>
                            </div>
                            <button class="btn btn-ghost btn-sm" type="button" onclick="addSectionRow('PRELIMINARIES')" title="Add section heading (e.g. PRELIMINARIES)" style="color: #C00000; font-weight: 700; border-color: #F1C9D3; background: #FFF7F8;">
                                Add Section
                            </button>
                            <button class="btn btn-soft btn-sm" type="button" onclick="addLineItemRow()">
                                Add Line Item
                            </button>
                        </div>
                        @endunless
                    </header>

                    <div class="table-wrap page items-wrap">
                        <table class="table items-table" id="itemsTable">
                            <thead>
                                <tr>
                                    <th style="width: 4%;">#</th>
                                    <th style="width: 52%;">Description</th>
                                    <th class="num" style="width: 10%;">Qty</th>
                                    <th style="width: 11%;">Unit</th>
                                    <th class="num th-price" style="width: 13%;">Unit Price<br>(AED)</th>
                                    <th class="num" style="width: 10%;">Total Amount</th>
                                    <th class="ta-c" style="width: 96px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="itemsBody">
                                @php
                                    $existingItems = $quote ? $quote->lineItems : collect();
                                    $itemNumber = 0;
                                @endphp
                                @forelse($existingItems as $i => $item)
                                    @if($item->isSection())
                                        @include('quotations.partials.section-row', ['prefix' => "items[$i]", 'value' => $item->description])
                                        @continue
                                    @endif
                                    @if($item->isSubDesc())
                                        @include('quotations.partials.subdesc-row', ['prefix' => "items[$i]", 'value' => $item->description])
                                        @continue
                                    @endif
                                    @php $itemNumber++; @endphp
                                    @include('quotations.partials.item-row', [
                                        'prefix' => "items[$i]",
                                        'number' => $itemNumber,
                                        'item' => $item,
                                        'rowspan' => 1 + $existingItems->slice($i + 1)->takeWhile(fn ($next) => $next->isSubDesc())->count(),
                                    ])
                                @empty
                                    @include('quotations.partials.item-row', ['prefix' => 'items[0]', 'number' => 1, 'item' => null])
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{-- markup for rows added in the browser (__PREFIX__ is replaced with the row's items[N] prefix) --}}
                    <template id="itemRowTemplate">
                        <table><tbody>@include('quotations.partials.item-row', ['prefix' => '__PREFIX__', 'number' => '', 'item' => null])</tbody></table>
                    </template>
                    <template id="sectionTemplate">
                        <table><tbody>@include('quotations.partials.section-row', ['prefix' => '__PREFIX__', 'value' => ''])</tbody></table>
                    </template>
                    <template id="subdescTemplate">
                        <table><tbody>@include('quotations.partials.subdesc-row', ['prefix' => '__PREFIX__', 'value' => ''])</tbody></table>
                    </template>

                    {{-- enlarged line item photo (click a thumbnail); arrows step through that item's photos --}}
                    <div class="photo-viewer" id="photoViewer" hidden onclick="if (event.target === this) closePhotoViewer()">
                        <button type="button" class="pv-btn pv-close" onclick="closePhotoViewer()" aria-label="Close">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                        </button>
                        <button type="button" class="pv-btn pv-prev" onclick="stepPhotoViewer(-1)" aria-label="Previous photo">
                            <svg class="ic flip" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
                        </button>
                        <img id="photoViewerImg" alt="Line item photo">
                        <button type="button" class="pv-btn pv-next" onclick="stepPhotoViewer(1)" aria-label="Next photo">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
                        </button>
                        <span class="pv-count" id="photoViewerCount"></span>
                    </div>

                    {{-- unit suggestions; any other unit can still be typed --}}
                    <datalist id="sectionSuggestions">
                        <option value="PRELIMINARIES">
                        <option value="SCOPE OF WORK">
                        <option value="ADDITIONAL WORK">
                        <option value="OPTIONAL ITEMS">
                        <option value="DEMOLITION & SITE PREPARATION">
                        <option value="CIVIL & MASONRY WORKS">
                        <option value="MEP WORKS (MECHANICAL, ELECTRICAL & PLUMBING)">
                        <option value="HVAC & AIR CONDITIONING">
                        <option value="CEILING & GYPSUM PARTITIONS">
                        <option value="JOINERY & CARPENTRY">
                        <option value="FLOORING & WALL FINISHES">
                        <option value="GLASS & ALUMINIUM WORKS">
                        <option value="PAINTING & DECORATIVE FINISHES">
                        <option value="FIRE FIGHTING & FIRE ALARM">
                        <option value="TESTING, COMMISSIONING & HANDOVER">
                    </datalist>
                </section>

                {{-- Descriptions Card --}}
                <section class="card">
                    <div class="form-grid">
                        @php
                            $deptKey = $lead->department ?? 'construction';
                            $stdScopes = [
                                'construction' => "1. Mobilization, site preparation, and statutory safety approvals.\n2. Execution of civil and structural concrete works as per approved drawings.\n3. Blockwork, thermal insulation, and cement plaster finishes.\n4. MEP first-fix piping, conduits, and service sleeve coordination.\n5. Testing, compressive cube curing, quality audits, and handover.",
                                'interior' => "1. Detailed dimensional site survey, layout setting-out, and material approvals.\n2. Supply and installation of gypsum partition walls and acoustic ceiling systems.\n3. Premium architectural floor/wall finishes and custom joinery fabrication.\n4. MEP second-fix, recessed LED lighting fixtures, and HVAC diffuser alignment.\n5. Snagging inspection, comprehensive deep cleaning, and project handover.",
                                'renovation' => "1. Protection of existing structures, isolation of utilities, and controlled demolition.\n2. Surface remediation, concrete repairs, and substrate preparation.\n3. Installation of specified architectural finishes, cabinetry, and fixtures.\n4. Modernization and pressure testing of MEP distribution networks.\n5. Safe debris removal to approved municipal sites and final commissioning.",
                                'mep' => "1. Shop drawing review, engineering submittals, and civil defense compliance.\n2. Supply, installation, and pressure testing of HVAC ductwork and refrigerant piping.\n3. Electrical cable containment, distribution boards, wiring, and earthing.\n4. Hot/cold water plumbing networks and gravity drainage system installation.\n5. System balancing, electrical megger testing, hydro-testing, and O&M handover.",
                            ];
                            $deptScope = $stdScopes[$deptKey] ?? $stdScopes['construction'];
                        @endphp
                        <div class="field full">
                            @php
                                $catalog = $catalog ?? config('quotation_catalog', []);
                                $ownDept = $ownDept ?? (array_key_exists($lead->department, $catalog) ? $lead->department : array_key_first($catalog));
                                $otherTrades = $otherTrades ?? collect($catalog)->except($ownDept)->flatMap(fn ($items) => array_slice($items, 0, 2));
                            @endphp
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <label for="technicalDescriptionInput" class="field-label" style="margin-bottom: 0;">Technical Description &amp; Scope of Work</label>
                                @unless($isReadOnly)
                                <div class="catalog-wrap">
                                    <button class="btn btn-ghost btn-sm" type="button" id="techCatalogBtn" onclick="toggleTechCatalogMenu(event)" aria-haspopup="menu" aria-expanded="false" aria-controls="techCatalogMenu">
                                        Add from catalog
                                    </button>
                                    <div class="popover catalog-menu" id="techCatalogMenu" role="menu" hidden>
                                        <div class="pop-head">Standard Scopes ({{ $lead->departmentLabel() }})</div>
                                        <button type="button" class="pop-item" role="menuitem" data-tech-catalog="{{ $deptScope }}">
                                            <span><strong>Complete Scope &amp; Method Statement</strong><br><small>5-point execution strategy</small></span>
                                        </button>
                                        <div class="pop-div"></div>
                                        <div class="pop-head">{{ $lead->departmentLabel() }} Items</div>
                                        @foreach($catalog[$ownDept] ?? [] as [$desc, $unit])
                                            <button type="button" class="pop-item" role="menuitem" data-tech-catalog="Supply and execution of {{ strtolower($desc) }} as per specifications.">
                                                <span>{{ $desc }}<br><small>{{ $unit }}</small></span>
                                            </button>
                                        @endforeach
                                        @if($otherTrades->isNotEmpty())
                                            <div class="pop-div"></div>
                                            <div class="pop-head">Other trades</div>
                                            @foreach($otherTrades as [$desc, $unit])
                                                <button type="button" class="pop-item" role="menuitem" data-tech-catalog="Supply and execution of {{ strtolower($desc) }} as per specifications.">
                                                    <span>{{ $desc }}<br><small>{{ $unit }}</small></span>
                                                </button>
                                            @endforeach
                                        @endif
                                    </div>
                                </div>
                                @endunless
                            </div>
                            <textarea id="technicalDescriptionInput" name="technical_description" rows="3" maxlength="5000" placeholder="Method statement, execution timeline, materials grade..." @readonly($isReadOnly)>{{ old('technical_description', $quote?->technical_description) }}</textarea>
                        </div>
                        @include('quotations.partials.clause-field', [
                            'kind' => 'terms',
                            'name' => 'terms_conditions',
                            'label' => 'Terms & Conditions',
                            'value' => old('terms_conditions', $quote ? $quote->terms_conditions : $builderDefaults['terms_conditions']),
                            'placeholder' => 'One condition per line: permits, site facilities, validity, retention, commencement, completion...',
                            'standardSet' => \App\Models\Quotation::DEFAULT_TERMS,
                            'standardLabel' => 'Standard Terms & Conditions',
                            'standardHint' => 'Permits, site facilities, 30-day validity, commencement and completion',
                            'catalog' => [
                                'Permits & Site' => [
                                    'All Permits & Approvals mentioned will be taken by Rich Mount & all others should be arranged by the Client.',
                                    'Electricity, Storage & Water source to be provided by Client.',
                                    'Client to provide free access to the site during working hours.',
                                    'Authority approvals, permits and NOC fees are excluded unless stated.',
                                ],
                                'Validity & Price' => [
                                    'Quotation validity up to 30 days.',
                                    'The price mentioned in the proposal is for the whole project. Price may vary in case of part work.',
                                    'No Retention to be withheld. All items remain the property of Rich Mount until paid in full.',
                                    'Any work outside the quoted scope will be charged as a variation.',
                                ],
                                'Schedule' => [
                                    'Commencement: Work starts immediately after getting the confirmation.',
                                    'Project Completion Period: Immediately after all approvals and permits.',
                                    'Project Completion Period: To be discussed.',
                                ],
                                'Warranty' => [
                                    'Warranty: 1 Year Workmanship & Material Warranty.',
                                    'Warranty does not cover misuse, accidental damage or normal wear and tear.',
                                ],
                            ],
                        ])
                        @include('quotations.partials.clause-field', [
                            'kind' => 'payment',
                            'name' => 'payment_terms',
                            'label' => 'Payment Terms',
                            'value' => old('payment_terms', $quote ? $quote->payment_terms : $builderDefaults['payment_terms']),
                            'placeholder' => 'One payment term per line, e.g. 50% Advance against security cheque and balance after completion of work.',
                            'standardSet' => \App\Models\Quotation::DEFAULT_PAYMENT_TERMS,
                            'standardLabel' => 'Standard Payment Terms',
                            'standardHint' => '50% advance, balance after completion, VAT and payee',
                            'catalog' => [
                                'Payment arrangement' => [
                                    '100% Advance before starting the work.',
                                    '50% Advance against security cheque and balance after completion of work.',
                                    '50% Advance and balance after completion of work.',
                                    '30 Days after completion of work.',
                                    '50% Advance, 40% progressive against delivery and installation, 10% upon handover.',
                                ],
                                'Invoicing' => [
                                    'All invoices will be charged 5% VAT as per UAE law.',
                                    'Payment Cheque or Bank Payee to: RICH MOUNT CONTRACTING & INTERIORS L.L.C.',
                                ],
                            ],
                        ])
                        <label class="field full">
                            <span class="field-label">Internal Notes (Not printed on client quotation)</span>
                            <textarea name="internal_notes" rows="2" maxlength="2000" placeholder="Cost margin notes, sub-contractor pricing..." @readonly($isReadOnly)>{{ old('internal_notes', $quote?->internal_notes) }}</textarea>
                        </label>
                    </div>
                </section>

                {{-- Point of Contact: printed at the end of the PDF; saved contacts are shared company-wide --}}
                <section class="card" id="pocCard">
                    <header class="card-head">
                        <h2>
                            Point of Contact
                        </h2>
                        @unless($isReadOnly)
                        <div class="head-actions">
                            <span class="select-wrap mini">
                                <select id="pocSaved" aria-label="Use a saved contact" onchange="usePocContact(this.value)">
                                    <option value="">Saved contacts…</option>
                                </select>
                            </span>
                            <button class="btn btn-ghost btn-sm" type="button" onclick="savePocContact()">
                                Save contact
                            </button>
                            <button class="btn btn-ghost btn-sm" type="button" id="pocDeleteBtn" onclick="deletePocContact()" hidden title="Delete the selected saved contact">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                                Delete
                            </button>
                        </div>
                        @endunless
                    </header>
                    <div class="form-grid three">
                        <label class="field">
                            <span class="field-label">Engineer Name</span>
                            <input type="text" name="poc_name" id="pocName" maxlength="120" value="{{ $field('poc_name') }}" list="engineerNames" @readonly($isReadOnly)>
                        </label>
                        <label class="field">
                            <span class="field-label">Position</span>
                            <input type="text" name="poc_position" id="pocPosition" maxlength="120" value="{{ $field('poc_position') }}" placeholder="Project Engineer" @readonly($isReadOnly)>
                        </label>
                        <label class="field">
                            <span class="field-label">Contact Number</span>
                            <input type="text" name="poc_phone" id="pocPhone" maxlength="40" value="{{ $field('poc_phone') }}" placeholder="+971 …" @readonly($isReadOnly)>
                        </label>
                    </div>
                </section>

                {{-- Attachments Card: files upload right away (quotations.attachment); the hidden fields below are the
                     full current list, which Save / autosave make the quotation match (QuotationService::syncAttachments) --}}
                <section class="card" id="quoteAttachments">
                    <header class="card-head">
                        <h2>
                            Attachments
                        </h2>
                    </header>
                    <input type="hidden" name="attachments_sync" value="1">
                    @unless($isReadOnly)
                    <div class="field">
                        <span class="field-label">Add files</span>
                        <input type="file" id="attachmentInput" multiple aria-label="Add files">
                    </div>
                    @endunless
                    @php $existingAttachments = $quote ? $quote->attachments : collect(); @endphp
                    <ul class="fd-list att-list" id="attachmentList">
                        @foreach($existingAttachments as $att)
                            <li>
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
                                <span><a href="{{ asset('storage/' . $att->file_path) }}" target="_blank" rel="noopener" data-attachment-window title="View {{ $att->file_name }}">{{ $att->file_name }}</a></span>
                                <small>{{ $att->file_size >= 1048576 ? number_format($att->file_size / 1048576, 1) . ' MB' : max(1, round($att->file_size / 1024)) . ' KB' }}</small>
                                <a class="fd-view" href="{{ asset('storage/' . $att->file_path) }}" target="_blank" rel="noopener" data-attachment-window title="View" aria-label="View {{ $att->file_name }}">
                                    <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                </a>
                                @unless($isReadOnly)
                                <button type="button" class="att-remove" data-att-remove title="Remove attachment" aria-label="Remove {{ $att->file_name }}">
                                    <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                                </button>
                                @endunless
                                <input type="hidden" name="attachments[{{ $att->id }}][path]" value="{{ $att->file_path }}">
                                <input type="hidden" name="attachments[{{ $att->id }}][name]" value="{{ $att->file_name }}">
                                <input type="hidden" name="attachments[{{ $att->id }}][size]" value="{{ $att->file_size }}">
                            </li>
                        @endforeach
                    </ul>
                    <p class="att-empty" id="attachmentEmpty" @if($existingAttachments->isNotEmpty()) hidden @endif>No attachments</p>
                </section>
            </div>

            {{-- Summary Sidebar --}}
            <aside class="q-side">
                <section class="card q-summary">
                    <header class="card-head">
                        <h2>
                            Summary
                        </h2>
                    </header>

                    {{-- Subtotal, then discount and VAT each in their own box (control + resulting amount), then the Grand Total block --}}
                    <div id="qTotals">
                        <div class="sum-row">
                            <span>Subtotal</span>
                            <b id="sumSubtotal">AED {{ number_format($quote ? $quote->subtotal : 0, 2) }}</b>
                        </div>

                        <div class="sum-group">
                            <div class="sum-row disc">
                                <span>Discount</span>
                                <span class="disc-ctl">
                                    <input type="number" name="discount_value" id="discountValue" min="0" step="0.01" placeholder="0" value="{{ $quote && (float) $quote->discount_value > 0 ? (float) $quote->discount_value : '' }}" oninput="calcTotals()" aria-label="Discount" @readonly($isReadOnly)>
                                    <span class="select-wrap mini">
                                        <select name="discount_type" id="discountType" onchange="calcTotals()" aria-label="Discount type" @if($isReadOnly) aria-disabled="true" tabindex="-1" @endif>
                                            <option value="amt" {{ (!$quote || $quote->discount_type == 'amt') ? 'selected' : '' }}>AED</option>
                                            <option value="pct" {{ ($quote && $quote->discount_type == 'pct') ? 'selected' : '' }}>%</option>
                                        </select>
                                    </span>
                                </span>
                            </div>
                            <div class="sum-row sub">
                                <span>Less discount</span>
                                <span class="sum-neg" id="sumDiscount">AED {{ number_format($quote ? $quote->discount_amount : 0, 2) }}</span>
                            </div>
                        </div>

                        <div class="sum-row sum-strong">
                            <span>Taxable amount</span>
                            <b id="sumTaxable">AED {{ number_format($quote ? $quote->taxable_amount : 0, 2) }}</b>
                        </div>

                        <div class="sum-group">
                            <div class="sum-row">
                                <span>VAT Rate</span>
                                @php $vatPercent = round(((float) old('vat_rate', $quote ? $quote->vat_rate : 0.05)) * 100, 2); @endphp
                                {{-- the form sends the fraction (0.05); the visible box is in percent --}}
                                <span class="vat-input">
                                    <input type="number" id="vatPercent" min="0" max="100" step="0.01" value="{{ $vatPercent + 0 }}" oninput="syncVatRate(); calcTotals()" aria-label="VAT rate in percent" @readonly($isReadOnly)>
                                    <span>%</span>
                                </span>
                                <input type="hidden" name="vat_rate" id="taxRate" value="{{ $vatPercent / 100 }}">
                            </div>
                            <div class="sum-row sub">
                                <span>VAT amount</span>
                                <span class="sum-pos" id="sumVat">AED {{ number_format($quote ? $quote->vat_amount : 0, 2) }}</span>
                            </div>
                        </div>

                        <div class="sum-grand">
                            <span class="sum-grand-label">
                                Grand Total
                                <small>Including VAT</small>
                            </span>
                            <b id="sumGrandTotal">AED {{ number_format($quote ? $quote->grand_total : 0, 2) }}</b>
                        </div>
                    </div>
                </section>

                @if($quote)
                <section class="card">
                    <header class="card-head">
                        <h2>
                            Quotation History
                        </h2>
                    </header>
                    <ul class="events lead-events" id="qHistoryList" style="max-height: 280px; overflow-y: auto;">
                        @forelse($quote->histories as $hist)
                            @include('partials.timeline-entry', ['user' => $hist->user, 'at' => $hist->created_at, 'text' => $hist->text])
                        @empty
                            <li class="empty-state">No revision history yet.</li>
                        @endforelse
                    </ul>
                </section>
                @endif
            </aside>
        </div>
    </form>
</div>

{{-- Finalize confirmation (new quotation or draft): approve & send for Estimation/Super Admin, approve for other approvers, submit for approval otherwise --}}
@if(!$quote || in_array($quote->status, ['draft', 'rejected']))
<div class="modal-wrap" id="submitConfirmModal" style="display: none;" onclick="if (event.target === this) closeSubmitConfirm()">
    <div class="modal {{ $canApproveAndSend ? 'modal-md' : 'modal-sm' }}" role="dialog" aria-modal="true" aria-labelledby="submitConfirmTitle" @if($canApproveAndSend) style="max-width: 600px;" @endif>
        <div class="modal-head">
            <div>
                <h3 id="submitConfirmTitle">
                    @if($canApproveAndSend)
                        Approve &amp; Send quotation?
                    @elseif($canDirectApprove)
                        Approve quotation?
                    @else
                        Submit for approval?
                    @endif
                </h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeSubmitConfirm()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <p class="confirm-text">
                <b>{{ $quote ? $quote->displayNumber('Draft quotation') : 'New quotation' }}</b> &middot; <span style="text-transform: capitalize;">{{ $lead->company_name }}</span><br>
                Grand total <b id="submitConfirmTotal">AED 0.00</b> (incl. VAT <span id="submitConfirmVat">AED 0.00</span>).
                @if($canApproveAndSend)
                    This approves the quotation, generates its quote number, and marks it as Sent to the customer.
                @elseif($canDirectApprove)
                    Once approved the quotation can be sent to the customer.
                @else
                    The approver is notified and the quotation becomes read-only until it is approved or returned.
                @endif
            </p>

            @if($canApproveAndSend)
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 14px; margin-bottom: 14px;">
                    <label class="field" style="margin: 0;">
                        <span class="field-label">Mode of Share</span>
                        <span class="select-wrap">
                            <select id="modalSendShareMode">
                                @foreach(\App\Models\Quotation::SHARE_MODES as $shareMode)
                                    <option value="{{ $shareMode }}" @selected($loop->first)>{{ $shareMode }}</option>
                                @endforeach
                            </select>
                        </span>
                    </label>
                    <label class="field" style="margin: 0;">
                        <span class="field-label">Output</span>
                        <span class="select-wrap">
                            <select id="modalSendOutputMode">
                                <option value="Total + Tax" selected>Total + Tax</option>
                                <option value="Total without Tax">Total without Tax</option>
                                <option value="Technical (No Pricing)">Technical (No Pricing)</option>
                            </select>
                        </span>
                    </label>
                </div>

                <label class="field" style="margin-bottom: 14px;">
                    <span class="field-label">Send to <small style="color: var(--muted); font-weight: 400;">(optional)</small></span>
                    <input type="email" id="modalSendRecipient" value="{{ $lead->email ?? '' }}" placeholder="name@company.com">
                </label>

                <label class="field" style="margin-bottom: 4px;">
                    <span class="field-label">Message</span>
                    <textarea id="modalSendMessage" rows="3" placeholder="Message to customer...">Dear {{ $lead->contact_person ?: ($lead->customer_name ?: $lead->company_name) }},

Please Find Attached Our Quotation For {{ $lead->subject }}.</textarea>
                </label>
            @endif
        </div>
        <div class="modal-foot">
            <button class="btn btn-ghost" type="button" onclick="closeSubmitConfirm()">Cancel</button>
            <button class="btn btn-primary" type="button" onclick="submitQuoteForm(true, this)">
                @if($canApproveAndSend)
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-send"/></svg>
                    Approve &amp; Send
                @elseif($canDirectApprove)
                    Approve Quotation
                @else
                    Submit for Approval
                @endif
            </button>
        </div>
    </div>
</div>
@endif

{{-- Reject Reason Modal --}}
@if($quote && $quote->status === 'pending')
<div class="modal-wrap" id="rejectModal" style="display: none;" onclick="if(event.target === this) closeRejectModal()">
    <div class="modal modal-md reject-modal" role="dialog" aria-modal="true" aria-labelledby="rejectModalTitle">
        <div class="modal-head">
            <h3 id="rejectModalTitle">Return {{ $quote->displayNumber('draft quotation') }} for revision?</h3>
            <button class="icon-btn" type="button" onclick="closeRejectModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form method="POST" action="{{ route('quotations.reject', $quote) }}">
            @csrf
            <div class="modal-body">
                <label class="field reject-reason">
                    <span class="field-label">Reason</span>
                    <textarea id="rejectReason" name="reason" rows="4" required placeholder="Add a note explaining what needs to be revised..."></textarea>
                </label>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeRejectModal()">Cancel</button>
                <button class="btn btn-danger" type="submit">Request Revision</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Approve Quotation Confirmation Modal --}}
@if($quote && $quote->status === 'pending')
<div class="modal-wrap" id="approveModal" style="display: none;" onclick="if(event.target === this) closeApproveModal()">
    <div class="modal modal-sm approve-modal" role="dialog" aria-modal="true" aria-labelledby="approveModalTitle">
        <div class="modal-head">
            <h3 id="approveModalTitle">Approve {{ $quote->displayNumber('draft quotation') }}?</h3>
            <button class="icon-btn" type="button" onclick="closeApproveModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <p class="confirm-text">
                Grand total <b>AED {{ number_format($quote->grand_total, 2) }}</b> for {{ $lead->company_name }}.
                Once approved the quotation can be sent to the customer.
            </p>
        </div>
        <form id="approveQuoteForm" action="{{ route('quotations.approve', $quote) }}" method="POST" onsubmit="return submitApproveForm(event, this)">
            @csrf
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeApproveModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">Approve</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Mark Quotation as Awarded Confirmation Modal --}}
@if($quote && $quote->status === 'sent')
<div class="modal-wrap" id="awardModal" style="display: none;" onclick="if(event.target === this) closeAwardModal()">
    <div class="modal modal-sm award-modal" role="dialog" aria-modal="true" aria-labelledby="awardModalTitle">
        <div class="modal-head">
            <h3 id="awardModalTitle">Mark quotation as awarded?</h3>
            <button class="icon-btn" type="button" onclick="closeAwardModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div class="modal-body">
            <p class="confirm-text">
                Are you sure you want to mark Quote <b>{{ $quote->quote_number ? '#' . $quote->quote_number : 'Draft' }}</b>
                (AED {{ number_format($quote->grand_total, 2) }}) as Awarded?
                Project creation becomes available.
            </p>
        </div>
        <form action="{{ route('quotations.award', $quote) }}" method="POST">
            @csrf
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeAwardModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">Mark as Awarded</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- Create Project from Awarded Quotation --}}
@if($quote && $quote->status === 'awarded' && !$quote->project)
    @can('projects.create')
    <div class="modal-wrap" id="createProjectModal" style="display: none;" onclick="if(event.target === this) closeCreateProjectModal()">
        <div class="modal modal-xl create-project-modal" role="dialog" aria-modal="true" aria-labelledby="createProjectModalTitle">
            <div class="modal-head">
                <div>
                    <h3 id="createProjectModalTitle">Create Project</h3>
                    <p>Details are taken from the awarded quotation. Add the PO now or later.</p>
                </div>
                <button class="icon-btn" type="button" onclick="closeCreateProjectModal()" aria-label="Close">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                </button>
            </div>

            <form action="{{ route('projects.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="quotation_id" value="{{ $quote->id }}">
                <input type="hidden" name="lead_id" value="{{ $lead->id }}">
                <input type="hidden" name="branch_id" value="{{ $quote->branch_id }}">
                <input type="hidden" name="client_name" value="{{ $lead->company_name }}">
                <input type="hidden" name="contract_value" value="{{ $quote->subtotal }}">
                <input type="hidden" name="start_date" value="{{ now()->toDateString() }}">

                <div class="modal-body create-project-body">
                    @if($errors->hasAny(['name', 'branch_id', 'lead_id', 'quotation_id', 'engineer_id', 'contract_value', 'work_authorization', 'client_po_number', 'client_po_date', 'client_po_amount', 'po_file', 'project_documents', 'description']))
                        <div class="create-project-errors" role="alert">
                            @foreach(['name', 'branch_id', 'lead_id', 'quotation_id', 'engineer_id', 'contract_value', 'work_authorization', 'client_po_number', 'client_po_date', 'client_po_amount', 'po_file', 'project_documents', 'description'] as $projectField)
                                @foreach($errors->get($projectField) as $error)
                                    <div>{{ $error }}</div>
                                @endforeach
                                @foreach($errors->get($projectField.'.*') as $error)
                                    <div>{{ $error }}</div>
                                @endforeach
                            @endforeach
                        </div>
                    @endif

                    {{-- the awarded quotation this project comes from, in one strip --}}
                    <div class="cp-quote" aria-label="Awarded quotation">
                        <div><span>Quotation</span><strong>{{ $quote->displayNumber() }}</strong></div>
                        <div><span>Customer</span><strong>{{ $lead->company_name }}</strong></div>
                        <div><span>Branch</span><strong>{{ $quote->branch->name }}</strong></div>
                        <div class="cp-quote-amount"><span>Amount (excl. VAT)</span><strong>AED {{ number_format($quote->subtotal, 2) }}</strong></div>
                    </div>

                    <fieldset class="cp-section">
                        <legend>Project</legend>
                        <div class="create-project-grid">
                            <label class="field">
                                <span class="field-label req">Project Name</span>
                                <input name="name" type="text" required maxlength="200" value="{{ old('name', $lead->subject) }}">
                            </label>
                            <label class="field">
                                <span class="field-label">Assigned Engineer</span>
                                <select name="engineer_id">
                                    <option value="">Select engineer</option>
                                    @foreach($branchEngineers as $engineer)
                                        <option value="{{ $engineer->id }}" @selected(old('engineer_id', $lead->assigned_engineer_id) == $engineer->id)>{{ $engineer->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field">
                                <span class="field-label">RFQ / PR Number <small class="create-project-hint">(from the lead)</small></span>
                                <input type="text" value="{{ $lead->rfq_number ?: 'Not provided' }}" readonly>
                            </label>
                            <label class="field create-project-work-authorization">
                                <span class="field-label">Work Authorization</span>
                                {{-- "Purchase Order received" makes the four PO fields below mandatory (StoreProjectRequest) --}}
                                <select id="projectAuthorizationStatus" name="work_authorization" aria-label="Work Authorization" onchange="syncPoRequirement()">
                                    <option value="po_received" @selected(old('work_authorization') === 'po_received')>Purchase Order received</option>
                                    <option value="email_approved" @selected(old('work_authorization') === 'email_approved')>Approved by email — PO to follow</option>
                                    <option value="po_pending" @selected(old('work_authorization', 'po_pending') === 'po_pending')>Not received yet (PO Pending)</option>
                                </select>
                            </label>
                        </div>
                    </fieldset>

                    <fieldset class="cp-section">
                        <legend>Purchase Order</legend>
                        <div class="create-project-grid cp-po-grid">
                            <label class="field">
                                <span class="field-label" data-po-label>PO Number</span>
                                <input id="projectPoNumber" name="client_po_number" type="text" maxlength="100" value="{{ old('client_po_number') }}" placeholder="Optional — e.g. PO-2026-4471" data-po-field>
                            </label>
                            <label class="field">
                                <span class="field-label" data-po-label>PO Date</span>
                                <input id="projectPoDate" name="client_po_date" type="date" value="{{ old('client_po_date', now()->toDateString()) }}" data-po-field>
                            </label>
                            <label class="field">
                                <span class="field-label" data-po-label>PO Value (AED)</span>
                                <input id="projectPoValue" name="client_po_amount" type="number" step="0.01" min="0" value="{{ old('client_po_amount', $quote->subtotal) }}" data-po-field>
                            </label>
                        </div>
                        <label class="field">
                            <span class="field-label" data-po-label>PO Document</span>
                            <input id="projectPoFile" name="po_file" type="file" accept=".pdf,.jpg,.jpeg,.png" data-po-field>
                        </label>
                    </fieldset>

                    <fieldset class="cp-section">
                        <legend>Documents &amp; Notes</legend>
                        <div class="cp-stack">
                            <label class="field">
                                <span class="field-label">Project Documents</span>
                                <input name="project_documents[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.dwg,.xls,.xlsx,.doc,.docx">
                            </label>
                            <label class="field">
                                <span class="field-label">Project Description</span>
                                <textarea name="description" rows="3" maxlength="2000" placeholder="Scope, site address, key milestones...">{{ old('description', $quote->technical_description) }}</textarea>
                            </label>
                        </div>
                    </fieldset>
                </div>

                <div class="modal-foot">
                    <button class="btn btn-ghost" type="button" onclick="closeCreateProjectModal()">Cancel</button>
                    <button class="btn btn-primary" type="submit">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-briefcase"/></svg>
                        Create Project
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcan
@endif

{{-- Send Quotation Modal --}}
@if($quote && $quote->status === 'approved')
<div class="modal-wrap" id="sendModal" style="display: none;" onclick="if(event.target === this) closeSendModal()">
    <div class="modal modal-md" role="dialog" aria-modal="true" aria-labelledby="sendModalTitle" style="max-width: 620px;">
        <div class="modal-head">
            <div>
                <h3 id="sendModalTitle">Send Quotation</h3>
                <p>Review before sending to the customer</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeSendModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form method="POST" action="{{ route('quotations.send', $quote) }}">
            @csrf
            <div class="modal-body" style="padding-top: 14px;">
                {{-- Quotation Summary Card --}}
                <div style="background: #FAFAFA; border: 1px solid #EDEDED; border-radius: 10px; padding: 16px; margin-bottom: 18px;">
                    <div style="display: grid; grid-template-columns: 130px 1fr; row-gap: 12px; column-gap: 16px; font-size: 13px;">
                        <span style="color: var(--muted, #6c757d);">Customer</span>
                        <span style="font-weight: 600; color: #111;">{{ $lead->company_name }}</span>

                        <span style="color: var(--muted, #6c757d);">Project</span>
                        <span style="font-weight: 600; color: #111;">{{ $lead->subject }}</span>

                        <span style="color: var(--muted, #6c757d);">Quote Number</span>
                        <span style="font-weight: 600; color: #111;">{{ $quote->quote_number ?: 'Generated when sent' }}</span>

                        <span style="color: var(--muted, #6c757d);">Amount</span>
                        <span style="font-weight: 600; color: #111;">AED {{ number_format($quote->subtotal, 2) }}</span>

                        <span style="color: var(--muted, #6c757d);">Tax (VAT 5%)</span>
                        <span style="font-weight: 600; color: #111;">AED {{ number_format($quote->vat_amount, 2) }}</span>

                        <span style="color: var(--muted, #6c757d);">Grand Total</span>
                        <span style="font-weight: 700; color: #111;">AED {{ number_format($quote->grand_total, 2) }}</span>
                    </div>
                </div>

                {{-- Fields: Mode of Share & Output --}}
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
                    <label class="field" style="margin: 0;">
                        <span class="field-label">Mode of Share</span>
                        <span class="select-wrap">
                            <select name="share_mode" id="shareModeSelect" required>
                                @foreach(\App\Models\Quotation::SHARE_MODES as $shareMode)
                                    <option value="{{ $shareMode }}" @selected($loop->first)>{{ $shareMode }}</option>
                                @endforeach
                            </select>
                        </span>
                    </label>

                    <label class="field" style="margin: 0;">
                        <span class="field-label">Output</span>
                        <span class="select-wrap">
                            <select name="output_mode" id="outputModeSelect">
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
                    <input type="email" name="recipient" id="sendToInput" value="{{ $lead->email ?? '' }}" placeholder="name@company.com">
                </label>

                {{-- Message --}}
                <label class="field" style="margin-bottom: 6px;">
                    <span class="field-label">Message</span>
                    <textarea name="message" id="sendMessageInput" rows="4" placeholder="Message to customer...">Dear {{ $lead->contact_person ?: ($lead->customer_name ?: $lead->company_name) }},

Please Find Attached Our Quotation{{ $quote->quote_number ? ' ' . $quote->quote_number : '' }} For {{ $lead->subject }}.</textarea>
                </label>

                <p style="font-size: 11.5px; color: var(--muted, #71717A); margin: 0 0 8px 0;">Demo: nothing is sent; the quotation status changes to Sent and the share mode is recorded.</p>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeSendModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-send"/></svg>
                    Confirm Send
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@if($quote && auth()->user()->can('reopen', $quote))
{{-- Reopen / Edit Quotation Modal matching prototype --}}
<div class="modal-wrap" id="reopenModal" style="display: none;" onclick="if(event.target === this) closeReopenModal()">
    <div class="modal modal-md reopen-modal" role="dialog" aria-modal="true" aria-labelledby="reopenModalTitle">
        <div class="modal-head">
            <div>
                <h3 id="reopenModalTitle">Edit {{ $quote->displayNumber('draft quotation') }}?</h3>
                <p>
                    @if($quote->status === 'sent' && $quote->quote_number)
                        @php
                            $rev = 1;
                            if (preg_match('/^R(\d+)-(.*)$/i', $quote->quote_number, $m)) {
                                $rev = ((int) $m[1]) + 1;
                                $base = $m[2];
                            } elseif (preg_match('/^(.*?)[_-]R(\d+)$/i', $quote->quote_number, $m)) {
                                $rev = ((int) $m[2]) + 1;
                                $base = $m[1];
                            } else {
                                $base = $quote->quote_number;
                                $rev = 1;
                            }
                            $nextRevisionNumber = "R{$rev}-{$base}";
                        @endphp
                        Revision after sending: the quotation becomes <strong>{{ $nextRevisionNumber }}</strong>, dated today, and moves back to Draft. Submit it for approval again, then send the revised quotation.
                    @else
                        The quotation moves back to Draft. After editing, submit it for approval again.
                    @endif
                </p>
            </div>
            <button class="icon-btn" type="button" onclick="closeReopenModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form id="reopenForm" method="POST" action="{{ route('quotations.reopen', $quote) }}" enctype="multipart/form-data">
            @csrf
            @if(request('embed'))
                <input type="hidden" name="embed" value="1">
            @endif
            <div class="modal-body reopen-modal-body">
                <div class="reopen-modal-fields">
                    <label class="field reopen-field">
                        <span class="field-label req">
                        Reason for edit &amp; changes required</span>
                        <textarea name="reason" rows="4" required maxlength="500" placeholder="Note"></textarea>
                    </label>

                    <div class="field reopen-field">
                        <span class="field-label">Revised scope documents</span>
                        <label id="revisedScopeDropZone" class="file-drop" for="revisedScopeDocuments">
                            <span class="fd-icon">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-upload"/></svg>
                            </span>
                            <span class="fd-text">
                                <span><strong>Click to upload</strong> or drag &amp; drop</span>
                                <small>PDF, JPG, JPEG, PNG, DWG, XLSX, DOCX &middot; multiple files allowed</small>
                            </span>
                            <input id="revisedScopeDocuments" name="revised_scope_documents[]" type="file" multiple data-plain accept=".pdf,.jpg,.jpeg,.png,.dwg,.xlsx,.docx" aria-describedby="revisedScopeFileList">
                        </label>
                        <ul class="fd-list revised-scope-file-list" id="revisedScopeFileList" aria-live="polite"></ul>
                        <button class="revised-scope-clear" id="clearRevisedScopeDocuments" type="button" hidden>
                            <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                            Clear
                        </button>
                        <span class="reopen-field-hint">Shared with the assigned user; file names are stored with the quotation.</span>
                    </div>

                    <label class="field reopen-field">
                        <span class="field-label req">Assign to</span>
                        <span class="select-wrap">
                            <select name="engineer_id">
                                <option value="">Myself ({{ auth()->user()->name }}) &mdash; edit directly</option>
                                @if(isset($branchEngineers))
                                    @foreach($branchEngineers as $eng)
                                        <option value="{{ $eng->id }}" {{ $eng->id === $lead->assigned_engineer_id ? 'selected' : '' }}>
                                            {{ $eng->name }} {{ $eng->id === $lead->assigned_engineer_id ? '(current engineer)' : '' }}
                                        </option>
                                    @endforeach
                                @endif
                            </select>
                        </span>
                        <span class="reopen-field-hint">Edit it yourself, or pick an engineer from {{ $lead->branch->name }} (e.g. if the current one is on leave).</span>
                    </label>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeReopenModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                    Move to Draft
                </button>
            </div>
        </form>
    </div>
</div>
@endif

@if($quote)
{{-- Clone Quotation Modal matching prototype --}}
<div class="modal-wrap" id="cloneModal" style="display: none;" onclick="if(event.target === this) closeCloneModal()">
    <div class="modal modal-md" role="dialog" aria-modal="true" aria-labelledby="cloneModalTitle" style="max-width: 520px;">
        <div class="modal-head">
            <div>
                <h3 id="cloneModalTitle">Clone {{ $quote->displayNumber('draft quotation') }}</h3>
                <p>Creates a new draft with the same line items. The original quotation is not changed.</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeCloneModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form id="cloneForm" method="POST" action="{{ route('quotations.clone', $quote) }}">
            @csrf
            <div class="modal-body" style="padding: 20px;">
                <label class="field" style="margin: 0;">
                    <span class="field-label" style="font-weight: 600; font-size: 13px; margin-bottom: 8px; display: block;">Create the copy for</span>
                    <span class="select-wrap">
                        <select name="lead_id" id="cloneLeadSelect" required>
                            <option value="{{ $lead->id }}">Same Lead &mdash; {{ $lead->lead_number }} &bull; {{ $lead->company_name ?: $lead->customer_name }}</option>
                            @foreach($availableLeads as $al)
                                @if($al->id !== $lead->id)
                                    <option value="{{ $al->id }}">{{ $al->lead_number }} &bull; {{ $al->company_name ?: $al->customer_name }} &mdash; {{ $al->subject }}</option>
                                @endif
                            @endforeach
                        </select>
                    </span>
                </label>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeCloneModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-plus"/></svg>
                    Clone Quotation
                </button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- PDF preview: the server renders the form as it is now (saved or not) with the chosen layout and output mode --}}
<div class="modal-wrap" id="quotePreviewModal" style="display: none;" onclick="if (event.target === this) closeQuotePreviewModal()">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="quotePreviewTitle" style="width: min(1100px, calc(100vw - 40px)); max-width: none; height: 92vh; display: flex; flex-direction: column; overflow: hidden;">
        <div class="modal-head">
            <h3 id="quotePreviewTitle">Preview &bull; <span id="previewQuoteNumber">{{ $quote ? $quote->displayNumber('DRAFT') : 'New quotation (draft)' }}</span></h3>
            <button class="icon-btn" type="button" onclick="closeQuotePreviewModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div class="modal-body" style="flex: none; padding: 12px 16px; border-bottom: 1px solid var(--line);">
            <div class="preview-tabs">
                <div class="seg" role="radiogroup" aria-label="Output mode">
                    <label><input type="radio" name="previewMode" value="tax" onchange="refreshPdfPreview()"><span>Total + Tax</span></label>
                    <label><input type="radio" name="previewMode" value="notax" onchange="refreshPdfPreview()"><span>Without Tax</span></label>
                    <label><input type="radio" name="previewMode" value="tech" onchange="refreshPdfPreview()"><span>Technical</span></label>
                </div>
            </div>
        </div>
        <div style="position: relative; flex: 1; min-height: 0;">
            <iframe id="pdfPreviewFrame" class="pdf-frame" title="Quotation PDF preview" style="height: 100%; min-height: 0;"></iframe>
            <div class="pdf-loading" id="pdfPreviewLoading" hidden>Rendering PDF…</div>
        </div>
        <div class="modal-foot">
            <button class="btn btn-ghost" type="button" onclick="downloadPdf()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
                Download PDF
            </button>
            <button class="btn btn-primary" type="button" onclick="printPdf()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-printer"/></svg>
                Print PDF
            </button>
        </div>
    </div>
</div>

<script>
    // Save Draft -> submitQuoteForm(); Finalize -> submitQuoteForm(true): saves the form, then applies workflow transition
    function submitQuoteForm(forApproval, triggerBtn) {
        var form = document.getElementById('quoteMainForm');
        if (!form || form.dataset.submitting === '1') return;
        var modalRecipient = document.getElementById('modalSendRecipient');
        if (forApproval && modalRecipient && modalRecipient.reportValidity && !modalRecipient.reportValidity()) {
            return;
        }
        if (form.reportValidity && !form.reportValidity()) {
            if (typeof closeSubmitConfirm === 'function') closeSubmitConfirm();
            return;
        }
        var shareHidden = document.getElementById('directSendShareMode');
        if (shareHidden) {
            if (forApproval) {
                var modalShare = document.getElementById('modalSendShareMode');
                var modalOut = document.getElementById('modalSendOutputMode');
                var modalMsg = document.getElementById('modalSendMessage');
                shareHidden.value = modalShare ? modalShare.value : '';
                document.getElementById('directSendOutputMode').value = modalOut ? modalOut.value : '';
                document.getElementById('directSendRecipient').value = modalRecipient ? modalRecipient.value : '';
                document.getElementById('directSendMessage').value = modalMsg ? modalMsg.value : '';
            } else {
                shareHidden.value = '';
                document.getElementById('directSendOutputMode').value = '';
                document.getElementById('directSendRecipient').value = '';
                document.getElementById('directSendMessage').value = '';
            }
        }
        document.getElementById('submitForApproval').value = forApproval ? '1' : '0';
        window.lockFormSubmission && window.lockFormSubmission(form, triggerBtn);
        form.submit();
    }

    // next free items[N] field index (item and section rows share the items[] list)
    function nextItemIndex() {
        var max = -1;
        document.querySelectorAll('#itemsBody [name^="items["]').forEach(function (el) {
            var m = el.name.match(/^items\[(\d+)\]/);
            if (m) max = Math.max(max, +m[1]);
        });
        return max + 1;
    }

    function groupRowsFor(itemRow) {
        var rows = [itemRow];
        var next = itemRow.nextElementSibling;
        while (next && next.classList.contains('subdesc-row')) {
            rows.push(next);
            next = next.nextElementSibling;
        }
        return rows;
    }

    function syncGroupRowspans() {
        document.querySelectorAll('#itemsBody > tr.item-row').forEach(function (row) {
            var rowspan = groupRowsFor(row).length;
            [row.querySelector('.li-no'), row.querySelector('.li-qty'), row.querySelector('.li-unit'),
                row.querySelector('.li-price'), row.querySelector('.li-total')].forEach(function (cellContent) {
                if (cellContent) {
                    var cell = cellContent.closest('td');
                    cell.rowSpan = rowspan;
                }
            });
        });
    }

    function currentQuoteType() {
        var field = document.getElementById('quoteType');
        return field ? field.value : 'section';
    }

    // Re-index all item fields in DOM order and number the items (1, 2, 3...). In a section-based quotation
    // the numbering starts again under each section heading, as the PDF prints it; description-only rows get no number.
    function reindexAndRenumber() {
        var rows = document.querySelectorAll('#itemsBody > tr');
        var restartPerSection = currentQuoteType() === 'section';
        var itemNo = 0;
        rows.forEach(function (row, idx) {
            row.querySelectorAll('[name^="items["]').forEach(function (el) {
                el.name = el.name.replace(/^items\[\d+\]/, 'items[' + idx + ']');
            });
            var photoStrip = row.querySelector('.li-photo');
            if (photoStrip) {
                photoStrip.dataset.prefix = 'items[' + idx + ']';
            }
            if (row.classList.contains('section-row') && restartPerSection) {
                itemNo = 0;
            }
            if (row.classList.contains('item-row')) {
                var noEl = row.querySelector('.li-no-badge') || row.querySelector('.li-no');
                if (row.dataset.kind === 'note') {
                    if (noEl) noEl.textContent = '';
                } else {
                    itemNo++;
                    if (noEl) noEl.textContent = itemNo;
                }
            }
        });
        syncGroupRowspans();
    }

    function renumberItems() {
        reindexAndRenumber();
    }

    function createSectionRowElement(val) {
        var holder = document.createElement('tbody');
        holder.innerHTML = document.getElementById('sectionTemplate').innerHTML
            .match(/<tr[\s\S]*<\/tr>/)[0]
            .replace(/__PREFIX__/g, 'items[' + nextItemIndex() + ']');
        var tr = holder.firstElementChild;
        if (val) {
            var inp = tr.querySelector('.li-section');
            if (inp) inp.value = val;
        }
        return tr;
    }

    function addSectionRow(val) {
        var tbody = document.getElementById('itemsBody');
        var tr = createSectionRowElement(val);
        var firstSection = tbody.querySelector('.section-row');
        if (!firstSection && tbody.firstElementChild) {
            // First section heading: insert at the top above the first item
            tbody.insertBefore(tr, tbody.firstElementChild);
        } else {
            // Subsequent sections: append at the bottom
            tbody.appendChild(tr);
        }
        reindexAndRenumber();
        fitItemsToThreeRows();
        var wrap = tr.closest('.items-wrap');
        if (wrap) {
            if (!firstSection && tbody.firstElementChild === tr) {
                wrap.scrollTop = 0;
            } else {
                wrap.scrollTop = wrap.scrollHeight;
            }
        }
        var inp = tr.querySelector('.li-section');
        if (inp) {
            inp.focus();
            if (val) inp.select();
        }
        return tr;
    }

    function addSectionAbove(btn, val) {
        var targetRow = btn.closest('tr');
        var tbody = document.getElementById('itemsBody');
        var tr = createSectionRowElement(val || 'PRELIMINARIES');
        tbody.insertBefore(tr, targetRow);
        reindexAndRenumber();
        fitItemsToThreeRows();
        var inp = tr.querySelector('.li-section');
        if (inp) {
            inp.focus();
            inp.select();
        }
        return tr;
    }

    // Sub-description row: inserts a description-only row immediately after the parent item-row (or after the
    // last subdesc already attached to it), sharing the parent's qty / unit / price / total.
    function addSubDescRow(btn) {
        var tbody = document.getElementById('itemsBody');
        var parentRow = btn.closest('tr.item-row');
        // find the insertion point: after the last consecutive subdesc-row following the parent
        var insertBefore = parentRow ? parentRow.nextElementSibling : null;
        while (insertBefore && insertBefore.classList.contains('subdesc-row')) {
            insertBefore = insertBefore.nextElementSibling;
        }

        var index = nextItemIndex();
        var tplHtml = document.getElementById('subdescTemplate').innerHTML
            .match(/<tr[\s\S]*<\/tr>/)[0]
            .replace(/__PREFIX__/g, 'items[' + index + ']');

        var holder = document.createElement('tbody');
        holder.innerHTML = tplHtml;
        var tr = holder.firstElementChild;

        if (insertBefore) {
            tbody.insertBefore(tr, insertBefore);
        } else {
            tbody.appendChild(tr);
        }
        reindexAndRenumber();
        rteInit(tr);
        fitItemsToThreeRows();
        var area = tr.querySelector('.rte-area');
        if (area) area.focus();
        return tr;
    }

    function removeSubDescRow(btn) {
        btn.closest('.subdesc-row').remove();
        reindexAndRenumber();
        fitItemsToThreeRows();
    }

    function itemBlocks() {
        var blocks = [];
        var row = document.getElementById('itemsBody').firstElementChild;
        while (row) {
            if (row.classList.contains('item-row')) {
                var group = groupRowsFor(row);
                blocks.push(group);
                row = group[group.length - 1].nextElementSibling;
            } else {
                blocks.push([row]);
                row = row.nextElementSibling;
            }
        }
        return blocks;
    }

    // a section heading with every row under it, up to the next heading; rows above the first heading form one block
    function sectionBlocks() {
        var blocks = [];
        Array.prototype.forEach.call(document.getElementById('itemsBody').children, function (row) {
            if (row.classList.contains('section-row') || !blocks.length) {
                blocks.push([row]);
            } else {
                blocks[blocks.length - 1].push(row);
            }
        });
        return blocks;
    }

    // an item (with its sub-descriptions) steps over one row at a time, so it can move into the next or previous
    // section; a section heading moves together with its items, past the whole neighbouring section
    function moveGroupRow(row, direction) {
        if (row.classList.contains('subdesc-row')) {
            var sibling = direction < 0 ? row.previousElementSibling : row.nextElementSibling;
            if (!sibling || !sibling.classList.contains('subdesc-row')) return;
            if (direction < 0) {
                row.parentNode.insertBefore(row, sibling);
            } else {
                row.parentNode.insertBefore(sibling, row);
            }
            return;
        }

        var blocks = row.classList.contains('section-row') ? sectionBlocks() : itemBlocks();
        var blockIndex = blocks.findIndex(function (block) { return block[0] === row; });
        var nextIndex = blockIndex + direction;
        if (blockIndex < 0 || nextIndex < 0 || nextIndex >= blocks.length) return;
        var moving = blocks.splice(blockIndex, 1)[0];
        blocks.splice(nextIndex, 0, moving);
        var tbody = document.getElementById('itemsBody');
        blocks.forEach(function (block) {
            block.forEach(function (blockRow) { tbody.appendChild(blockRow); });
        });
    }

    function moveRowUp(btn) {
        var row = btn.closest('tr');
        moveGroupRow(row, -1);
        reindexAndRenumber();
        calcTotals();
    }

    function moveRowDown(btn) {
        var row = btn.closest('tr');
        moveGroupRow(row, 1);
        reindexAndRenumber();
        calcTotals();
    }

    function removeSectionRow(btn) {
        btn.closest('.section-row').remove();
        reindexAndRenumber();
        calcTotals();
    }

    // the summary's VAT box is in percent; the form sends the fraction (5 → 0.05)
    function syncVatRate() {
        var percent = parseFloat(document.getElementById('vatPercent').value);
        document.getElementById('taxRate').value = isNaN(percent) ? 0 : Math.min(100, Math.max(0, percent)) / 100;
    }

    document.addEventListener('DOMContentLoaded', calcTotals);

    /* Header actions drawer (1200px and below): slides in from the right; any action in it closes it */
    function openQuoteActionsDrawer() {
        var wrap = document.getElementById('qActionsDrawer');
        wrap.style.display = 'flex';
        requestAnimationFrame(function () { wrap.classList.add('open'); });
        wrap.querySelector('[data-drawer-close]').focus();
    }
    function closeQuoteActionsDrawer() {
        var wrap = document.getElementById('qActionsDrawer');
        if (wrap.style.display === 'none') return;
        wrap.classList.remove('open');
        setTimeout(function () { wrap.style.display = 'none'; }, 200);
    }
    document.getElementById('qActionsDrawer').addEventListener('mousedown', function (e) {
        if (e.target.id === 'qActionsDrawer') closeQuoteActionsDrawer();
    });
    document.getElementById('qActionsDrawer').addEventListener('click', function (e) {
        if (e.target.closest('[data-drawer-close], .q-actions-list .btn')) closeQuoteActionsDrawer();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeQuoteActionsDrawer();
    });

    document.addEventListener('DOMContentLoaded', renumberItems);

    function addLineItemRow() {
        var tbody = document.getElementById('itemsBody');
        var holder = document.createElement('tbody');
        holder.innerHTML = document.getElementById('itemRowTemplate').innerHTML
            .match(/<tr[\s\S]*<\/tr>/)[0]
            .replace(/__PREFIX__/g, 'items[' + nextItemIndex() + ']');
        var tr = holder.firstElementChild;
        tbody.appendChild(tr);
        reindexAndRenumber();
        rteInit(tr);
        calcTotals();
        fitItemsToThreeRows();
        var wrap = tr.closest('.items-wrap');
        if (wrap) wrap.scrollTop = wrap.scrollHeight;
        return tr;
    }

    // "Add Line Item" on a section heading: the new row goes after the section's last row (before the next heading)
    function addItemToSection(btn) {
        var section = btn.closest('tr.section-row');
        var last = section;
        while (last.nextElementSibling && !last.nextElementSibling.classList.contains('section-row')) {
            last = last.nextElementSibling;
        }
        var tr = addLineItemRow();
        last.parentNode.insertBefore(tr, last.nextElementSibling);
        reindexAndRenumber();
        calcTotals();
        tr.scrollIntoView({ block: 'nearest' });
        var area = tr.querySelector('.rte-area');
        if (area) area.focus();
        return tr;
    }

    /* ---------- Row kinds: Priced / Included / Excluded / Description only ---------- */
    // Included and Excluded rows carry no price (optionally printed as one merged cell); a description-only row has
    // no number, qty or price at all. Switching keeps whatever was typed, so switching back restores it.
    function applyRowKind(tr) {
        var kind = tr.querySelector('.li-kind').value;
        var unpriced = kind !== 'priced';
        tr.dataset.kind = kind;
        tr.classList.toggle('is-unpriced', unpriced);
        tr.classList.toggle('is-note', kind === 'note');
        tr.querySelector('.li-type').value = kind === 'note' ? 'note' : 'item';
        tr.querySelector('.li-pricing').value = kind === 'note' ? 'priced' : kind;
        tr.querySelector('.li-hide').hidden = kind !== 'included' && kind !== 'excluded';
        tr.querySelector('.li-qty').disabled = kind === 'note';
        tr.querySelector('.li-unit').disabled = kind === 'note';
        tr.querySelector('.li-price').disabled = unpriced;
        var override = tr.querySelector('.li-override');
        if (override) override.hidden = unpriced;
        var amountWrap = tr.querySelector('.li-amount-wrap');
        if (amountWrap && unpriced) setAmountOverride(tr, false);
        reindexAndRenumber();
        calcRow(tr.querySelector('.li-qty'));
    }

    // approvers only: type the amount instead of Qty × Rate (the server ignores it from anyone else)
    function setAmountOverride(tr, on) {
        var wrap = tr.querySelector('.li-amount-wrap');
        if (!wrap) return;
        var amount = tr.querySelector('.li-amount');
        wrap.hidden = !on;
        tr.querySelector('.li-manual').value = on ? '1' : '0';
        if (on && !amount.value) amount.value = rowCalculated(tr).toFixed(2);
        // back on Qty × Rate: the button goes away, as new overrides are not offered
        var btn = tr.querySelector('.li-override');
        if (btn && !on) btn.remove();
    }

    function toggleAmountOverride(btn) {
        var tr = btn.closest('tr');
        var on = tr.querySelector('.li-manual').value !== '1';
        setAmountOverride(tr, on);
        if (on) tr.querySelector('.li-amount').select();
        calcRow(btn);
    }

    function rowCalculated(tr) {
        return (parseFloat(tr.querySelector('.li-qty').value) || 0) * (parseFloat(tr.querySelector('.li-price').value) || 0);
    }

    // the amount a row adds to the total: 0 for Included / Excluded / description-only rows, the typed override if set
    function rowAmount(tr) {
        if ((tr.dataset.kind || 'priced') !== 'priced') return 0;
        var manual = tr.querySelector('.li-manual');
        var typed = tr.querySelector('.li-amount');
        if (manual && manual.value === '1' && typed && typed.value !== '') {
            return parseFloat(typed.value) || 0;
        }
        return rowCalculated(tr);
    }

    function money(v) {
        return 'AED ' + (Number(v) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    /* ---------- Line item description editor (quotations.partials.rte) ---------- */
    // Bold, text colour, background colour and bullet / numbered lists; the HTML is mirrored into the hidden .li-desc
    // field (the server keeps only that formatting — App\Support\RichText)
    var rteSaved = null; // last selection inside an editor, restored after a colour picker steals focus

    function rteEscape(s) {
        return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    }

    // unformatted text is saved as plain text, so the browser's &nbsp; / &amp; codes never reach the quotation
    function rteValue(area) {
        var html = area.innerHTML;
        if (!area.textContent.trim()) return '';
        return /<[a-z][^>]*>/i.test(html) ? html : area.textContent.replace(/\u00a0/g, ' ');
    }

    function rteSync(area) {
        var store = area.parentNode.querySelector('.li-desc');
        store.value = rteValue(area);
        store.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function isQuoteReadOnly() {
        var form = document.getElementById('quoteMainForm');
        return Boolean(form && form.dataset.readonly === '1');
    }

    function rteInit(root) {
        var locked = isQuoteReadOnly();
        (root || document).querySelectorAll('.rte').forEach(function (rte) {
            if (rte.dataset.ready) return;
            rte.dataset.ready = '1';
            var area = rte.querySelector('.rte-area');
            var store = rte.querySelector('.li-desc');
            var value = store.value;
            // saved descriptions are cleaned HTML; older ones are plain text with line breaks
            if (/<[a-z][^>]*>/i.test(value)) {
                area.innerHTML = value;
                // formatted text saved by the old editor can hold codes like &amp;amp; — show the real characters
                var walker = document.createTreeWalker(area, NodeFilter.SHOW_TEXT);
                var textDecoder = document.createElement('textarea');
                for (var node = walker.nextNode(); node; node = walker.nextNode()) {
                    for (var pass = 0; pass < 3 && /&[#a-z0-9]+;/i.test(node.nodeValue); pass++) {
                        textDecoder.innerHTML = node.nodeValue;
                        node.nodeValue = textDecoder.value;
                    }
                }
            } else {
                // plain text; older saves may still carry codes such as &amp;nbsp; — show the real characters
                var decoder = document.createElement('textarea');
                for (var i = 0; i < 3 && /&[#a-z0-9]+;/i.test(value); i++) {
                    decoder.innerHTML = value;
                    value = decoder.value;
                }
                area.innerHTML = rteEscape(value.replace(/\u00a0/g, ' ')).replace(/\n/g, '<br>');
            }
            store.value = rteValue(area);
            area.contentEditable = locked ? 'false' : 'true';
            area.setAttribute('aria-readonly', locked ? 'true' : 'false');
            if (!locked) {
                area.addEventListener('input', function () { rteSync(area); });
                // pasted text comes in plain, so outside formatting never sneaks in
                area.addEventListener('paste', function (e) {
                    e.preventDefault();
                    document.execCommand('insertText', false, (e.clipboardData || window.clipboardData).getData('text'));
                });
            }
        });
    }

    function rteExec(rte, cmd, value) {
        if (isQuoteReadOnly()) return;
        var area = rte.querySelector('.rte-area');
        area.focus();
        if (rteSaved && rteSaved.area === area) {
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(rteSaved.range);
        }
        document.execCommand('styleWithCSS', false, true);
        document.execCommand(cmd, false, value || null);
        rteSync(area);
    }

    function lockReadOnlyForm() {
        var form = document.getElementById('quoteMainForm');
        if (!form || form.dataset.readonly !== '1') return;
        form.querySelectorAll('input:not([type="hidden"]), textarea').forEach(function (el) {
            if (el.type === 'checkbox' || el.type === 'radio' || el.type === 'file') {
                el.tabIndex = -1;
                el.setAttribute('aria-disabled', 'true');
                el.addEventListener('click', function (e) { e.preventDefault(); });
                el.addEventListener('keydown', function (e) { e.preventDefault(); });
                return;
            }
            el.readOnly = true;
            if (el.type === 'date') {
                el.tabIndex = -1;
                el.setAttribute('aria-disabled', 'true');
                el.addEventListener('mousedown', function (e) { e.preventDefault(); });
                el.addEventListener('keydown', function (e) { e.preventDefault(); });
            }
        });
        form.querySelectorAll('select').forEach(function (sel) {
            sel.tabIndex = -1;
            sel.setAttribute('aria-disabled', 'true');
            sel.addEventListener('mousedown', function (e) { e.preventDefault(); });
            sel.addEventListener('keydown', function (e) { e.preventDefault(); });
        });
    }
    document.addEventListener('DOMContentLoaded', lockReadOnlyForm);

    document.addEventListener('selectionchange', function () {
        var sel = window.getSelection();
        if (!sel.rangeCount) return;
        var node = sel.anchorNode && (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentNode);
        var area = node && node.closest ? node.closest('.rte-area') : null;
        if (area) rteSaved = { area: area, range: sel.getRangeAt(0).cloneRange() };
    });
    // toolbar buttons must not take focus away from the text being formatted
    document.addEventListener('mousedown', function (e) {
        if (e.target.closest('.rte-btn')) e.preventDefault();
    });
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.rte-btn[data-cmd]');
        if (!btn) return;
        rteExec(btn.closest('.rte'), btn.dataset.cmd, btn.dataset.color);
    });
    // picking a colour applies it and makes it the button's colour for the next click
    document.addEventListener('input', function (e) {
        if (!e.target.matches('.rte-pick input[type=color]')) return;
        var split = e.target.closest('.rte-split');
        var btn = split.querySelector('.rte-btn');
        btn.dataset.color = e.target.value;
        var swatch = btn.querySelector('.rte-chip, .rte-bg');
        if (swatch) swatch.style.background = e.target.value;
        rteExec(btn.closest('.rte'), btn.dataset.cmd, e.target.value);
    });
    document.addEventListener('DOMContentLoaded', function () { rteInit(document.getElementById('itemsBody')); });

    /* ---------- Edit popup mode (?embed=1, opened from the Quotations list) ---------- */
    @if(request()->boolean('embed'))
    document.addEventListener('DOMContentLoaded', function () {
        // every action posts back here with embed=1, so the result opens in the popup again
        document.querySelectorAll('form').forEach(function (form) {
            if ((form.method || '').toLowerCase() !== 'post') return;
            var flag = document.createElement('input');
            flag.type = 'hidden';
            flag.name = 'embed';
            flag.value = '1';
            form.appendChild(flag);
        });
        // anything that leaves the quotation (project pages, the lists) opens in the full window, not the popup
        document.querySelectorAll('a[href]').forEach(function (a) {
            if (a.target || a.hasAttribute('download') || a.getAttribute('href').charAt(0) === '#') return;
            a.target = '_top';
        });
        document.querySelectorAll('form[action*="/projects/"]').forEach(function (form) { form.target = '_top'; });
    });
    @endif

    /* ---------- Line items: 3 rows visible, the rest scroll (header stays) ---------- */
    // rows grow with the description / photos, so the box height follows the first three rows' real size
    function fitItemsToThreeRows() {
        var table = document.getElementById('itemsTable');
        if (!table) return;
        var wrap = table.closest('.items-wrap');
        var rows = Array.prototype.slice.call(table.tBodies[0].rows);
        if (rows.length <= 3) { wrap.style.maxHeight = ''; return; }
        var height = table.tHead.offsetHeight + rows.slice(0, 3).reduce(function (sum, r) { return sum + r.offsetHeight; }, 0);
        var chrome = wrap.offsetHeight - wrap.clientHeight; // borders + horizontal scrollbar
        wrap.style.maxHeight = (height + chrome) + 'px';
    }
    document.addEventListener('DOMContentLoaded', function () {
        var body = document.getElementById('itemsBody');
        if (!body) return;
        fitItemsToThreeRows();
        new MutationObserver(fitItemsToThreeRows).observe(body, { childList: true });
        if (window.ResizeObserver) new ResizeObserver(fitItemsToThreeRows).observe(body);
        window.addEventListener('resize', fitItemsToThreeRows);
    });

    /* ---------- Pop-up menus: line item catalog, scope catalog, Templates / Add from catalog on each clause box ---------- */
    // one menu open at a time; a click outside or Escape closes it
    function menuButtonFor(menu) {
        return document.querySelector('[data-menu-btn="' + menu.id + '"]') || document.getElementById(menu.id.replace(/Menu$/, 'Btn'));
    }
    function closeMenus(except) {
        document.querySelectorAll('#catalogMenu, #techCatalogMenu, .clause-field .catalog-menu').forEach(function (menu) {
            if (menu === except) return;
            menu.hidden = true;
            var btn = menuButtonFor(menu);
            if (btn) btn.setAttribute('aria-expanded', 'false');
        });
    }
    // title and close button, shown only on phones where the menu is a bottom sheet (.menu-sheet-head in style.css)
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.catalog-wrap > .catalog-menu').forEach(function (menu) {
            var head = document.createElement('div');
            head.className = 'menu-sheet-head';
            head.innerHTML = '<span></span><button type="button" class="act" data-menu-close aria-label="Close"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg></button>';
            head.querySelector('span').textContent = menuButtonFor(menu).textContent.trim();
            menu.prepend(head);
        });
    });
    function toggleMenu(menu) {
        var open = menu.hidden;
        closeMenus(menu);
        menu.hidden = !open;
        var btn = menuButtonFor(menu);
        if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    function setCatalogMenu(open) {
        var menu = document.getElementById('catalogMenu');
        if (menu && menu.hidden === open) toggleMenu(menu);
    }
    function toggleCatalogMenu(event) {
        event.stopPropagation();
        toggleMenu(document.getElementById('catalogMenu'));
    }
    function setTechCatalogMenu(open) {
        var menu = document.getElementById('techCatalogMenu');
        if (menu && menu.hidden === open) toggleMenu(menu);
    }
    function toggleTechCatalogMenu(event) {
        event.stopPropagation();
        toggleMenu(document.getElementById('techCatalogMenu'));
    }

    function touchField(field) {
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.dispatchEvent(new Event('change', { bubbles: true }));
        field.focus();
    }

    // Terms / Payment Terms: a single clause is added as the next numbered line (never twice); the standard set
    // fills an empty box or is appended below what is there
    function addClause(textarea, text, isFullSet) {
        var current = textarea.value.trim();
        if (isFullSet) {
            textarea.value = current ? current + '\n\n' + text : text;
        } else {
            var lines = current ? current.split('\n') : [];
            if (lines.some(function (line) { return line.trim() === text || line.replace(/^\s*\d+[.)]\s*/, '') === text; })) {
                textarea.focus();
                return;
            }
            var lastNumber = 0;
            lines.forEach(function (line) {
                var m = line.match(/^\s*(\d+)[.)]/);
                if (m) lastNumber = parseInt(m[1], 10);
            });
            textarea.value = (current ? current + '\n' : '') + (lastNumber + 1) + '. ' + text;
        }
        renumberClauses(textarea);
        touchField(textarea);
    }

    // Terms & Conditions / Payment Terms: numbered lines ("1. …" or "1) …") always count 1, 2, 3… in order,
    // so removing or moving a clause never leaves a gap; the cursor stays where it was
    var CLAUSE_NUMBER = /^(\s*)(\d+)([.)])/;
    function renumberClauses(textarea) {
        var lines = textarea.value.split('\n');
        var next = 0;
        var renumbered = lines.map(function (line) {
            var m = line.match(CLAUSE_NUMBER);
            if (!m) return line;
            next++;
            return m[1] + next + m[3] + line.slice(m[0].length);
        });
        var value = renumbered.join('\n');
        if (value === textarea.value) return false;

        var caret = textarea.selectionStart, start = 0, shift = 0;
        for (var i = 0; i < lines.length; i++) {
            var diff = renumbered[i].length - lines[i].length;
            if (caret <= start + lines[i].length) {
                var number = lines[i].match(CLAUSE_NUMBER);
                if (number && caret - start >= number[0].length) shift += diff;
                break;
            }
            shift += diff;
            start += lines[i].length + 1;
        }
        var focused = document.activeElement === textarea;
        textarea.value = value;
        if (focused) textarea.setSelectionRange(caret + shift, caret + shift);
        return true;
    }
    document.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches('.clause-field textarea') && !e.target.readOnly) renumberClauses(e.target);
    });
    document.addEventListener('DOMContentLoaded', function () {
        // a quotation saved with a gap in its numbering is corrected as soon as it is opened for editing
        document.querySelectorAll('.clause-field textarea').forEach(function (textarea) {
            if (!textarea.readOnly) renumberClauses(textarea);
        });
    });

    function addTechCatalogItem(text) {
        var textarea = document.getElementById('technicalDescriptionInput');
        if (!textarea) return;
        var current = textarea.value.trim();
        if (!current) {
            textarea.value = text;
        } else {
            textarea.value = current + (text.indexOf('\n') === -1 ? '\n• ' : '\n\n') + text;
        }
        touchField(textarea);
    }

    // fills the first row with an empty description (or a new row) with the item and unit, then jumps to its price
    function addCatalogItem(desc, unit) {
        var rows = Array.prototype.slice.call(document.querySelectorAll('#itemsBody .item-row'));
        var row = rows.find(function (r) { return !r.querySelector('.li-desc').value.trim(); }) || addLineItemRow();
        var area = row.querySelector('.rte-area');
        area.textContent = desc;
        rteSync(area);
        var unitSelect = row.querySelector('.li-unit');
        if (unit && !Array.prototype.some.call(unitSelect.options, function (o) { return o.value === unit; })) {
            unitSelect.add(new Option(unit, unit));
        }
        unitSelect.value = unit || '';
        var qty = row.querySelector('.li-qty');
        if (!parseFloat(qty.value)) qty.value = 1;
        calcRow(qty);
        var price = row.querySelector('.li-price');
        if (!price.disabled) {
            price.focus();
            price.select();
        }
    }

    /* ---------- Saved templates (Terms & Conditions, Payment Terms), shared company-wide ---------- */
    var quoteTemplates = @json($quoteTemplates);
    var currentUserId = {{ (int) auth()->id() }};
    var canManageShared = @json($canOverrideAmount);

    // a saved template or contact can be deleted by its author or by an approver (as the server checks)
    function canDeleteShared(record) {
        return canManageShared || record.created_by_id === currentUserId;
    }
    var templateUrl = "{{ route('quotation-templates.store') }}";

    function jsonRequest(url, method, payload) {
        return fetch(url, {
            method: method,
            headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: payload ? JSON.stringify(payload) : undefined
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok) {
                    var errors = data.errors ? Object.values(data.errors).flat() : [];
                    throw new Error(errors[0] || data.message || 'The request failed. Please try again.');
                }
                return data;
            });
        });
    }

    function renderTemplateList(kind) {
        var list = document.querySelector('[data-template-list="' + kind + '"]');
        if (!list) return;
        var items = quoteTemplates.filter(function (t) { return t.kind === kind; });
        list.innerHTML = '';
        if (!items.length) {
            list.innerHTML = '<div class="pop-empty" style="padding: 6px 12px; font-size: 12px; color: var(--muted);">No saved templates yet</div>';
            return;
        }
        items.forEach(function (tpl) {
            var row = document.createElement('div');
            row.className = 'tpl-item';
            row.innerHTML = '<button type="button" class="pop-item" role="menuitem" data-template-use><span><strong></strong><br><small></small></span></button>'
                + (canDeleteShared(tpl) ? '<button type="button" class="tpl-del" data-template-delete title="Delete template"><svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg></button>' : '');
            row.querySelector('strong').textContent = tpl.name;
            row.querySelector('small').textContent = tpl.body.split('\n')[0].slice(0, 70);
            row.dataset.id = tpl.id;
            list.appendChild(row);
        });
    }

    function textareaForKind(kind) {
        return document.getElementById(kind + 'ClauseInput');
    }

    function useTemplate(kind, id) {
        var tpl = quoteTemplates.find(function (t) { return String(t.id) === String(id); });
        var textarea = textareaForKind(kind);
        if (!tpl || !textarea) return;
        if (textarea.value.trim() && textarea.value.trim() !== tpl.body.trim()
            && !confirm('Replace the current text with "' + tpl.name + '"?')) {
            return;
        }
        textarea.value = tpl.body;
        touchField(textarea);
    }

    function saveTemplate(kind) {
        var textarea = textareaForKind(kind);
        if (!textarea || !textarea.value.trim()) {
            alert('Type some text first, then save it as a template.');
            return;
        }
        var name = prompt('Template name (saving under an existing name replaces it):');
        if (!name || !name.trim()) return;
        jsonRequest(templateUrl, 'POST', { kind: kind, name: name.trim(), body: textarea.value })
            .then(function (data) {
                quoteTemplates = quoteTemplates.filter(function (t) { return t.id !== data.template.id; });
                quoteTemplates.push(data.template);
                quoteTemplates.sort(function (a, b) { return a.name.localeCompare(b.name); });
                renderTemplateList(kind);
            })
            .catch(function (err) { alert(err.message); });
    }

    function deleteTemplate(kind, id) {
        var tpl = quoteTemplates.find(function (t) { return String(t.id) === String(id); });
        if (!tpl || !confirm('Delete the template "' + tpl.name + '" for everyone?')) return;
        jsonRequest(templateUrl + '/' + id, 'DELETE')
            .then(function () {
                quoteTemplates = quoteTemplates.filter(function (t) { return t.id !== tpl.id; });
                renderTemplateList(kind);
            })
            .catch(function (err) { alert(err.message); });
    }

    document.addEventListener('DOMContentLoaded', function () {
        renderTemplateList('terms');
        renderTemplateList('payment');
    });

    /* ---------- Point of Contact: saved contacts, shared company-wide ---------- */
    var quoteContacts = @json($quoteContacts);
    var contactUrl = "{{ route('quotation-contacts.store') }}";

    function renderContactOptions(selectedId) {
        var select = document.getElementById('pocSaved');
        if (!select) return;
        select.innerHTML = '<option value="">Saved contacts…</option>';
        quoteContacts.forEach(function (c) {
            var opt = document.createElement('option');
            opt.value = c.id;
            opt.textContent = c.name + (c.position ? ' · ' + c.position : '');
            select.appendChild(opt);
        });
        select.value = selectedId ? String(selectedId) : '';
        refreshContactDelete();
    }
    function refreshContactDelete() {
        var select = document.getElementById('pocSaved');
        var contact = quoteContacts.find(function (c) { return String(c.id) === select.value; });
        document.getElementById('pocDeleteBtn').hidden = !(contact && canDeleteShared(contact));
    }
    function usePocContact(id) {
        var contact = quoteContacts.find(function (c) { return String(c.id) === String(id); });
        refreshContactDelete();
        if (!contact) return;
        document.getElementById('pocName').value = contact.name;
        document.getElementById('pocPosition').value = contact.position || '';
        document.getElementById('pocPhone').value = contact.phone || '';
        touchField(document.getElementById('pocName'));
    }
    function savePocContact() {
        var payload = {
            name: document.getElementById('pocName').value.trim(),
            position: document.getElementById('pocPosition').value.trim(),
            phone: document.getElementById('pocPhone').value.trim()
        };
        if (!payload.name) {
            alert('Enter the engineer name first.');
            return;
        }
        jsonRequest(contactUrl, 'POST', payload)
            .then(function (data) {
                quoteContacts = quoteContacts.filter(function (c) { return c.id !== data.contact.id; });
                quoteContacts.push(data.contact);
                quoteContacts.sort(function (a, b) { return a.name.localeCompare(b.name); });
                renderContactOptions(data.contact.id);
            })
            .catch(function (err) { alert(err.message); });
    }
    function deletePocContact() {
        var select = document.getElementById('pocSaved');
        var contact = quoteContacts.find(function (c) { return String(c.id) === select.value; });
        if (!contact || !confirm('Delete the saved contact "' + contact.name + '" for everyone?')) return;
        jsonRequest(contactUrl + '/' + contact.id, 'DELETE')
            .then(function () {
                quoteContacts = quoteContacts.filter(function (c) { return c.id !== contact.id; });
                renderContactOptions();
            })
            .catch(function (err) { alert(err.message); });
    }
    document.addEventListener('DOMContentLoaded', function () { renderContactOptions(); });

    document.addEventListener('click', function (e) {
        var menuBtn = e.target.closest('[data-menu-btn]');
        if (menuBtn) {
            toggleMenu(document.getElementById(menuBtn.dataset.menuBtn));
            return;
        }
        if (e.target.closest('[data-menu-close]')) {
            closeMenus();
            return;
        }
        var item = e.target.closest('[data-catalog-desc]');
        if (item) {
            closeMenus();
            addCatalogItem(item.dataset.catalogDesc, item.dataset.catalogUnit);
            return;
        }
        var techItem = e.target.closest('[data-tech-catalog]');
        if (techItem) {
            closeMenus();
            addTechCatalogItem(techItem.dataset.techCatalog);
            return;
        }
        var clause = e.target.closest('[data-clause-add]');
        if (clause) {
            closeMenus();
            addClause(document.getElementById(clause.dataset.target), clause.dataset.clauseAdd, clause.dataset.clauseSet === '1');
            return;
        }
        var tplSave = e.target.closest('[data-template-save]');
        if (tplSave) {
            closeMenus();
            saveTemplate(tplSave.dataset.templateSave);
            return;
        }
        var tplRow = e.target.closest('.tpl-item');
        if (tplRow) {
            var kind = tplRow.closest('[data-template-list]').dataset.templateList;
            if (e.target.closest('[data-template-delete]')) {
                deleteTemplate(kind, tplRow.dataset.id);
            } else {
                closeMenus();
                useTemplate(kind, tplRow.dataset.id);
            }
            return;
        }
        if (!e.target.closest('.catalog-menu') && !e.target.closest('#catalogBtn') && !e.target.closest('#techCatalogBtn')) {
            closeMenus();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeMenus();
    });

    /* ---------- Line item photos (quotations.partials.line-photos): up to 3, click to enlarge ---------- */
    var MAX_LINE_PHOTOS = 3;

    function refreshPhotoAdd(strip) {
        var count = strip.querySelectorAll('.ph').length;
        var add = strip.querySelector('.ph-add');
        add.hidden = count >= MAX_LINE_PHOTOS;
        add.querySelector('.ph-add-text').textContent = count ? 'Add' : 'Add photo';
    }

    // same markup as quotations.partials.line-photos: thumbnail, Remove, Replace, path and caption fields
    function addPhotoThumb(strip, path, url) {
        var n = strip.querySelectorAll('.ph').length + 1;
        var ph = document.createElement('span');
        ph.className = 'ph';
        ph.innerHTML = '<img alt="Item photo ' + n + '" title="Click to enlarge" data-photo-view>'
            + '<button type="button" data-photo-remove title="Remove photo" aria-label="Remove photo ' + n + '">'
            + '<svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg></button>'
            + '<label class="ph-replace" title="Replace photo">'
            + '<svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-image"/></svg>'
            + '<input type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-photo-replace data-plain aria-label="Replace photo ' + n + '"></label>'
            + '<input type="hidden" class="ph-path">'
            + '<input type="text" class="ph-cap" maxlength="150" placeholder="Caption" aria-label="Caption for photo ' + n + '">';
        ph.querySelector('img').src = url;
        var hidden = ph.querySelector('.ph-path');
        hidden.name = strip.dataset.prefix + '[photos][]';
        hidden.value = path;
        ph.querySelector('.ph-cap').name = strip.dataset.prefix + '[photo_captions][]';
        strip.insertBefore(ph, strip.querySelector('.ph-add'));
        refreshPhotoAdd(strip);
        touchField(hidden);
    }

    function photoFileProblem(file) {
        if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type)) return 'Please choose a JPG, PNG, WebP or GIF image.';
        if (file.size > 5 * 1024 * 1024) return 'Photos can be up to 5 MB.';
        return null;
    }

    function uploadLinePhoto(file) {
        var body = new FormData();
        body.append('photo', file);
        return fetch("{{ route('quotations.line-photo') }}", {
            method: 'POST',
            body: body,
            headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json' }
        }).then(function (res) { return res.ok ? res.json() : Promise.reject(res); });
    }

    document.addEventListener('change', function (e) {
        // Replace: uploads the new image into the same place, keeping its caption
        var replace = e.target.closest('[data-photo-replace]');
        if (replace && replace.files.length) {
            var file = replace.files[0];
            replace.value = '';
            var problem = photoFileProblem(file);
            if (problem) { alert(problem); return; }
            var ph = replace.closest('.ph');
            ph.classList.add('is-uploading');
            uploadLinePhoto(file)
                .then(function (data) {
                    ph.querySelector('img').src = data.url;
                    var path = ph.querySelector('input[type="hidden"]');
                    path.value = data.path;
                    touchField(path);
                })
                .catch(function () { alert('The photo could not be uploaded. Please try again.'); })
                .finally(function () { ph.classList.remove('is-uploading'); });
            return;
        }

        var input = e.target.closest('[data-photo-input]');
        if (!input || !input.files.length) return;
        var strip = input.closest('.li-photo');
        var picked = input.files[0];
        input.value = ''; // the same file can be picked again after removing it
        if (strip.querySelectorAll('.ph').length >= MAX_LINE_PHOTOS) return;
        var issue = photoFileProblem(picked);
        if (issue) { alert(issue); return; }

        strip.querySelector('.ph-add-text').textContent = 'Uploading…';
        uploadLinePhoto(picked)
            .then(function (data) { addPhotoThumb(strip, data.path, data.url); })
            .catch(function () { alert('The photo could not be uploaded. Please try again.'); refreshPhotoAdd(strip); });
    });

    // enlarged view, stepping through the photos of the same line item
    var viewerPhotos = [], viewerIndex = 0;
    function showViewerPhoto() {
        document.getElementById('photoViewerImg').src = viewerPhotos[viewerIndex];
        document.getElementById('photoViewerCount').textContent = viewerPhotos.length > 1 ? (viewerIndex + 1) + ' / ' + viewerPhotos.length : '';
        document.querySelectorAll('#photoViewer .pv-prev, #photoViewer .pv-next').forEach(function (b) { b.hidden = viewerPhotos.length < 2; });
    }
    function openPhotoViewer(img) {
        viewerPhotos = Array.prototype.map.call(img.closest('.li-photo').querySelectorAll('img[data-photo-view]'), function (i) { return i.src; });
        viewerIndex = Math.max(0, viewerPhotos.indexOf(img.src));
        showViewerPhoto();
        document.getElementById('photoViewer').hidden = false;
    }
    function stepPhotoViewer(step) {
        viewerIndex = (viewerIndex + step + viewerPhotos.length) % viewerPhotos.length;
        showViewerPhoto();
    }
    function closePhotoViewer() {
        document.getElementById('photoViewer').hidden = true;
    }

    document.addEventListener('click', function (e) {
        var remove = e.target.closest('[data-photo-remove]');
        if (remove) {
            var strip = remove.closest('.li-photo');
            remove.closest('.ph').remove();
            refreshPhotoAdd(strip);
            return;
        }
        var img = e.target.closest('img[data-photo-view]');
        if (img) openPhotoViewer(img);
    });
    document.addEventListener('keydown', function (e) {
        if (document.getElementById('photoViewer').hidden) return;
        if (e.key === 'Escape') closePhotoViewer();
        if (e.key === 'ArrowRight' && viewerPhotos.length > 1) stepPhotoViewer(1);
        if (e.key === 'ArrowLeft' && viewerPhotos.length > 1) stepPhotoViewer(-1);
    });

    /* ---------- Attachments card ---------- */
    function attSize(b) {
        return b < 1048576 ? Math.max(1, Math.round(b / 1024)) + ' KB' : (b / 1048576).toFixed(1) + ' MB';
    }
    function refreshAttachmentsEmpty() {
        document.getElementById('attachmentEmpty').hidden = !!document.querySelector('#attachmentList li');
    }
    function addAttachmentRow(data) {
        var key = 'n' + Date.now() + Math.floor(Math.random() * 1000);
        var li = document.createElement('li');
        li.innerHTML = '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>'
            + '<span><a target="_blank" rel="noopener" data-attachment-window></a></span><small></small>'
            + '<a class="fd-view" target="_blank" rel="noopener" data-attachment-window title="View"><svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg></a>'
            + '<button type="button" class="att-remove" data-att-remove title="Remove attachment"><svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg></button>';
        var link = li.querySelector('a');
        link.href = data.url;
        link.textContent = data.name;
        li.querySelector('.fd-view').href = data.url;
        li.querySelector('.fd-view').setAttribute('aria-label', 'View ' + data.name);
        li.querySelector('small').textContent = attSize(data.size);
        li.querySelector('.att-remove').setAttribute('aria-label', 'Remove ' + data.name);
        ['path', 'name', 'size'].forEach(function (field) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'attachments[' + key + '][' + field + ']';
            input.value = data[field];
            li.appendChild(input);
        });
        document.getElementById('attachmentList').appendChild(li);
        refreshAttachmentsEmpty();
    }
    function uploadAttachment(file) {
        if (file.size > 20 * 1024 * 1024) {
            alert(file.name + ' is larger than 20 MB.');
            return Promise.resolve();
        }
        var pending = document.createElement('li');
        pending.className = 'att-pending';
        pending.textContent = 'Uploading ' + file.name + '…';
        document.getElementById('attachmentList').appendChild(pending);
        refreshAttachmentsEmpty();
        var body = new FormData();
        body.append('file', file);
        return fetch("{{ route('quotations.attachment') }}", {
            method: 'POST',
            body: body,
            headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json' }
        })
            .then(function (res) { return res.ok ? res.json() : Promise.reject(res); })
            .then(function (data) { addAttachmentRow(data); })
            .catch(function () { alert(file.name + ' could not be uploaded. Please try again.'); })
            .finally(function () { pending.remove(); refreshAttachmentsEmpty(); });
    }
    document.addEventListener('change', function (e) {
        if (e.target.id !== 'attachmentInput' || !e.target.files.length) return;
        var files = Array.prototype.slice.call(e.target.files);
        e.target.value = ''; // the upload box shows the uploaded list below instead of the picked files
        files.reduce(function (chain, file) { return chain.then(function () { return uploadAttachment(file); }); }, Promise.resolve());
    });
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-att-remove]');
        if (!btn) return;
        btn.closest('li').remove();
        refreshAttachmentsEmpty();
    });

    function removeRow(btn) {
        var tr = btn.closest('.item-row');
        var tbody = document.getElementById('itemsBody');
        if (tbody.querySelectorAll('.item-row').length > 1) {
            groupRowsFor(tr).forEach(function (row) { row.remove(); });
            reindexAndRenumber();
            calcTotals();
        } else {
            alert('Quotation must contain at least one line item.');
        }
    }

    function calcRow(input) {
        var tr = input.closest('.item-row');
        var kind = tr.dataset.kind || 'priced';
        tr.querySelector('.li-total b').textContent = kind === 'priced'
            ? money(rowAmount(tr))
            : (kind === 'note' ? '—' : kind.charAt(0).toUpperCase() + kind.slice(1));
        calcTotals();
    }

    // grand totals, plus each section heading's subtotal (its priced rows up to the next heading)
    function calcTotals() {
        var subtotal = 0;
        var sectionCell = null, sectionSum = 0;
        function closeSection() {
            if (sectionCell) sectionCell.textContent = money(sectionSum);
        }
        document.querySelectorAll('#itemsBody > tr').forEach(function (tr) {
            if (tr.classList.contains('section-row')) {
                closeSection();
                sectionCell = tr.querySelector('.sec-subtotal b');
                sectionSum = 0;
            } else if (tr.classList.contains('item-row')) {
                var amount = rowAmount(tr);
                subtotal += amount;
                sectionSum += amount;
            }
        });
        closeSection();

        var discVal = parseFloat(document.getElementById('discountValue').value) || 0;
        var discType = document.getElementById('discountType').value;
        var discountAmount = 0;
        if (discType === 'pct') {
            discountAmount = subtotal * (discVal / 100);
        } else {
            discountAmount = Math.min(subtotal, discVal);
        }

        var taxable = Math.max(0, subtotal - discountAmount);
        var vatRate = parseFloat(document.getElementById('taxRate').value) || 0;
        var vatAmount = taxable * vatRate;
        var grandTotal = taxable + vatAmount;

        document.getElementById('sumSubtotal').textContent = 'AED ' + subtotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('sumDiscount').textContent = 'AED ' + discountAmount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('sumTaxable').textContent = 'AED ' + taxable.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('sumVat').textContent = 'AED ' + vatAmount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('sumGrandTotal').textContent = 'AED ' + grandTotal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Auto-Save Endpoint Hook (supports drafts, revision-required, pending editable quotes, and new quotations)
    @if(!$isReadOnly)
    var isAutosaving = false;
    var activeSavePromise = null;
    var currentQuoteId = {{ $quote ? $quote->id : 'null' }};
    var currentAutosaveUrl = "{{ $quote ? route('quotations.autosave', $quote) : '' }}";
    var currentUpdateUrl = "{{ $quote ? route('quotations.update', $quote) : '' }}";
    var storeUrl = "{{ route('quotations.store') }}";

    function performAutoSave() {
        if (isAutosaving && activeSavePromise) return activeSavePromise;
        var form = document.getElementById('quoteMainForm');
        if (!form) return Promise.resolve();

        var isNew = !currentQuoteId;
        var url = isNew ? storeUrl : currentAutosaveUrl;
        var formData = new FormData(form);

        if (!isNew) {
            formData.append('_method', 'POST');
        }

        isAutosaving = true;
        var autoEl = document.getElementById('autosave');
        if (autoEl) autoEl.textContent = 'Saving...';

        activeSavePromise = fetch(url, {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': window.csrfToken,
                'Accept': 'application/json'
            }
        })
        .then(function(res) {
            if (!res.ok) throw new Error('Autosave response not OK (' + res.status + ')');
            return res.json();
        })
        .then(function(data) {
            if (data.success) {
                if (isNew && (data.quote_id || data.quotation?.id)) {
                    currentQuoteId = data.quote_id || data.quotation.id;
                    var qNum = data.quote_number || data.quotation.quote_number;
                    currentAutosaveUrl = data.autosave_url || ('/quotations/' + currentQuoteId + '/autosave');
                    currentUpdateUrl = data.update_url || ('/quotations/' + currentQuoteId);

                    form.action = currentUpdateUrl;
                    if (!form.querySelector('input[name="_method"]')) {
                        var methodInput = document.createElement('input');
                        methodInput.type = 'hidden';
                        methodInput.name = '_method';
                        methodInput.value = 'PUT';
                        form.appendChild(methodInput);
                    }
                    var leadInput = form.querySelector('input[name="lead_id"]');
                    if (leadInput) leadInput.remove();

                    if (window.history && window.history.replaceState) {
                        window.history.replaceState(null, '', '{{ route('quotations.builder') }}?id=' + currentQuoteId);
                    }

                    var qNumEl = document.getElementById('qLeadQuoteNumber');
                    if (qNumEl) qNumEl.textContent = qNum || 'Generated when sent';

                    var pageTitle = document.getElementById('qPageHeadTitle');
                    if (pageTitle) pageTitle.textContent = qNum ? ('Quotation ' + qNum) : 'Draft Quotation';

                    document.title = (qNum ? ('Quotation ' + qNum) : 'Draft Quotation') + ' · Rich Mount Business Suite';

                    var pillEl = document.getElementById('qDraftStatusPill');
                    if (pillEl) pillEl.innerHTML = '<i></i>Draft';
                }

                if (Array.isArray(data.histories)) {
                    var histList = document.getElementById('qHistoryList');
                    if (histList) {
                        if (!data.histories.length) {
                            histList.innerHTML = '<li class="empty-state">No revision history yet.</li>';
                        } else {
                            var frag = document.createDocumentFragment();
                            data.histories.forEach(function (h) {
                                var svgNs = 'http://www.w3.org/2000/svg';
                                var makeIcon = function (name) {
                                    var svg = document.createElementNS(svgNs, 'svg');
                                    svg.setAttribute('class', 'ic');
                                    svg.setAttribute('viewBox', '0 0 24 24');
                                    svg.setAttribute('aria-hidden', 'true');
                                    var use = document.createElementNS(svgNs, 'use');
                                    use.setAttribute('href', '#i-' + name);
                                    svg.appendChild(use);
                                    return svg;
                                };
                                var makeTime = function (cls, icon, style, fallback) {
                                    var wrap = document.createElement('span');
                                    wrap.className = 'lev-time ' + cls;
                                    var time = document.createElement('time');
                                    time.setAttribute('data-local-dt', style);
                                    if (h.created_at_iso) time.setAttribute('datetime', h.created_at_iso);
                                    time.textContent = (h.created_at_iso && window.formatLocalDateTime)
                                        ? window.formatLocalDateTime(h.created_at_iso, style)
                                        : fallback;
                                    wrap.appendChild(makeIcon(icon));
                                    wrap.appendChild(time);
                                    return wrap;
                                };

                                var li = document.createElement('li');
                                li.className = 'lev';

                                var avatar = document.createElement('span');
                                avatar.setAttribute('aria-hidden', 'true');
                                if (h.user_initials) {
                                    avatar.className = 'tb-avatar lev-avatar';
                                    if (h.user_role) avatar.setAttribute('data-role', h.user_role);
                                    avatar.textContent = h.user_initials;
                                } else {
                                    avatar.className = 'lev-avatar lev-system';
                                    avatar.appendChild(makeIcon('settings'));
                                }

                                var body = document.createElement('div');
                                body.className = 'lev-body';
                                var top = document.createElement('div');
                                top.className = 'lev-top';
                                var who = document.createElement('strong');
                                who.className = 'lev-who';
                                who.textContent = h.user || 'System';
                                var when = document.createElement('span');
                                when.className = 'lev-when';
                                var shortParts = (h.created_at_short || '').split(' · ');
                                when.appendChild(makeTime('lev-date', 'calendar', 'date', shortParts[0] || ''));
                                when.appendChild(makeTime('lev-clock', 'clock', 'time', shortParts[1] || ''));
                                top.appendChild(who);
                                top.appendChild(when);

                                var text = document.createElement('p');
                                text.className = 'lev-text';
                                text.textContent = h.text || '';

                                body.appendChild(top);
                                body.appendChild(text);
                                li.appendChild(avatar);
                                li.appendChild(body);
                                frag.appendChild(li);
                            });
                            histList.replaceChildren(frag);
                        }
                    }
                }

                if (autoEl && (data.saved_at_iso || data.saved_at || data.auto_saved_at)) {
                    const savedText = (data.saved_at_iso && window.formatLocalDateTime && window.formatLocalDateTime(data.saved_at_iso, 'time_sec'))
                        || data.saved_at
                        || data.auto_saved_at;
                    autoEl.textContent = 'Auto-saved at ' + savedText;
                }
            }
        })
        .catch(function(err) {
            console.warn('Auto-save skipped:', err);
            if (autoEl) autoEl.textContent = '';
        })
        .finally(function() {
            isAutosaving = false;
            activeSavePromise = null;
        });

        return activeSavePromise;
    }

    // Auto-save every 30 seconds
    setInterval(performAutoSave, 30000);

    // Also debounced auto-save 3 seconds after user changes line items or form fields
    var autoSaveDebounceTimer = null;
    function triggerDebouncedAutosave() {
        if (autoSaveDebounceTimer) clearTimeout(autoSaveDebounceTimer);
        autoSaveDebounceTimer = setTimeout(performAutoSave, 3000);
    }

    var quoteFormEl = document.getElementById('quoteMainForm');
    if (quoteFormEl) {
        quoteFormEl.addEventListener('input', triggerDebouncedAutosave);
        quoteFormEl.addEventListener('change', triggerDebouncedAutosave);
    }
    @endif

    // "Submit for Approval" asks first: checks the form, shows the live grand total and VAT, then saves + submits
    function openSubmitConfirm() {
        var form = document.getElementById('quoteMainForm');
        if (form && form.reportValidity && !form.reportValidity()) return;
        calcTotals();
        document.getElementById('submitConfirmTotal').textContent = document.getElementById('sumGrandTotal').textContent;
        document.getElementById('submitConfirmVat').textContent = document.getElementById('sumVat').textContent;
        document.getElementById('submitConfirmModal').style.display = 'grid';
    }
    function closeSubmitConfirm() {
        document.getElementById('submitConfirmModal').style.display = 'none';
    }
    document.addEventListener('keydown', function (e) {
        var m = document.getElementById('submitConfirmModal');
        if (e.key === 'Escape' && m && m.style.display !== 'none') closeSubmitConfirm();
    });

    function openRejectModal() {
        var modal = document.getElementById('rejectModal');
        if (modal) {
            modal.style.display = 'grid';
            modal.classList.add('open');
            var reason = document.getElementById('rejectReason');
            if (reason) reason.focus();
        }
    }
    function closeRejectModal() {
        var modal = document.getElementById('rejectModal');
        if (modal) {
            modal.classList.remove('open');
            modal.style.display = 'none';
        }
    }

    function openApproveModal() {
        calcTotals();
        var modal = document.getElementById('approveModal');
        var totalEl = modal ? modal.querySelector('.confirm-text b') : null;
        var liveTotalEl = document.getElementById('sumGrandTotal');
        if (totalEl && liveTotalEl) {
            totalEl.textContent = liveTotalEl.textContent;
        }
        if (modal) {
            modal.style.display = 'grid';
            modal.classList.add('open');
        }
    }
    function submitApproveForm(e, approveForm) {
        if (typeof performAutoSave !== 'function') return true;
        e.preventDefault();
        var btn = approveForm.querySelector('button[type="submit"]');
        if (btn) btn.disabled = true;
        Promise.resolve(performAutoSave()).finally(function () {
            approveForm.submit();
        });
        return false;
    }
    function closeApproveModal() {
        var modal = document.getElementById('approveModal');
        if (modal) {
            modal.classList.remove('open');
            modal.style.display = 'none';
        }
    }

    function openAwardModal() {
        var modal = document.getElementById('awardModal');
        if (modal) {
            modal.style.display = 'grid';
            modal.classList.add('open');
        }
    }
    function closeAwardModal() {
        var modal = document.getElementById('awardModal');
        if (modal) {
            modal.classList.remove('open');
            modal.style.display = 'none';
        }
    }

    function openCreateProjectModal() {
        var modal = document.getElementById('createProjectModal');
        if (modal) {
            modal.style.display = 'grid';
            modal.classList.add('open');
        }
    }
    // Work Authorization "Purchase Order received": PO Number, Date, Value and Document must all be filled in
    function syncPoRequirement() {
        var select = document.getElementById('projectAuthorizationStatus');
        if (!select) return;
        var required = select.value === 'po_received';
        document.querySelectorAll('#createProjectModal [data-po-field]').forEach(function (input) {
            input.required = required;
            if (input.id === 'projectPoNumber') input.placeholder = required ? 'e.g. PO-2026-4471' : 'Optional — e.g. PO-2026-4471';
        });
        document.querySelectorAll('#createProjectModal [data-po-label]').forEach(function (label) {
            label.classList.toggle('req', required);
        });
    }
    document.addEventListener('DOMContentLoaded', syncPoRequirement);

    function closeCreateProjectModal() {
        var modal = document.getElementById('createProjectModal');
        if (modal) {
            modal.classList.remove('open');
            modal.style.display = 'none';
        }
    }
    @if($errors->hasAny(['name', 'branch_id', 'lead_id', 'quotation_id', 'engineer_id', 'contract_value', 'work_authorization', 'client_po_number', 'client_po_date', 'client_po_amount', 'po_file', 'project_documents', 'description']))
    openCreateProjectModal();
    @endif

    function openSendModal() {
        var modal = document.getElementById('sendModal');
        if (modal) modal.style.display = 'grid';
    }
    function closeSendModal() {
        var modal = document.getElementById('sendModal');
        if (modal) modal.style.display = 'none';
    }

    function openCloneModal() {
        var modal = document.getElementById('cloneModal');
        if (modal) {
            modal.style.display = 'grid';
            modal.classList.add('open');
        }
    }
    function closeCloneModal() {
        var modal = document.getElementById('cloneModal');
        if (modal) {
            modal.classList.remove('open');
            modal.style.display = 'none';
        }
    }

    function openReopenModal() {
        var modal = document.getElementById('reopenModal');
        if (modal) {
            modal.style.display = 'grid';
            modal.classList.add('open');
        }
    }
    function closeReopenModal() {
        var modal = document.getElementById('reopenModal');
        if (modal) {
            modal.classList.remove('open');
            modal.style.display = 'none';
        }
    }
    function enableQuoteEditing() {
        openReopenModal();
    }

    var revisedScopeInput = document.getElementById('revisedScopeDocuments');
    var revisedScopeDropZone = document.getElementById('revisedScopeDropZone');
    var revisedScopeFileList = document.getElementById('revisedScopeFileList');
    var clearRevisedScopeDocuments = document.getElementById('clearRevisedScopeDocuments');
    function renderRevisedScopeFiles() {
        if (!revisedScopeInput || !revisedScopeFileList || !clearRevisedScopeDocuments) return;
        revisedScopeFileList.replaceChildren();
        Array.prototype.forEach.call(revisedScopeInput.files, function (file) {
            var row = document.createElement('li');
            row.innerHTML = '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg><span></span><small></small>';
            row.querySelector('span').textContent = file.name;
            row.querySelector('small').textContent = attSize(file.size);
            revisedScopeFileList.appendChild(row);
        });
        clearRevisedScopeDocuments.hidden = revisedScopeInput.files.length === 0;
    }
    if (revisedScopeInput) {
        revisedScopeInput.addEventListener('change', function () {
            renderRevisedScopeFiles();
        });
    }
    if (clearRevisedScopeDocuments && revisedScopeInput) {
        clearRevisedScopeDocuments.addEventListener('click', function () {
            revisedScopeInput.value = '';
            renderRevisedScopeFiles();
        });
    }
    if (revisedScopeDropZone && revisedScopeInput) {
        ['dragenter', 'dragover'].forEach(function (eventName) {
            revisedScopeDropZone.addEventListener(eventName, function (event) {
                event.preventDefault();
                revisedScopeDropZone.classList.add('drag');
            });
        });
        ['dragleave', 'drop'].forEach(function (eventName) {
            revisedScopeDropZone.addEventListener(eventName, function (event) {
                event.preventDefault();
                revisedScopeDropZone.classList.remove('drag');
                if (eventName === 'drop' && event.dataTransfer) {
                    revisedScopeInput.files = event.dataTransfer.files;
                    renderRevisedScopeFiles();
                }
            });
        });
    }

    /* ---------- PDF preview / download / print (QuotationController::previewPdf) ---------- */
    // the server renders the form exactly as it is on screen, saved or not, so the preview follows every edit
    var previewUrl = "{{ route('quotations.preview-pdf') }}";
    // phones get a readable web page of the same quotation: an A4 PDF is too small there, and many cannot show one in a popup
    var phonePreview = window.matchMedia('(max-width: 768px)');
    var previewObjectUrl = null;
    var previewRequest = 0;

    function previewFormData(download) {
        var form = document.getElementById('quoteMainForm');
        var data = new FormData(form);
        data.delete('_method');
        data.delete('submit_for_approval');
        var savedId = typeof currentQuoteId !== 'undefined' ? currentQuoteId : {{ $quote ? $quote->id : 'null' }};
        if (savedId) {
            data.set('quotation_id', savedId);
            data.delete('lead_id');
        } else {
            data.set('lead_id', '{{ $lead->id }}');
        }
        var mode = document.querySelector('input[name="previewMode"]:checked');
        data.set('preview_output', mode ? mode.value : document.getElementById('outputType').value);
        if (download) data.set('download', '1');
        else if (phonePreview.matches) data.set('on_screen', '1');
        return data;
    }

    function fetchPdf(download) {
        return fetch(previewUrl, {
            method: 'POST',
            body: previewFormData(download),
            headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/pdf, application/json' }
        }).then(function (res) {
            if (res.ok) return res.blob();
            return res.json().catch(function () { return {}; }).then(function (data) {
                var errors = data.errors ? Object.values(data.errors).flat() : [];
                throw new Error(errors[0] || data.message || 'The PDF could not be created.');
            });
        });
    }

    // loads the PDF into the preview; resolves once the viewer has it (Print waits for this)
    function refreshPdfPreview() {
        var ticket = ++previewRequest;
        var loading = document.getElementById('pdfPreviewLoading');
        var frame = document.getElementById('pdfPreviewFrame');
        loading.hidden = false;
        loading.textContent = phonePreview.matches ? 'Loading preview…' : 'Rendering PDF…';
        return fetchPdf(false)
            .then(function (blob) {
                if (ticket !== previewRequest) return;
                if (previewObjectUrl) URL.revokeObjectURL(previewObjectUrl);
                previewObjectUrl = URL.createObjectURL(blob);
                return new Promise(function (resolve) {
                    frame.onload = function () { resolve(); };
                    frame.src = previewObjectUrl;
                    loading.hidden = true;
                });
            })
            .catch(function (err) {
                if (ticket !== previewRequest) return;
                loading.textContent = err.message;
            });
    }

    function openQuotePreviewModal() {
        var m = document.getElementById('quotePreviewModal');
        if (!m) return Promise.resolve();
        // the preview starts from the quotation's own output mode
        var mode = document.querySelector('input[name="previewMode"][value="' + document.getElementById('outputType').value + '"]');
        if (mode) mode.checked = true;
        m.style.display = 'grid';
        return refreshPdfPreview();
    }

    function closeQuotePreviewModal() {
        var m = document.getElementById('quotePreviewModal');
        if (m) m.style.display = 'none';
    }

    function downloadPdf() {
        fetchPdf(true)
            .then(function (blob) {
                var link = document.createElement('a');
                link.href = URL.createObjectURL(blob);
                var number = document.getElementById('qLeadQuoteNumber').textContent.trim();
                link.download = 'Quotation_' + (/[0-9]/.test(number) ? number.replace(/[^A-Za-z0-9-]+/g, '_') : 'draft') + '.pdf';
                document.body.appendChild(link);
                link.click();
                setTimeout(function () { URL.revokeObjectURL(link.href); link.remove(); }, 1000);
            })
            .catch(function (err) { alert(err.message); });
    }

    function printPdf() {
        var modal = document.getElementById('quotePreviewModal');
        var ready = modal.style.display === 'grid' && previewObjectUrl ? Promise.resolve() : openQuotePreviewModal();
        ready.then(function () {
            var frame = document.getElementById('pdfPreviewFrame');
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (e) {
                window.open(previewObjectUrl, '_blank'); // viewers that block printing from the page: print from the tab
            }
        });
    }

    // Auto-open preview modal if requested in URL parameter (?preview=1)
    document.addEventListener('DOMContentLoaded', function() {
        if (window.location.search.indexOf('preview=1') !== -1) {
            openQuotePreviewModal();
        }
    });

    // Forward mouse-wheel scroll from fixed timeline bar and summary sidebar to content
    document.addEventListener('DOMContentLoaded', function() {
        var main = document.querySelector('.q-main');
        var bar = document.querySelector('.status-bar');
        var side = document.querySelector('.q-side');
        if (main && bar) {
            bar.addEventListener('wheel', function(e) {
                main.scrollTop += e.deltaY;
            }, { passive: true });
        }
        if (main && side) {
            side.addEventListener('wheel', function(e) {
                if (side.scrollHeight <= side.clientHeight) {
                    main.scrollTop += e.deltaY;
                }
            }, { passive: true });
        }
    });
</script>
@endsection

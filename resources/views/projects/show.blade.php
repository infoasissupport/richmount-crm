@extends('layouts.app')

@section('title', $project->project_number . ' · Project')
@section('page_id', 'project')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <a class="crumb" href="{{ route('projects.index') }}">Projects</a>
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">{{ $project->project_number }}</span>
@endsection

@section('content')
<section class="page-head project-detail-head" id="pageHead">
    <div>
        @include('partials.page-back')
        {{-- status badge beside the title, as on the quotation page --}}
        <div class="q-title-row">
            <h1>{{ $project->project_number }}</h1>
            <span class="pill pill-{{ $project->statusTone() }}"><i></i>{{ $project->statusLabel() }}</span>
        </div>
    </div>

    <div class="page-actions">
        {{-- Add / Edit PO button --}}
        @can('projects.open')
            @if(!$project->hasClientPo() && $project->status !== 'closed')
            <button class="btn btn-act btn-act-po" type="button" onclick="openRecordPoModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-plus"/></svg>
                Add PO
            </button>
            @elseif($project->status !== 'closed')
            <button class="btn btn-act btn-act-po" type="button" onclick="openRecordPoModal()" title="Update Client PO">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                Edit PO
            </button>
            @endif
        @endcan

        {{-- Open Project without PO if in popending --}}
        @if($project->status === 'popending')
            @can('projects.open')
            <form action="{{ route('projects.open', $project) }}" method="POST" style="display:inline;">
                @csrf
                <button class="btn btn-primary" type="submit" title="Open project now (Client PO to follow)">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Open Project
                </button>
            </form>
            @endcan
        @endif

        {{-- Start Work --}}
        @if(in_array($project->status, ['popending', 'open']))
            @can('projects.edit')
            <form action="{{ route('projects.start-work', $project) }}" method="POST" style="display:inline;">
                @csrf
                <button class="btn btn-act btn-act-start" type="submit" title="Start work on site">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-hard-hat"/></svg>
                    Start Work
                </button>
            </form>
            @endcan
        @endif

        {{-- In Progress actions: Complete Work & Put On Hold --}}
        @if($project->status === 'inprogress')
            @can('projects.edit')
            <button class="btn btn-act btn-act-hold" type="button" onclick="openHoldModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-clock"/></svg>
                Put On Hold
            </button>
            <button class="btn btn-primary" type="button" onclick="openCompleteModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
                Complete Work
            </button>
            @endcan

        @endif

        {{-- On Hold action: Resume Work --}}
        @if($project->status === 'onhold')
            @can('projects.edit')
            <form action="{{ route('projects.resume-work', $project) }}" method="POST" style="display:inline;">
                @csrf
                <button class="btn btn-primary" type="submit">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
                    Resume Work
                </button>
            </form>
            @endcan
        @endif

        {{-- Completed action: Final Invoice --}}
        @if($project->status === 'completed')
            @can('invoices.create')
            <button class="btn btn-primary" type="button" onclick="openInvoiceModal(true)">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-invoice"/></svg>
                Create Final Invoice
            </button>
            @endcan
        @endif

        {{-- Add Project Expense --}}
        @if($project->canRecordExpenses())
        @can('expenses.create')
        <button class="btn btn-act btn-act-expense" type="button" onclick="openExpenseModal({{ $project->id }})">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-wallet"/></svg>
            Add Expense
        </button>
        @endcan
        @endif

        @if($project->status === 'inprogress')
            @can('invoices.create')
            <button class="btn btn-act btn-act-invoice" type="button" onclick="openInvoiceModal(false)">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-invoice"/></svg>
                Progress Invoice
            </button>
            @endcan
        @endif

        {{-- Vendor PO --}}
        <button class="btn btn-act btn-act-vendor" type="button" onclick="openVendorPoModal()">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
            Vendor PO
        </button>
    </div>
</section>

<div class="dash-scroll">
    {{-- Stepper (7 steps matching prototype) --}}
    @php
        $steps = ['awarded', 'popending', 'open', 'inprogress', 'completed', 'invoicepending', 'closed'];
        $currentStep = $project->status === 'onhold' ? 'inprogress' : $project->status;
        $currentIndex = array_search($currentStep, $steps);
        if ($currentIndex === false) $currentIndex = 1;
    @endphp
    <section class="card status-bar">
        <ol class="stepper wide" id="projStepper">
            <li class="{{ $currentIndex > 0 ? 'done' : ($currentIndex === 0 ? 'current' : '') }}">
                <span>{!! $currentIndex > 0 ? '<svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>' : '1' !!}</span>
                <em class="st-label">Awarded</em>
            </li>
            <li class="{{ $currentIndex > 1 ? 'done' : ($currentIndex === 1 ? 'current' : '') }}">
                <span>{!! $currentIndex > 1 ? '<svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>' : '2' !!}</span>
                <em class="st-label">PO Pending</em>
            </li>
            <li class="{{ $currentIndex > 2 ? 'done' : ($currentIndex === 2 ? 'current' : '') }}">
                <span>{!! $currentIndex > 2 ? '<svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>' : '3' !!}</span>
                <em class="st-label">Open</em>
            </li>
            <li class="{{ $currentIndex > 3 ? 'done' : ($currentIndex === 3 ? ($project->status === 'onhold' ? 'current warn' : 'current') : '') }}">
                <span>{!! $currentIndex > 3 ? '<svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>' : '4' !!}</span>
                <em class="st-label">In Progress</em>
            </li>
            <li class="{{ $currentIndex > 4 ? 'done' : ($currentIndex === 4 ? 'current' : '') }}">
                <span>{!! $currentIndex > 4 ? '<svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>' : '5' !!}</span>
                <em class="st-label">Work Completed</em>
            </li>
            <li class="{{ $currentIndex > 5 ? 'done' : ($currentIndex === 5 ? 'current' : '') }}">
                <span>{!! $currentIndex > 5 ? '<svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>' : '6' !!}</span>
                <em class="st-label">Invoice Pending</em>
            </li>
            <li class="{{ $currentIndex >= 6 ? 'done' : '' }}">
                <span>{!! $currentIndex >= 6 ? '<svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>' : '7' !!}</span>
                <em class="st-label">Closed</em>
            </li>
        </ol>
    </section>

    {{-- Status banner (same style as the quotation page): colour, icon, title, next step and a tag per status;
         statuses waiting on someone pulse softly --}}
    @php
        $poPending = ! $project->hasClientPo();
        $poNote = $poPending ? ' Add the client PO once it is received.' : '';
        $banner = match ($project->status) {
            'popending' => ['amber', 'file-plus', 'Waiting for client PO', 'You can open the project and begin work now, and add the client PO whenever it arrives.', 'PO Pending', true],
            'open' => ['blue', 'briefcase', 'Project open', 'Expenses can now be recorded. Start work when the site mobilises.'.$poNote, $poPending ? 'PO Pending' : 'Open', $poPending],
            'inprogress' => ['violet', 'hard-hat', 'Work in progress', 'Submit the work completion report when the works are handed over.'.$poNote, $poPending ? 'PO Pending' : 'In Progress', $poPending],
            'onhold' => ['rose', 'alert', 'Project on hold', ($project->hold_reason ?: 'Awaiting client instructions.').' Expenses are blocked until work resumes.', 'On Hold', true],
            'completed' => ['amber', 'file-text', 'Work completed', 'The Accountant must now raise the final invoice.', 'Invoice Due', true],
            'invoicepending' => ['violet', 'receipt', 'Final invoice raised', 'Submit the payment receipt to close the project.', 'Payment Pending', true],
            'closed' => ['green', 'check-circle', 'Project closed', 'Officially closed on '.($project->closed_at ? $project->closed_at->format('d M Y') : 'settlement').' after final invoice settlement.', 'Closed', false],
            default => ['blue', 'info', 'Project active', 'Work on this project can continue.', 'Active', false],
        };
        [$bannerTone, $bannerIcon, $bannerTitle, $bannerText, $bannerTag, $bannerLive] = $banner;
    @endphp
    <div @class(['q-banner', 'q-banner-'.$bannerTone, 'is-live' => $bannerLive]) role="status">
        <span class="q-banner-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $bannerIcon }}"/></svg></span>
        <span class="q-banner-body">
            <strong>{{ $bannerTitle }}</strong>
            <span>{{ $bannerText }}</span>
        </span>
        <span class="q-banner-tag"><i></i>{{ $bannerTag }}</span>
    </div>

    {{-- Project Stats KPIs (hidden from estimation users) --}}
    @php
        $totalInvoiced = $projectTotals['total_invoiced'];
        $totalExpenses = $projectTotals['total_expenses'];
    @endphp
    @unless(auth()->user()->isEstimation())
    <section class="kpi-grid four value-colored" id="projStats">
        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($project->contract_value, 2) }}</span>
            <span class="kpi-label">PO / Contract Value</span>
            <span class="kpi-note">{{ $project->client_po_number ? 'PO #' . $project->client_po_number : 'Awaiting PO' }}</span>
        </div>

        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($totalExpenses, 2) }}</span>
            <span class="kpi-label">Project Expenses</span>
            <span class="kpi-note">Petty cash & site expenses</span>
        </div>

        <div class="kpi static">
            <span class="kpi-value">AED {{ number_format($totalInvoiced, 2) }}</span>
            <span class="kpi-label">Invoiced</span>
            <span class="kpi-note">{{ $project->contract_value > 0 ? round(($totalInvoiced / $project->contract_value) * 100, 1) . '% billed' : '0%' }}</span>
        </div>

        <div class="kpi static">
            <span class="kpi-value">{{ $projectTotals['sent_invoice_count'] }}</span>
            <span class="kpi-label">Pending Invoices</span>
            <span class="kpi-note">Awaiting client payment</span>
        </div>
    </section>
    @endunless

    {{-- Detail Grid: Left (KV), Right (Description & Docs) --}}
    <div class="detail-grid" >
        <section class="card">
            <header class="card-head">
                <h2>
                    Project Details
                </h2>
                <span class="pill pill-{{ $project->statusTone() }}">{{ $project->statusLabel() }}</span>
            </header>

            <dl class="kv" id="projKv">
                <dt>Project Number</dt>
                <dd><b>{{ $project->project_number }}</b></dd>

                <dt>Project Name</dt>
                <dd><b>{{ $project->name }}</b></dd>

                <dt>Customer</dt>
                <dd><b>{{ $project->client_name }}</b></dd>

                <dt>Quotation</dt>
                <dd>
                    @if($project->quotation)
                        @can('view', $project->quotation)
                        <a href="{{ route('quotations.builder', ['id' => $project->quotation->id]) }}" style="color: var(--primary); text-decoration: none; font-weight: 600;">
                            {{ $project->quotation->quote_number }}
                        </a>
                        @else
                        {{ $project->quotation->quote_number }}
                        @endcan
                    @else
                        &mdash;
                    @endif
                </dd>

                <dt>Lead</dt>
                <dd>
                    @if($project->lead)
                        @can('view', $project->lead)
                        <a href="{{ route('leads.show', $project->lead) }}" style="color: var(--primary); text-decoration: none;">
                            {{ $project->lead->lead_number }}
                        </a>
                        @else
                        {{ $project->lead->lead_number }}
                        @endcan
                    @else
                        &mdash;
                    @endif
                </dd>

                <dt>Branch</dt>
                <dd><span class="pill pill-gray">{{ $project->branch->name }}</span></dd>

                <dt>Project Engineer</dt>
                <dd>{{ $project->assignedEngineer?->name ?? 'Unassigned' }}</dd>

                <dt>Client PO Number</dt>
                {{-- PO number (or a PO Pending badge) with a matching-height Add / Edit PO button on one line --}}
                <dd class="po-inline">
                    @if($project->client_po_number)
                        <span class="po-inline-number">{{ $project->client_po_number }}</span>
                    @else
                        <span class="pill pill-amber"><i></i>PO Pending</span>
                    @endif
                    @can('projects.open')
                        @if($project->status !== 'closed')
                            <button type="button" class="btn btn-act btn-act-po po-inline-btn" onclick="openRecordPoModal()">
                                <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $project->hasClientPo() ? 'edit' : 'plus' }}"/></svg>
                                {{ $project->hasClientPo() ? 'Edit PO' : 'Add PO' }}
                            </button>
                        @endif
                    @endcan
                </dd>

                <dt>Client PO Date</dt>
                <dd>{{ $project->client_po_date ? $project->client_po_date->format('d M Y') : '—' }}</dd>

                <dt>Start Date</dt>
                <dd>{{ $project->start_date ? $project->start_date->format('d M Y') : '—' }}</dd>

                <dt>Work Completed</dt>
                <dd>{{ $project->actual_end_date ? $project->actual_end_date->format('d M Y') : '—' }}</dd>

                <dt>Closed</dt>
                <dd>{{ $project->closed_at ? $project->closed_at->format('d M Y') : '—' }}</dd>

                <dt>Zoho Books</dt>
                <dd>
                    @if($project->zoho_project_id && !str_starts_with($project->zoho_project_id, 'zh_prj_'))
                        <span class="pill pill-green">Synced ({{ $project->zoho_project_id }})</span>
                    @elseif($project->zoho_project_id)
                        <span class="pill pill-blue">{{ $project->zoho_project_id }}</span>
                    @else
                        <span class="pill pill-amber">Pending Sync</span>
                    @endif
                </dd>
            </dl>
        </section>

        <section class="card">
            <header class="card-head">
                <h2>
                    Description &amp; Documents
                </h2>
            </header>

            <p class="notes" style="font-size: 12px; margin-bottom: 15px;">{{ trim((string) $project->description) ?: 'No detailed scope notes recorded.' }}</p>

            @if($project->completion_report)
                <div class="dr-section" style="margin-bottom: 15px; background: #fafafa; padding: 10px; border-radius: 4px; border-left: 3px solid var(--primary);">
                    <h5 style="margin: 0 0 5px 0; font-size: 11px; text-transform: uppercase; color: var(--primary);">Work Completion Report</h5>
                    <p class="notes" style="margin: 0; font-size: 11.5px;">{{ $project->completion_report }}</p>

                    @if($project->latestWorkCompletionCertificate)
                        @php $wcc = $project->latestWorkCompletionCertificate; @endphp
                        <div style="margin-top: 8px; display: flex; flex-wrap: wrap; gap: 6px;">
                            <a class="btn btn-ghost btn-sm" href="{{ route('wcc.view', $wcc) }}" target="_blank" data-preview="pdf" data-preview-title="Work Completion Report · {{ $wcc->certificate_number }}" data-preview-download="Work_Completion_Report_{{ $wcc->certificate_number }}.pdf" data-preview-download-url="{{ route('wcc.pdf', $wcc) }}">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                Work Completion Report ({{ $wcc->certificate_number }})
                            </a>
                            @can('projects.edit')
                                <button class="btn btn-ghost btn-sm" type="button" onclick="openCompleteModal(this)"
                                    data-wcc="{{ json_encode([
                                        'id' => $wcc->id,
                                        'action' => route('wcc.update', $wcc),
                                        'certificate_number' => $wcc->certificate_number,
                                        'completion_date' => $wcc->completion_date?->format('Y-m-d'),
                                        'certificate_date' => $wcc->certificate_date?->format('Y-m-d'),
                                        'property' => $wcc->property,
                                        'location' => $wcc->location,
                                        'work_summary' => $wcc->work_summary,
                                        'job_types' => $wcc->job_types ?? [],
                                        'job_type_other' => $wcc->job_type_other,
                                        'checklist' => $wcc->checklist ?? [],
                                        'scope_items' => $wcc->scope_items ?? [],
                                        'inspector_comments' => $wcc->inspector_comments,
                                        'work_description' => $wcc->work_description,
                                        'rm_representative_name' => $wcc->rm_representative_name,
                                        'client_representative_name' => $wcc->client_representative_name,
                                        'rm_manager_name' => $wcc->rm_manager_name,
                                        'client_manager_name' => $wcc->client_manager_name,
                                        'client_representative_title' => $wcc->client_representative_title,
                                        'photo_layout' => $wcc->photo_layout ?? 'grid',
                                        'retention_pct' => $wcc->retention_pct,
                                        'photo_count' => $wcc->photos()->count(),
                                    ]) }}">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                    Edit Report
                                </button>
                            @endcan
                        </div>
                    @endif
                </div>
            @endif

            <div class="dr-section">
                <h5 style="font-size: 11px; text-transform: uppercase; color: var(--muted); margin-bottom: 8px;">Documents</h5>
                <ul class="file-list" style="list-style: none; padding: 0; margin: 0; font-size: 11.5px;">
                    @if($project->client_po_file)
                        <li style="display: flex; align-items: center; gap: 8px; padding: 6px 0; border-bottom: 1px solid var(--border);">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
                            <a href="{{ asset('storage/' . $project->client_po_file) }}" target="_blank" rel="noopener" data-attachment-window style="color: var(--primary); text-decoration: none;">
                                Client PO Attachment ({{ $project->client_po_number }})
                            </a>
                        </li>
                    @endif

                    @forelse($project->documents as $doc)
                        <li style="display: flex; align-items: center; gap: 8px; padding: 6px 0; border-bottom: 1px solid var(--border);">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
                            <a href="{{ asset('storage/' . $doc->file_path) }}" target="_blank" rel="noopener" data-attachment-window style="color: var(--text); text-decoration: none;">
                                {{ $doc->file_name }}
                            </a>
                            <small style="color: var(--muted);">({{ $doc->kind }})</small>
                        </li>
                    @empty
                        @if(!$project->client_po_file)
                            <li style="color: var(--muted);">No documents attached yet.</li>
                        @endif
                    @endforelse
                </ul>
            </div>
        </section>
    </div>

    {{-- Purchase Orders Section (Vendor POs) --}}
    <section class="card" >
        <header class="card-head">
            <h2>
                Vendor Purchase Orders (POs)
            </h2>
            <button class="btn btn-primary btn-sm" type="button" onclick="openVendorPoModal()">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                New<span class="lbl-extra"> Vendor PO</span>
            </button>
        </header>

        <div class="table-wrap page">
            <table class="table" id="vpoList">
                <thead>
                    <tr>
                        <th>PO Number</th>
                        <th>Vendor / Supplier</th>
                        @include('partials.date-sort', ['sortKey' => 'po_issue_sort', 'sortPage' => 'vendor_pos_page', 'sortAnchor' => 'vpoList', 'sortLabel' => 'Issue Date', 'sortDefault' => 'none', 'sortClear' => ['po_delivery_sort']])
                        @include('partials.date-sort', ['sortKey' => 'po_delivery_sort', 'sortPage' => 'vendor_pos_page', 'sortAnchor' => 'vpoList', 'sortLabel' => 'Delivery Date', 'sortDefault' => 'none', 'sortClear' => ['po_issue_sort']])
                        <th>Status</th>
                        <th class="num">Amount (AED)</th>
                        <th class="ta-c">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($vendorPurchaseOrders as $vpo)
                        <tr>
                            <td class="strong vp-no">{{ $vpo->po_number }}</td>
                            <td class="vp-vendor"><b>{{ $vpo->vendor_name }}</b></td>
                            <td class="vp-date" data-label="Issued">{{ $vpo->po_date->format('d M Y') }}</td>
                            <td class="vp-delivery" data-label="Delivery">{{ $vpo->delivery_date ? $vpo->delivery_date->format('d M Y') : 'Standard' }}</td>
                            <td class="vp-status"><span class="pill pill-primary"><i></i>{{ ucfirst($vpo->status) }}</span></td>
                            <td class="num vp-amt"><b>{{ number_format($vpo->grand_total, 2) }}</b></td>
                            <td class="ta-c vp-act">
                                <a class="act view" href="{{ route('po.pdf', $vpo) }}" target="_blank" title="Download PO PDF">
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty">
                                No vendor purchase orders issued for this project.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $vendorPurchaseOrders->withQueryString()->links() }}
    </section>

    {{-- Expenses, invoices and timeline are hidden from estimation users --}}
    @unless(auth()->user()->isEstimation())
    {{-- Project Expenses Section --}}
    <section class="card" id="projExpenses" >
        <header class="card-head recent-head">
            <h2>
                Project Expenses
            </h2>
            {{-- same filter bar design as the Leads / Projects lists --}}
            <div class="head-actions">
            <form method="GET" action="{{ route('projects.show', $project) }}" class="recent-filters project-expense-filters">
                    @include('partials.keep-sort')
                @if(request()->filled('vendor_pos_page'))
                    <input type="hidden" name="vendor_pos_page" value="{{ request('vendor_pos_page') }}">
                @endif
                @if(request()->filled('project_invoices_page'))
                    <input type="hidden" name="project_invoices_page" value="{{ request('project_invoices_page') }}">
                @endif
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="expense_search" value="{{ $expenseSearch }}" placeholder="Search expenses..." aria-label="Search project expenses" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                    <select name="expense_status" aria-label="Filter expenses by status" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        @foreach(['pending' => 'Pending', 'approved' => 'Approved'] as $statusValue => $statusLabel)
                            <option value="{{ $statusValue }}" {{ $expenseStatus === $statusValue ? 'selected' : '' }}>{{ $statusLabel }}</option>
                        @endforeach
                    </select>
                </span>
            </form>
            @if($project->canRecordExpenses())
                @can('expenses.create')
                <button class="btn btn-primary btn-sm" type="button" onclick="openExpenseModal({{ $project->id }})">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                    Add Expense
                </button>
                @endcan
            @endif
            </div>
        </header>

        <div class="table-wrap page">
            <table class="table" id="pexList">
                <thead>
                    <tr>
                        <th>Expense No</th>
                        @include('partials.date-sort', ['sortKey' => 'project_expense_sort', 'sortPage' => 'project_expenses_page', 'sortAnchor' => 'pexList', 'sortDefault' => 'none'])
                        <th>Submitted By</th>
                        <th>Category</th>
                        <th>Vendor / Description</th>
                        <th>Type</th>
                        <th>Vehicle</th>
                        <th>Status</th>
                        <th class="num">Amount (AED)</th>
                        <th class="ta-c">Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($projectExpenses as $exp)
                        <tr @if($canViewExpenseDetails) class="clickable" title="Click to view {{ $exp->expense_number }}" data-expense-view='@json($exp->viewPayload())' onclick="if(!event.target.closest('a,button')) openExpenseViewModal(this)" @endif>
                            <td class="strong px-no">{{ $exp->expense_number }}</td>
                            <td class="px-date">{{ $exp->date->format('d M Y') }}</td>
                            <td class="px-who">
                                <b>{{ $exp->user->name }}</b>
                                <div class="px-sub">{{ $exp->user->role_label }}</div>
                            </td>
                            <td class="px-cat">{{ $exp->categoryLabel() }}</td>
                            <td class="px-vendor" title="{{ trim($exp->vendor_name . ($exp->description ? ' — ' . $exp->description : '')) }}">
                                <strong>{{ $exp->vendor_name }}</strong>
                                @if($exp->description)<div class="px-sub">{{ $exp->description }}</div>@endif
                            </td>
                            <td class="px-type">
                                <span class="pill pill-{{ match ($exp->type) { 'cash' => 'primary', 'credit_bill' => 'amber', default => 'purple' } }}">{{ $exp->paymentLabel() }}</span>
                            </td>
                            <td class="px-vehicle" data-label="Vehicle">{{ $exp->vehicle?->display_label ?? '—' }}</td>
                            <td class="px-status">
                                @php
                                    $eTone = match($exp->status) {
                                        'approved' => 'green',
                                        'rejected' => 'red',
                                        'void' => 'gray',
                                        default => 'warning'
                                    };
                                @endphp
                                <span class="pill pill-{{ $eTone }}">{{ ucfirst($exp->status) }}</span>
                            </td>
                            <td class="num px-amt"><b>{{ number_format($exp->grand_total, 2) }}</b></td>
                            <td class="ta-c px-act">
                                @if($exp->receipt_file)
                                    <a class="act view" href="{{ asset('storage/' . $exp->receipt_file) }}" target="_blank" rel="noopener" data-attachment-window title="View receipt">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
                                    </a>
                                @else
                                    <span style="color: var(--muted);">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="empty">
                                No site expenses recorded for this project yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $projectExpenses->withQueryString()->links() }}
    </section>

    {{-- Detail Grid: Invoices & Activity Timeline --}}
    <div class="detail-grid" >
        <section class="card" id="projInvoices">
            <header class="card-head">
                <h2>
                    Tax Invoices
                </h2>
                @can('invoices.create')
                <button class="btn btn-primary btn-sm" type="button" onclick="openInvoiceModal(false)">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                    New<span class="lbl-extra"> Invoice</span>
                </button>
                @endcan
            </header>

            <ul class="inv-cards">
                        @forelse($projectInvoices as $inv)
                            <li class="inv-card">
                                <div class="inv-card-top">
                                    <div>
                                        <strong class="inv-card-no">{{ $inv->invoice_number }}</strong>
                                        <small class="inv-card-meta">{{ $inv->invoice_date->format('d M Y') }} · {{ $inv->is_final ? 'Final' : 'Progress' }} invoice</small>
                                    </div>
                                    <span class="pill pill-{{ $inv->statusTone() }}">{{ ucfirst($inv->status) }}</span>
                                </div>
                                <dl class="inv-card-figs">
                                    <div><dt>Total</dt><dd><b>AED {{ number_format($inv->grand_total, 2) }}</b></dd></div>
                                    <div><dt>Balance</dt><dd class="{{ $inv->balance_due > 0 ? 'due' : 'clear' }}">AED {{ number_format($inv->balance_due, 2) }}</dd></div>
                                </dl>
                                <div class="inv-card-actions">
                                    <button class="act view" type="button" onclick="openInvoiceViewModal(this)" title="View Tax Invoice" aria-label="View {{ $inv->invoice_number }}"
                                        data-number="{{ $inv->invoice_number }}"
                                        data-view-url="{{ route('invoices.view', $inv) }}"
                                        data-pdf-url="{{ route('invoices.pdf', $inv) }}"
                                        data-edit-btn="invEdit{{ $inv->id }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    </button>
                                    @can('update', $inv)
                                    <button class="act edit" id="invEdit{{ $inv->id }}" type="button" onclick="openInvoiceEditModal(this)" title="Edit Tax Invoice" aria-label="Edit {{ $inv->invoice_number }}"
                                        data-invoice="{{ json_encode([
                                            'id' => $inv->id,
                                            'invoice_number' => $inv->invoice_number,
                                            'invoice_date' => $inv->invoice_date?->format('Y-m-d'),
                                            'due_date' => $inv->due_date?->format('Y-m-d'),
                                            'client_trn' => $inv->client_trn,
                                            'client_address' => $inv->client_address,
                                            'discount_amount' => (float) $inv->discount_amount,
                                            'vat_rate' => (float) $inv->vat_rate,
                                            'payment_terms' => $inv->payment_terms,
                                            'notes' => $inv->notes,
                                            'paid_amount' => (float) $inv->payments->sum('amount'),
                                            'items' => $inv->lineItems->map(fn ($li) => [
                                                'description' => $li->description,
                                                'quantity' => (float) $li->quantity,
                                                'unit' => $li->unit,
                                                'unit_price' => (float) $li->unit_price,
                                            ])->values(),
                                        ]) }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                    </button>
                                    @endcan
                                    <a class="act" href="{{ route('invoices.pdf', $inv) }}" title="Download Tax Invoice PDF" aria-label="Download {{ $inv->invoice_number }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
                                    </a>
                                    @can('pay', $inv)
                                        <button class="btn btn-soft btn-sm inv-card-pay" type="button" onclick="openPaymentModal({{ json_encode($inv) }})" title="Record Payment">
                                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-coins"/></svg>
                                            Record Payment
                                        </button>
                                    @endcan
                                </div>
                            </li>
                        @empty
                            <li class="inv-cards-empty">No invoices raised yet.</li>
                        @endforelse
            </ul>
            {{ $projectInvoices->withQueryString()->links() }}
        </section>

        {{-- Activity Timeline --}}
        <section class="card">
            <header class="card-head">
                <h2>
                    Activity Timeline
                </h2>
            </header>

            <ul class="events lead-events" id="projTimeline">
                @forelse($project->activities as $act)
                    @include('partials.timeline-entry', ['user' => $act->user, 'at' => $act->created_at, 'text' => $act->text])
                @empty
                    <li class="empty-state">No activity logged yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
    @endunless
</div>

@include('expenses.partials.form-modal', [
    'projectContext' => $project,
    'openProjects' => collect([$project]),
    'selectedProjectId' => $project->id,
    'autoOpen' => false,
])
@includeWhen($canViewExpenseDetails, 'expenses.partials.view-modal')

{{-- Record Client PO Modal --}}
<div class="modal-wrap project-modal" id="recordPoModal" aria-hidden="true">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="recordPoTitle">
        <div class="modal-head">
            <div>
                <h3 id="recordPoTitle">Record Client PO</h3>
                <p>Contract Value: AED {{ number_format($project->contract_value, 2) }}</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeRecordPoModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form action="{{ route('projects.record-po', $project) }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field span-2">
                        <label class="label req" for="poNum">Client PO / LPO Number</label>
                        <input class="input" id="poNum" name="client_po_number" type="text" required value="{{ $project->client_po_number }}" placeholder="e.g. PO-2026-904">
                    </div>

                    <div class="field">
                        <label class="label req" for="poDate">PO Issue Date</label>
                        <input class="input" id="poDate" name="client_po_date" type="date" required value="{{ $project->client_po_date ? $project->client_po_date->format('Y-m-d') : date('Y-m-d') }}">
                    </div>

                    <div class="field">
                        <label class="label req" for="poAmt">PO Amount (AED)</label>
                        <input class="input" id="poAmt" name="client_po_amount" type="number" step="0.01" min="0.01" required value="{{ $project->client_po_amount ?: $project->contract_value }}">
                    </div>

                    <div class="field span-2">
                        <label class="label @unless($project->client_po_file) req @endunless" for="poFile">Attach Signed PO Copy</label>
                        <input class="input" id="poFile" name="po_file" type="file" accept=".pdf,.png,.jpg,.jpeg" @required(! $project->client_po_file)>
                        @if($project->client_po_file)
                            <small class="hint">A signed copy is already attached. Attach a new file only to replace it.</small>
                        @endif
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeRecordPoModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Save & Open Project
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Complete Work Modal --}}
<div class="modal-wrap project-modal" id="completeModal" aria-hidden="true">
    <div class="modal modal-lg complete-report-modal" role="dialog" aria-modal="true" aria-labelledby="completeTitle">
        <div class="modal-head">
            <div>
                <h3 id="completeTitle">Work Completion Report</h3>
                <p>{{ $project->project_number }} · {{ $project->client_name }} – {{ $project->name }}</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeCompleteModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form id="completeForm" action="{{ route('projects.complete-work', $project) }}" data-create-action="{{ route('projects.complete-work', $project) }}" method="POST" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="_method" value="PUT" id="completeMethod" disabled>
            <div class="modal-body">
                <div class="info-box" id="wcrEditNote" hidden style="margin-bottom: 12px;">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-info"/></svg>
                    <span id="wcrEditNoteText"></span>
                </div>
                <div class="form-grid">
                    {{-- Report details (top table of the printed report) --}}
                    <div class="form-sec span-2">Report Details</div>

                    <div class="field">
                        <label class="label req" for="wccDate">Work Completion Date</label>
                        <input class="input" id="wccDate" name="completion_date" type="date" required value="{{ date('Y-m-d') }}">
                    </div>

                    <div class="field">
                        <label class="label" for="wccReportDate">Report Date</label>
                        <input class="input" id="wccReportDate" name="certificate_date" type="date" value="{{ date('Y-m-d') }}">
                    </div>

                    <div class="field">
                        <label class="label" for="wccProperty">Property</label>
                        <input class="input" id="wccProperty" name="property" type="text" maxlength="255" placeholder="e.g. Nad Al Sheba Community">
                    </div>

                    <div class="field">
                        <label class="label" for="wccLocation">Location</label>
                        <input class="input" id="wccLocation" name="location" type="text" maxlength="255" placeholder="e.g. Nad Al Sheba">
                    </div>

                    <div class="field span-2">
                        <label class="label" for="wccSummary">Work Summary</label>
                        <input class="input" id="wccSummary" name="work_summary" type="text" maxlength="500" value="{{ $project->name }}" placeholder="e.g. Construction of security cabin – 95% work completed">
                    </div>

                    <div class="field span-2">
                        <span class="label">Job Type</span>
                        <div class="wcr-jobtypes">
                            @foreach(\App\Models\WorkCompletionCertificate::JOB_TYPES as $key => $label)
                                <label class="wcr-check"><input type="checkbox" name="job_types[]" value="{{ $key }}"> {{ $label }}</label>
                            @endforeach
                            <input class="input wcr-other" name="job_type_other" type="text" maxlength="100" placeholder="Other (optional)" aria-label="Other job type">
                        </div>
                    </div>

                    {{-- Inspection check points --}}
                    <div class="form-sec span-2">Inspection Check Points</div>

                    <div class="span-2 wcr-checklist">
                        @foreach(\App\Models\WorkCompletionCertificate::CHECKLIST as $key => $question)
                            @php $default = in_array($key, ['third_party_cert', 'warranty_cert'], true) ? 'na' : 'yes'; @endphp
                            <div class="wcr-check-row">
                                <span class="wcr-q">{{ $loop->iteration }}. {{ $question }}</span>
                                <span class="wcr-ans" role="radiogroup" aria-label="{{ $question }}">
                                    @foreach(['yes' => 'Yes', 'no' => 'No', 'na' => 'N/A'] as $value => $text)
                                        <label><input type="radio" name="checklist[{{ $key }}][answer]" value="{{ $value }}" @checked($default === $value)><span>{{ $text }}</span></label>
                                    @endforeach
                                </span>
                                <input class="input wcr-comment" name="checklist[{{ $key }}][comment]" type="text" maxlength="255" placeholder="Comment" aria-label="Comment for check point {{ $loop->iteration }}">
                            </div>
                        @endforeach
                    </div>

                    {{-- Scope & comments --}}
                    <div class="form-sec span-2">Scope &amp; Comments</div>

                    <div class="field span-2">
                        <span class="label">Description of Scope as per Contract / PO</span>
                        <div id="wcrScopeList" class="wcr-scope-list">
                            <input class="input" name="scope_items[]" type="text" maxlength="500" value="{{ $project->name }}" aria-label="Scope line 1">
                        </div>
                        <button class="btn btn-ghost btn-sm wcr-add" type="button" onclick="addWcrScopeLine()">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                            Add scope line
                        </button>
                    </div>

                    <div class="field span-2">
                        <label class="label" for="wccInspector">Inspector’s Comments</label>
                        <textarea class="textarea" id="wccInspector" name="inspector_comments" rows="2" maxlength="2000"></textarea>
                    </div>

                    <div class="field span-2">
                        <label class="label req" for="wccDesc">Completion Notes</label>
                        <textarea class="textarea" id="wccDesc" name="work_description" rows="2" required placeholder="Works Completed, Snags Closed, Handover Details"></textarea>
                    </div>

                    {{-- Signatories --}}
                    <div class="form-sec span-2">Signatories</div>

                    <div class="field">
                        <label class="label" for="wccRmRep">RM Representative</label>
                        <input class="input" id="wccRmRep" name="rm_representative_name" type="text" maxlength="150" value="{{ auth()->user()->name }}">
                    </div>

                    <div class="field">
                        <label class="label" for="clientRep">Client Representative</label>
                        <input class="input" id="clientRep" name="client_representative_name" type="text" maxlength="150" placeholder="e.g. Eng. Tariq Al Nuaimi">
                    </div>

                    <div class="field">
                        <label class="label" for="wccRmManager">RM Manager</label>
                        <input class="input" id="wccRmManager" name="rm_manager_name" type="text" maxlength="150">
                    </div>

                    <div class="field">
                        <label class="label" for="wccClientManager">Client Manager</label>
                        <input class="input" id="wccClientManager" name="client_manager_name" type="text" maxlength="150">
                    </div>

                    {{-- Site photos --}}
                    <div class="form-sec span-2">Site Photos</div>

                    <div class="field span-2">
                        <span class="label">Photo Layout</span>
                        <div class="seg" role="radiogroup" aria-label="Photo layout">
                            <label><input type="radio" name="photo_layout" value="grid" checked onchange="setWcrPhotoLayout(this.value)"><span>Common Photos</span></label>
                            <label><input type="radio" name="photo_layout" value="before_after" onchange="setWcrPhotoLayout(this.value)"><span>Before &amp; After</span></label>
                        </div>
                    </div>

                    <div class="field span-2" id="wcrPhotosGrid">
                        <label class="label" for="wccPhotos">Photos</label>
                        <input class="input" id="wccPhotos" name="photos[]" type="file" multiple data-accumulate accept=".jpg,.jpeg,.png" aria-describedby="wccPhotosHint">
                        <span class="hint" id="wccPhotosHint">Add as many as you need — each pick is added to the list. Printed two per row, six per page. JPG or PNG, up to 10MB each.</span>
                    </div>

                    <div class="field span-2" id="wcrPhotosPairs" hidden>
                        <div class="wcr-pair-head"><span>Before</span><span>After</span><span>Caption (optional)</span><span></span></div>
                        <div id="wcrPairList"></div>
                        <button class="btn btn-ghost btn-sm wcr-add" type="button" onclick="addWcrPhotoPair()">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                            Add before / after pair
                        </button>
                        <span class="hint">Before on the left, after on the right — three pairs per page.</span>
                    </div>

                    <div class="field span-2">
                        <label class="label" for="wccDocuments">Other Documents</label>
                        <input class="input" id="wccDocuments" name="project_documents[]" type="file" multiple data-accumulate accept=".pdf,.png,.jpg,.jpeg,.dwg,.xls,.xlsx,.doc,.docx" aria-describedby="wccDocumentsHint">
                        <span class="hint" id="wccDocumentsHint">Handover certificate, snag list, test certificates. Up to 20MB per file.</span>
                    </div>

                    <details class="completion-extra span-2">
                        <summary>Retention</summary>
                        <div class="form-grid">
                            <div class="field">
                                <label class="label" for="retPct">Retention Percentage (%)</label>
                                <input class="input" id="retPct" name="retention_pct" type="number" min="0" max="50" step="0.5" value="10.0">
                            </div>
                            <div class="field">
                                <label class="label" for="clientTitle">Client Representative Designation</label>
                                <input class="input" id="clientTitle" name="client_representative_title" type="text" maxlength="150" placeholder="e.g. Senior Project Consultant">
                            </div>
                        </div>
                    </details>

                    <div class="info-box span-2" id="wcrSubmitNote">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-info"/></svg>
                        <span>After submission, the project will be ready for the Accountant to raise the final invoice.</span>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeCompleteModal()">Cancel</button>
                <button class="btn btn-ghost" type="button" onclick="openWcrPreview()">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                    Preview
                </button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
                    <span id="completeSubmitText">Submit Report</span>
                </button>
            </div>
        </form>
    </div>
</div>

{{-- PDF preview (Work Completion Report, Edit Tax Invoice): the server renders the form as it is now, without saving it.
     Above the form popup it opens from. --}}
<div class="modal-wrap project-modal" id="wcrPreviewModal" aria-hidden="true" onclick="if (event.target === this) closeWcrPreview()" style="z-index: 150;">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="wcrPreviewTitle" style="width: min(1100px, calc(100vw - 40px)); max-width: none; height: 92vh; display: flex; flex-direction: column; overflow: hidden;">
        <div class="modal-head">
            <h3 id="wcrPreviewTitle">Preview · Work Completion Report</h3>
            <button class="icon-btn" type="button" onclick="closeWcrPreview()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div style="position: relative; flex: 1; min-height: 0;">
            <iframe id="wcrPreviewFrame" class="pdf-frame" title="Work Completion Report preview" style="height: 100%; min-height: 0;"></iframe>
            <div class="pdf-loading" id="wcrPreviewLoading" hidden>Rendering PDF…</div>
        </div>
    </div>
</div>

{{-- Put On Hold Modal --}}
<div class="modal-wrap project-modal" id="holdModal" aria-hidden="true">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="holdTitle">
        <div class="modal-head">
            <div>
                <h3 id="holdTitle">Put Project On Hold</h3>
                <p>Site expenses will be blocked until resumed</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeHoldModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form action="{{ route('projects.put-on-hold', $project) }}" method="POST">
            @csrf
            <div class="modal-body">
                <div class="field">
                    <label class="label req" for="holdReason">Reason for Hold</label>
                    <textarea class="textarea" id="holdReason" name="reason" rows="3" required placeholder="e.g. Awaiting client revised architectural layout approvals..."></textarea>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeHoldModal()">Cancel</button>
                <button class="btn btn-primary" type="submit" style="background: var(--danger, #dc2626);">
                    Put On Hold
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Raise Invoice Modal --}}
<div class="modal-wrap project-modal" id="invoiceModal" aria-hidden="true">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="invoiceTitle">
        <div class="modal-head">
            <div>
                <h3 id="invoiceTitle">Raise Tax Invoice</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeInvoiceModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        @php $previousInvoice = $project->invoices->sortByDesc('id')->first(); @endphp
        <form id="invoiceForm" action="{{ route('invoices.store', $project) }}" method="POST">
            @csrf
            <input type="hidden" id="invIsFinal" name="is_final" value="0">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="invDate">Invoice Date</label>
                        <input class="input" id="invDate" name="invoice_date" type="date" required value="{{ date('Y-m-d') }}">
                    </div>
                    <div class="field">
                        <label class="label req" for="invDue">Payment Due Date</label>
                        <input class="input" id="invDue" name="due_date" type="date" required value="{{ date('Y-m-d', strtotime('+30 days')) }}">
                    </div>
                    <div class="field">
                        <label class="label" for="invTrn">Client TRN</label>
                        <input class="input" id="invTrn" name="client_trn" type="text" maxlength="50" placeholder="100 ..." value="{{ $previousInvoice?->client_trn }}">
                    </div>
                    <div class="field">
                        <label class="label" for="invAddress">Client Address</label>
                        <input class="input" id="invAddress" name="client_address" type="text" maxlength="300" value="{{ $previousInvoice?->client_address }}">
                    </div>

                    <div class="field span-2">
                        <span class="label req">Line Items</span>
                        <div class="table-wrap">
                            <table class="table" style="font-size: 12px;">
                                <thead>
                                    <tr>
                                        <th>Description</th>
                                        <th class="num" style="width: 90px;">Qty</th>
                                        <th style="width: 90px;">Unit</th>
                                        <th class="num" style="width: 120px;">Rate (AED)</th>
                                        <th class="num" style="width: 110px;">Amount</th>
                                        <th style="width: 40px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="invItems"></tbody>
                            </table>
                        </div>
                        <button class="btn btn-ghost btn-sm" type="button" onclick="addInvoiceRow('inv')" style="margin-top: 6px; align-self: flex-start;">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                            Add line
                        </button>
                    </div>

                    <div class="field">
                        <label class="label" for="invDiscount">Discount (AED)</label>
                        <input class="input" id="invDiscount" name="discount_amount" type="number" step="0.01" min="0" oninput="calcInvoiceTotals('inv')">
                    </div>
                    <div class="field">
                        <label class="label req" for="invVat">VAT</label>
                        <select class="input" id="invVat" name="vat_rate" onchange="calcInvoiceTotals('inv')">
                            <option value="0.05">5%</option>
                            <option value="0">0% (Zero-rated)</option>
                        </select>
                    </div>
                    <div class="field span-2">
                        <label class="label" for="invTerms">Payment Terms</label>
                        <input class="input" id="invTerms" name="payment_terms" type="text" maxlength="500" value="{{ $previousInvoice?->payment_terms ?: 'Payment within 30 days of invoice date via bank transfer.' }}">
                    </div>
                    <div class="field span-2">
                        <label class="label" for="invNotes">Remarks</label>
                        <textarea class="textarea" id="invNotes" name="notes" rows="2" maxlength="1000"></textarea>
                    </div>
                </div>
                <p id="invTotals" style="margin: 12px 0 0; font-size: 12.5px; text-align: right;"></p>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeInvoiceModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Generate Tax Invoice
                </button>
            </div>
        </form>
    </div>
</div>

{{-- View Tax Invoice Modal: the invoice PDF on this page, with Download and (for editors) Edit --}}
<div class="modal-wrap project-modal" id="invoiceViewModal" aria-hidden="true">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="invoiceViewTitle" style="width: min(1000px, calc(100vw - 40px)); max-width: none; height: 90vh; display: flex; flex-direction: column; overflow: hidden;">
        <div class="modal-head">
            <div>
                <h3 id="invoiceViewTitle">Tax Invoice</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeInvoiceViewModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <div style="flex: 1; min-height: 0; background: #525659;">
            <iframe id="invoiceViewFrame" title="Tax Invoice PDF" style="width: 100%; height: 100%; border: 0; display: block;"></iframe>
        </div>
        <div class="modal-foot">
            <button class="btn btn-ghost" type="button" onclick="closeInvoiceViewModal()">Close</button>
            <a class="btn btn-ghost" id="invoiceViewDownload" href="#">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
                Download
            </a>
            <button class="btn btn-primary" type="button" id="invoiceViewEdit" onclick="editFromInvoiceView()" hidden>
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                Edit Invoice
            </button>
        </div>
    </div>
</div>

{{-- Edit Tax Invoice Modal (filled from the row's data-invoice by openInvoiceEditModal) --}}
<div class="modal-wrap project-modal" id="invoiceEditModal" aria-hidden="true">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="invoiceEditTitle">
        <div class="modal-head">
            <div>
                <h3 id="invoiceEditTitle">Edit Tax Invoice</h3>
                <p id="invoiceEditSub"></p>
            </div>
            <button class="icon-btn" type="button" onclick="closeInvoiceEditModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form id="invoiceEditForm" method="POST" action="">
            @csrf
            @method('PUT')
            <div class="modal-body">
                @if($errors->any() && old('_invoice_edit_id'))
                    <div class="alert alert-error" role="alert" style="margin-bottom: 12px; color: var(--red); font-size: 12.5px;">{{ $errors->first() }}</div>
                @endif
                <input type="hidden" name="_invoice_edit_id" id="ieId">
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="ieDate">Invoice Date</label>
                        <input class="input" id="ieDate" name="invoice_date" type="date" required>
                    </div>
                    <div class="field">
                        <label class="label req" for="ieDue">Payment Due Date</label>
                        <input class="input" id="ieDue" name="due_date" type="date" required>
                    </div>
                    <div class="field">
                        <label class="label" for="ieTrn">Client TRN</label>
                        <input class="input" id="ieTrn" name="client_trn" type="text" maxlength="50" placeholder="100 ...">
                    </div>
                    <div class="field">
                        <label class="label" for="ieAddress">Client Address</label>
                        <input class="input" id="ieAddress" name="client_address" type="text" maxlength="300">
                    </div>

                    <div class="field span-2">
                        <span class="label req">Line Items</span>
                        <div class="table-wrap">
                            <table class="table" style="font-size: 12px;">
                                <thead>
                                    <tr>
                                        <th>Description</th>
                                        <th class="num" style="width: 90px;">Qty</th>
                                        <th style="width: 90px;">Unit</th>
                                        <th class="num" style="width: 120px;">Rate (AED)</th>
                                        <th class="num" style="width: 110px;">Amount</th>
                                        <th style="width: 40px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="ieItems"></tbody>
                            </table>
                        </div>
                        <button class="btn btn-ghost btn-sm" type="button" onclick="addInvoiceEditRow()" style="margin-top: 6px; align-self: flex-start;">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                            Add line
                        </button>
                    </div>

                    <div class="field">
                        <label class="label" for="ieDiscount">Discount (AED)</label>
                        <input class="input" id="ieDiscount" name="discount_amount" type="number" step="0.01" min="0" oninput="calcInvoiceEdit()">
                    </div>
                    <div class="field">
                        <label class="label req" for="ieVat">VAT</label>
                        <select class="input" id="ieVat" name="vat_rate" onchange="calcInvoiceEdit()">
                            <option value="0.05">5%</option>
                            <option value="0">0% (Zero-rated)</option>
                        </select>
                    </div>
                    <div class="field span-2">
                        <label class="label" for="ieTerms">Payment Terms</label>
                        <input class="input" id="ieTerms" name="payment_terms" type="text" maxlength="500">
                    </div>
                    <div class="field span-2">
                        <label class="label" for="ieNotes">Remarks</label>
                        <textarea class="textarea" id="ieNotes" name="notes" rows="2" maxlength="1000"></textarea>
                    </div>
                </div>
                <p id="ieTotals" style="margin: 12px 0 0; font-size: 12.5px; text-align: right;"></p>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeInvoiceEditModal()">Cancel</button>
                <button class="btn btn-ghost" type="button" onclick="openInvoiceEditPreview()">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                    Preview
                </button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Vendor PO Modal --}}
<div class="modal-wrap project-modal" id="vendorPoModal" aria-hidden="true">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="vendorPoTitle">
        <div class="modal-head">
            <div>
                <h3 id="vendorPoTitle">Create Vendor Purchase Order</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeVendorPoModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form action="{{ route('po.store', $project) }}" method="POST">
            @csrf
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field">
                        <label class="label req" for="vVendorPick">Vendor / Supplier Name</label>
                        <select class="select" id="vVendorPick" name="vendor_id" required onchange="syncPoVendorPick()">
                            <option value="">Select vendor</option>
                            @foreach($poVendors as $poVendor)
                                <option value="{{ $poVendor->id }}" data-trn="{{ $poVendor->trn }}" @selected((string) old('vendor_id') === (string) $poVendor->id)>{{ $poVendor->displayLabel() }}</option>
                            @endforeach
                            <option value="new" @selected(old('create_vendor'))>+ Add new vendor</option>
                        </select>
                        <input type="hidden" name="create_vendor" id="vCreateVendor" value="{{ old('create_vendor') ? 1 : 0 }}">
                    </div>

                    <div class="field">
                        <label class="label" for="vTrn">Vendor TRN</label>
                        <input class="input" id="vTrn" name="vendor_trn" type="text" placeholder="100 ..." value="{{ old('vendor_trn') }}">
                    </div>

                    {{-- shown for "+ Add new vendor": the vendor is added to the vendor list when the PO is saved --}}
                    <div class="field span-2" id="vNewVendorField" hidden>
                        <label class="label req" for="vName">New Vendor Name</label>
                        <input class="input" id="vName" name="vendor_name" type="text" maxlength="150" placeholder="e.g. Saint-Gobain Gyproc Middle East" value="{{ old('vendor_name') }}" disabled>
                        <span class="hint">The vendor is added to the vendor list when the PO is created.</span>
                    </div>

                    <div class="field">
                        <label class="label" for="vPoDate">PO Date</label>
                        <input class="input" id="vPoDate" name="po_date" type="date" value="{{ date('Y-m-d') }}">
                    </div>

                    <div class="field">
                        <label class="label" for="vDelivery">Target Delivery Date</label>
                        <input class="input" id="vDelivery" name="delivery_date" type="date">
                    </div>

                    <div class="field">
                        <label class="label req" for="itQty">Quantity</label>
                        <input class="input" id="itQty" name="items[0][quantity]" type="number" step="0.01" min="1" required value="100">
                    </div>

                    <div class="field">
                        <label class="label req" for="itPrice">Unit Price (AED)</label>
                        <input class="input" id="itPrice" name="items[0][unit_price]" type="number" step="0.01" min="0" required value="50">
                    </div>

                    <div class="field span-2">
                        <label class="label req" for="itDesc">Item Description</label>
                        <textarea class="textarea" id="itDesc" name="items[0][description]" rows="3" required placeholder="Supply of gypsum acoustic panels 1200x600mm"></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeVendorPoModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Issue Purchase Order
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Record Payment Modal --}}
<div class="modal-wrap project-modal" id="paymentModal" aria-hidden="true">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="paymentTitle">
        <div class="modal-head">
            <div>
                <h3 id="paymentTitle">Record Customer Payment</h3>
                <p id="paymentSub">Apply payment to tax invoice</p>
            </div>
            <button class="icon-btn" type="button" onclick="closePaymentModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form id="paymentForm" action="" method="POST">
            @csrf
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field span-2">
                        <label class="label req" for="payAmt">Payment Amount (AED)</label>
                        <input class="input" id="payAmt" name="amount" type="number" step="0.01" min="1" required>
                    </div>

                    <div class="field">
                        <label class="label req" for="payDate">Payment Date</label>
                        <input class="input" id="payDate" name="payment_date" type="date" required value="{{ date('Y-m-d') }}">
                    </div>

                    <div class="field">
                        <label class="label req" for="payMethod">Payment Method</label>
                        <select class="select" id="payMethod" name="payment_method" required>
                            <option value="bank_transfer">Bank Transfer (Wire)</option>
                            <option value="cheque">Cheque</option>
                            <option value="cash">Cash</option>
                        </select>
                    </div>

                    <div class="field span-2">
                        <label class="label" for="payBankRef">Bank Reference / Cheque No</label>
                        <input class="input" id="payBankRef" name="bank_reference" type="text" placeholder="e.g. ENBD-TRF-90214">
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closePaymentModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Record Payment
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function setProjectModalOpen(modalId, isOpen) {
        const modal = document.getElementById(modalId);
        modal.classList.toggle('open', isOpen);
        modal.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
    }

    function openRecordPoModal() {
        setProjectModalOpen('recordPoModal', true);
    }
    function closeRecordPoModal() {
        setProjectModalOpen('recordPoModal', false);
    }

    // Opens the report form. Called with the "Edit Report" button, it loads that report and saves over it.
    let wcrScopeDefault = null;
    let wcrEditingId = null;

    // Renders the report form as a PDF, as it is filled in now, without saving it.
    let wcrPreviewUrl = null;
    function openWcrPreview() {
        const form = document.getElementById('completeForm');
        if (!form.reportValidity()) return;

        const data = new FormData(form);
        data.delete('_method');
        if (wcrEditingId) data.set('wcc_id', wcrEditingId);

        showPdfPreview(@json(route('wcc.preview', $project)), data, 'Preview · Work Completion Report');
    }
    // POSTs the form data and shows the returned PDF in the preview popup (validation errors show in its place)
    function showPdfPreview(url, data, title) {
        document.getElementById('wcrPreviewTitle').textContent = title;
        const frame = document.getElementById('wcrPreviewFrame');
        const loading = document.getElementById('wcrPreviewLoading');
        frame.removeAttribute('src');
        loading.textContent = 'Rendering PDF…';
        loading.hidden = false;
        setProjectModalOpen('wcrPreviewModal', true);

        fetch(url, {
            method: 'POST',
            body: data,
            headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/pdf, application/json' }
        }).then(res => {
            if (res.ok) return res.blob();
            return res.json().catch(() => ({})).then(body => {
                const errors = body.errors ? Object.values(body.errors).flat() : [];
                throw new Error(errors[0] || body.message || 'The preview could not be created.');
            });
        }).then(blob => {
            if (wcrPreviewUrl) URL.revokeObjectURL(wcrPreviewUrl);
            wcrPreviewUrl = URL.createObjectURL(blob);
            frame.src = wcrPreviewUrl;
            loading.hidden = true;
        }).catch(err => {
            loading.textContent = err.message;
        });
    }
    function closeWcrPreview() {
        setProjectModalOpen('wcrPreviewModal', false);
    }
    function openCompleteModal(editButton) {
        const form = document.getElementById('completeForm');
        const scopeList = document.getElementById('wcrScopeList');
        if (wcrScopeDefault === null) wcrScopeDefault = scopeList.innerHTML;

        form.reset();
        scopeList.innerHTML = wcrScopeDefault;
        document.getElementById('wcrPairList').innerHTML = '';

        const wcc = editButton ? JSON.parse(editButton.dataset.wcc) : null;
        wcrEditingId = wcc ? wcc.id : null;
        form.action = wcc ? wcc.action : form.dataset.createAction;
        document.getElementById('completeMethod').disabled = !wcc;
        document.getElementById('completeTitle').textContent = wcc ? 'Edit Work Completion Report · ' + wcc.certificate_number : 'Work Completion Report';
        document.getElementById('completeSubmitText').textContent = wcc ? 'Save Changes' : 'Submit Report';
        document.getElementById('wcrSubmitNote').hidden = !!wcc;
        document.getElementById('wcrEditNote').hidden = !wcc;

        if (wcc) {
            document.getElementById('wcrEditNoteText').textContent = wcc.photo_count
                ? 'This report has ' + wcc.photo_count + ' photo(s). They are kept; any photos you add here are added after them.'
                : 'Any photos and documents you add here are attached to this report.';

            const set = (name, value) => { const el = form.elements[name]; if (el) el.value = value ?? ''; };
            ['completion_date', 'certificate_date', 'property', 'location', 'work_summary', 'job_type_other', 'inspector_comments',
             'work_description', 'rm_representative_name', 'client_representative_name', 'rm_manager_name', 'client_manager_name',
             'client_representative_title', 'retention_pct'].forEach(name => set(name, wcc[name]));

            form.querySelectorAll('input[name="job_types[]"]').forEach(box => box.checked = wcc.job_types.includes(box.value));

            Object.entries(wcc.checklist || {}).forEach(([key, row]) => {
                form.querySelectorAll('input[name="checklist[' + key + '][answer]"]').forEach(radio => radio.checked = radio.value === row.answer);
                set('checklist[' + key + '][comment]', row.comment);
            });

            scopeList.innerHTML = '';
            (wcc.scope_items.length ? wcc.scope_items : ['']).forEach(line => {
                addWcrScopeLine();
                scopeList.lastElementChild.value = line;
            });

            form.querySelectorAll('input[name="photo_layout"]').forEach(radio => radio.checked = radio.value === wcc.photo_layout);
        }

        setWcrPhotoLayout(form.querySelector('input[name="photo_layout"]:checked').value);
        setProjectModalOpen('completeModal', true);
    }
    function closeCompleteModal() {
        setProjectModalOpen('completeModal', false);
    }

    // Work Completion Report: extra scope lines, and the photo layout (common grid vs before / after pairs).
    function addWcrScopeLine() {
        const list = document.getElementById('wcrScopeList');
        const input = document.createElement('input');
        input.className = 'input';
        input.name = 'scope_items[]';
        input.type = 'text';
        input.maxLength = 500;
        input.setAttribute('aria-label', 'Scope line ' + (list.children.length + 1));
        list.appendChild(input);
        input.focus();
    }

    let wcrPairCount = 0;
    function addWcrPhotoPair() {
        const index = wcrPairCount++;
        const row = document.createElement('div');
        row.className = 'wcr-pair';
        const file = (side) => {
            const input = document.createElement('input');
            input.className = 'input';
            input.type = 'file';
            input.accept = '.jpg,.jpeg,.png';
            input.name = 'photo_pairs[' + index + '][' + side + ']';
            input.setAttribute('aria-label', (side === 'before' ? 'Before' : 'After') + ' photo ' + (index + 1));
            return input;
        };
        const caption = document.createElement('input');
        caption.className = 'input';
        caption.type = 'text';
        caption.maxLength = 150;
        caption.name = 'photo_pairs[' + index + '][caption]';
        caption.placeholder = 'e.g. Main entrance';
        caption.setAttribute('aria-label', 'Caption for pair ' + (index + 1));
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'icon-btn';
        remove.title = 'Remove pair';
        remove.setAttribute('aria-label', 'Remove pair ' + (index + 1));
        remove.innerHTML = '<svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>';
        remove.onclick = () => row.remove();
        row.append(file('before'), file('after'), caption, remove);
        document.getElementById('wcrPairList').appendChild(row);
    }

    function setWcrPhotoLayout(layout) {
        const pairs = layout === 'before_after';
        document.getElementById('wcrPhotosGrid').hidden = pairs;
        document.getElementById('wcrPhotosPairs').hidden = !pairs;
        // only the visible layout's files are sent
        document.querySelectorAll('#wcrPhotosGrid input[type=file]').forEach(i => i.disabled = pairs);
        document.querySelectorAll('#wcrPhotosPairs input').forEach(i => i.disabled = !pairs);
        if (pairs && !document.querySelector('#wcrPairList .wcr-pair')) addWcrPhotoPair();
    }

    function openHoldModal() {
        setProjectModalOpen('holdModal', true);
    }
    function closeHoldModal() {
        setProjectModalOpen('holdModal', false);
    }

    // starts with one lump-sum line for the contract value, named for a final or progress claim
    function openInvoiceModal(isFinal) {
        document.getElementById('invoiceForm').reset();
        document.getElementById('invIsFinal').value = isFinal ? '1' : '0';
        document.getElementById('invoiceTitle').textContent = isFinal ? 'Raise Final Tax Invoice' : 'Raise Progress Tax Invoice';
        document.getElementById('invItems').innerHTML = '';
        addInvoiceRow('inv', {
            description: (isFinal ? 'Final Settlement - ' : 'Progress Milestone Claim - ') + @json($project->name),
            quantity: 1,
            unit: 'lump sum',
            unit_price: {{ (float) $project->contract_value }},
        });
        setProjectModalOpen('invoiceModal', true);
    }
    function closeInvoiceModal() {
        setProjectModalOpen('invoiceModal', false);
    }

    // Vendor PO: a vendor from the list fills in its TRN (locked); "+ Add new vendor" asks for the name and TRN
    function syncPoVendorPick() {
        var pick = document.getElementById('vVendorPick');
        var trn = document.getElementById('vTrn');
        var nameField = document.getElementById('vNewVendorField');
        var name = document.getElementById('vName');
        var isNew = pick.value === 'new';
        var picked = pick.value && !isNew ? pick.options[pick.selectedIndex] : null;

        document.getElementById('vCreateVendor').value = isNew ? '1' : '0';
        pick.name = isNew ? '' : 'vendor_id';
        nameField.hidden = !isNew;
        name.disabled = !isNew;
        name.required = isNew;

        trn.readOnly = !!picked;
        trn.classList.toggle('is-locked', !!picked);
        if (picked) {
            trn.value = picked.dataset.trn || '';
        } else if (trn.dataset.fromList === '1') {
            trn.value = '';
        }
        trn.dataset.fromList = picked ? '1' : '0';
        if (isNew) name.focus();
    }
    document.addEventListener('DOMContentLoaded', function () {
        if (document.getElementById('vVendorPick')) syncPoVendorPick();
    });

    function openVendorPoModal() {
        setProjectModalOpen('vendorPoModal', true);
    }
    function closeVendorPoModal() {
        setProjectModalOpen('vendorPoModal', false);
    }

    function openPaymentModal(invoice) {
        document.getElementById('paymentTitle').textContent = 'Record Payment · ' + invoice.invoice_number;
        document.getElementById('paymentSub').textContent = 'Balance Due: AED ' + (invoice.balance_due || 0).toLocaleString();
        document.getElementById('paymentForm').action = '/invoices/' + invoice.id + '/payment';
        document.getElementById('payAmt').value = invoice.balance_due || '';
        setProjectModalOpen('paymentModal', true);
    }
    function closePaymentModal() {
        setProjectModalOpen('paymentModal', false);
    }

    /* ---------- View Tax Invoice (PDF in a popup) ---------- */
    var invoiceViewEditBtn = null;

    function openInvoiceViewModal(btn) {
        document.getElementById('invoiceViewTitle').textContent = 'Tax Invoice · ' + btn.dataset.number;
        document.getElementById('invoiceViewFrame').src = btn.dataset.viewUrl;
        document.getElementById('invoiceViewDownload').href = btn.dataset.pdfUrl;
        // Edit shows only for users who have the row's Edit button
        invoiceViewEditBtn = document.getElementById(btn.dataset.editBtn);
        document.getElementById('invoiceViewEdit').hidden = !invoiceViewEditBtn;
        setProjectModalOpen('invoiceViewModal', true);
    }
    function closeInvoiceViewModal() {
        setProjectModalOpen('invoiceViewModal', false);
        document.getElementById('invoiceViewFrame').src = 'about:blank';
    }
    function editFromInvoiceView() {
        var btn = invoiceViewEditBtn;
        closeInvoiceViewModal();
        if (btn) openInvoiceEditModal(btn);
    }

    /* ---------- Edit Tax Invoice ---------- */
    var invoiceEditPaid = 0;

    function addInvoiceEditRow(item) {
        addInvoiceRow('ie', item);
    }
    function calcInvoiceEdit() {
        calcInvoiceTotals('ie');
    }

    // Line items shared by the Raise ("inv") and Edit ("ie") invoice popups: rows go in #{prefix}Items.
    function addInvoiceRow(prefix, item) {
        item = item || { description: '', quantity: 1, unit: 'nos', unit_price: 0 };
        var recalc = function () { calcInvoiceTotals(prefix); };
        var body = document.getElementById(prefix + 'Items');
        var index = body.querySelectorAll('tr').length;
        while (body.querySelector('[name="items[' + index + '][description]"]')) index++;
        var tr = document.createElement('tr');
        tr.innerHTML = '<td><textarea class="textarea" rows="1" required maxlength="2000" data-f="description"></textarea></td>'
            + '<td class="num"><input class="input" type="number" step="0.01" min="0.01" required data-f="quantity"></td>'
            + '<td><input class="input" type="text" maxlength="20" data-f="unit"></td>'
            + '<td class="num"><input class="input" type="number" step="0.01" min="0" required data-f="unit_price"></td>'
            + '<td class="num line-amount"></td>'
            + '<td><button class="act" type="button" title="Remove line" aria-label="Remove line"><svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg></button></td>';
        tr.querySelectorAll('[data-f]').forEach(function (field) {
            field.name = 'items[' + index + '][' + field.dataset.f + ']';
            field.value = item[field.dataset.f] == null ? '' : item[field.dataset.f];
            field.addEventListener('input', recalc);
        });
        tr.querySelector('button').addEventListener('click', function () {
            if (body.querySelectorAll('tr').length > 1) {
                tr.remove();
                recalc();
            }
        });
        body.appendChild(tr);
        recalc();
    }

    function invoiceMoney(v) {
        return 'AED ' + (Number(v) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // live totals, mirroring Invoice::recalculateTotals; when editing, warns if the total would fall below what was paid
    function calcInvoiceTotals(prefix) {
        var subtotal = 0;
        document.querySelectorAll('#' + prefix + 'Items tr').forEach(function (tr) {
            var amount = Math.round((parseFloat(tr.querySelector('[data-f="quantity"]').value) || 0)
                * (parseFloat(tr.querySelector('[data-f="unit_price"]').value) || 0) * 100) / 100;
            tr.querySelector('.line-amount').textContent = invoiceMoney(amount);
            subtotal += amount;
        });
        var taxable = Math.max(0, subtotal - (parseFloat(document.getElementById(prefix + 'Discount').value) || 0));
        var vat = Math.round(taxable * parseFloat(document.getElementById(prefix + 'Vat').value) * 100) / 100;
        var total = taxable + vat;
        var text = 'Subtotal ' + invoiceMoney(subtotal) + ' · VAT ' + invoiceMoney(vat) + ' · <b>Total ' + invoiceMoney(total) + '</b>';
        var paid = prefix === 'ie' ? invoiceEditPaid : 0;
        if (paid > 0) {
            text += '<br>Paid ' + invoiceMoney(paid) + ' · Balance ' + invoiceMoney(Math.max(0, total - paid));
            if (total + 0.001 < paid) text += '<br><span style="color: var(--red);">The total cannot be less than the amount already paid.</span>';
        }
        document.getElementById(prefix + 'Totals').innerHTML = text;
    }

    // the Tax Invoice PDF with the form's current values, nothing saved
    function openInvoiceEditPreview() {
        const form = document.getElementById('invoiceEditForm');
        if (!form.reportValidity()) return;

        const data = new FormData(form);
        data.delete('_method');
        showPdfPreview(form.action.replace(/\/?$/, '/preview'), data, 'Preview · ' + document.getElementById('invoiceEditTitle').textContent.replace('Edit Tax Invoice · ', 'Tax Invoice '));
    }

    function openInvoiceEditModal(btn) {
        var inv = JSON.parse(btn.dataset.invoice);
        invoiceEditPaid = inv.paid_amount || 0;
        document.getElementById('invoiceEditTitle').textContent = 'Edit Tax Invoice · ' + inv.invoice_number;
        document.getElementById('invoiceEditSub').textContent = invoiceEditPaid > 0 ? 'Payments recorded: ' + invoiceMoney(invoiceEditPaid) : '';
        document.getElementById('invoiceEditForm').action = '{{ url('/invoices') }}/' + inv.id;
        document.getElementById('ieId').value = inv.id;
        document.getElementById('ieDate').value = inv.invoice_date || '';
        document.getElementById('ieDue').value = inv.due_date || '';
        document.getElementById('ieTrn').value = inv.client_trn || '';
        document.getElementById('ieAddress').value = inv.client_address || '';
        document.getElementById('ieDiscount').value = inv.discount_amount || '';
        document.getElementById('ieVat').value = inv.vat_rate > 0 ? '0.05' : '0';
        document.getElementById('ieTerms').value = inv.payment_terms || '';
        document.getElementById('ieNotes').value = inv.notes || '';
        document.getElementById('ieItems').innerHTML = '';
        (inv.items.length ? inv.items : [null]).forEach(function (item) { addInvoiceEditRow(item); });
        setProjectModalOpen('invoiceEditModal', true);
    }
    function closeInvoiceEditModal() {
        setProjectModalOpen('invoiceEditModal', false);
    }

    // a rejected save comes back to the page: reopen that invoice's editor so the error is seen
    @if($errors->any() && old('_invoice_edit_id'))
    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.querySelector('[data-invoice*="\"id\":{{ (int) old('_invoice_edit_id') }},"]');
        if (btn) openInvoiceEditModal(btn);
    });
    @endif
</script>
@endsection

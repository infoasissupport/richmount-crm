@extends('layouts.app')

@section('title', 'Projects')
@section('page_id', 'projects')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Projects</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Projects</h1>
    </div>
    <div class="page-actions">
        @if(auth()->user()->can('projects.create') && ! auth()->user()->isAccountant())
        <button class="btn btn-primary" type="button" onclick="openNewProjectModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
            New Project
        </button>
        @endif
    </div>
</section>

<div class="dash-scroll">
    {{-- Key figures in lifecycle order: awaiting activation → active → completed → invoiced --}}
    <section class="kpi-grid {{ auth()->user()->isEstimation() ? 'three' : 'four' }} value-colored" id="kpis" aria-label="Key figures">
        {{-- hidden from project engineers for now --}}
        @unless(auth()->user()->isEngineer())
        <div class="kpi static" style="--kpi-c: var(--amber); --kpi-soft: var(--amber-soft);">
            <span class="kpi-value">{{ $kpis['awaiting_activation'] }}</span>
            <span class="kpi-label">Awaiting Activation</span>
        </div>
        @endunless

        <div class="kpi static" style="--kpi-c: var(--blue); --kpi-soft: var(--blue-soft);">
            <span class="kpi-value">{{ $kpis['active_projects'] }}</span>
            <span class="kpi-label">Active Projects</span>
        </div>

        <div class="kpi static" style="--kpi-c: var(--green); --kpi-soft: var(--green-soft);">
            <span class="kpi-value">{{ $kpis['completed_projects'] }}</span>
            <span class="kpi-label">Completed Projects</span>
        </div>

        {{-- hidden from estimation users, and from project engineers for now --}}
        @unless(auth()->user()->isEstimation() || auth()->user()->isEngineer())
        <div class="kpi static" style="--kpi-c: var(--primary); --kpi-soft: var(--primary-soft);">
            <span class="kpi-value">AED {{ number_format($kpis['total_invoiced'], 0) }}</span>
            <span class="kpi-label">Total Invoiced</span>
        </div>
        @endunless
    </section>

    {{-- All Projects Table with status tabs --}}
    <section class="card fill" id="projectsTable" >
        <header class="card-head recent-head">
            <h2>All Projects</h2>

            <div class="head-actions">
                <form method="GET" action="{{ route('projects.index') }}" class="recent-filters">
                    @include('partials.keep-sort')
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="search" placeholder="Search projects..." value="{{ request('search') }}" aria-label="Search projects" onchange="this.form.submit()">
                    </label>

                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="tab" aria-label="Filter projects by status" onchange="this.form.submit()">
                            <option value="all" {{ $tab === 'all' ? 'selected' : '' }}>All Statuses</option>
                            <option value="popending" {{ $tab === 'popending' ? 'selected' : '' }}>PO Pending</option>
                            <option value="open" {{ $tab === 'open' ? 'selected' : '' }}>Open</option>
                            <option value="inprogress" {{ $tab === 'inprogress' ? 'selected' : '' }}>In Progress</option>
                            <option value="onhold" {{ $tab === 'onhold' ? 'selected' : '' }}>On Hold</option>
                            <option value="completed" {{ $tab === 'completed' ? 'selected' : '' }}>Work Completed</option>
                            <option value="invoicepending" {{ $tab === 'invoicepending' ? 'selected' : '' }}>Invoice Pending</option>
                            <option value="closed" {{ $tab === 'closed' ? 'selected' : '' }}>Closed</option>
                        </select>
                    </span>
                </form>
            </div>
        </header>

        <div class="table-wrap page">
            {{-- engineers only see the list: no contract values, client PO or link to the project; their only action is the technical quotation --}}
            @php
                $showProjectValues = ! auth()->user()->isEngineer();
                $canOpenProjects = ! auth()->user()->isEngineer();
                $showClientPo = ! auth()->user()->isEngineer();
            @endphp
            <table @class(['table', 'hide-value' => ! $showProjectValues]) id="projectList">
                <thead>
                    <tr>
                        <th class="dt-no">Sl No</th>
                        <th>Project Number</th>
                        <th>Project Name / Subject</th>
                        <th>Client</th>
                        <th>Branch</th>
                        <th>Engineer</th>
                        @if($showClientPo)<th>Client PO</th>@endif
                        @if($showProjectValues)<th class="num">Contract Value (AED)</th>@endif
                        <th>Status</th>
                        <th class="ta-r">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($projects as $idx => $p)
                        <tr @can('update', $p) class="row-edit-trigger" style="cursor: pointer;" title="Click to edit project" @endcan>
                            <td class="dt-no pj-idx" data-label="Sl No">{{ $projects->firstItem() + $idx }}</td>
                            <td class="strong pj-no">
                                @if($canOpenProjects)
                                    <a href="{{ route('projects.show', $p) }}" class="pj-link">
                                        {{ $p->project_number }}
                                    </a>
                                @else
                                    {{ $p->project_number }}
                                @endif
                            </td>
                            <td class="pj-name" title="{{ $p->name }}">
                                <span class="cell-text">
                                    <strong>{{ $p->name }}</strong>
                                    @if($p->lead)<small>{{ $p->lead->departmentLabel() }}</small>@endif
                                </span>
                            </td>
                            <td class="strong pj-client" data-label="Client" title="{{ $p->client_name }}">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($p->client_name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($p->client_name) }}</span>
                                    <span class="cell-text">
                                        {{ $p->client_name }}
                                        @if($p->lead?->contact_person)<small>Attn: {{ $p->lead->contact_person }}</small>@endif
                                    </span>
                                </span>
                            </td>
                            <td class="pj-branch"><span class="pill pill-gray">{{ $p->branch->short_name }}</span></td>
                            <td class="pj-eng" data-label="Engineer">
                                @if($p->assignedEngineer)
                                    <span class="cell-who">
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($p->assignedEngineer->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($p->assignedEngineer->name) }}</span>
                                        <span class="cell-text">
                                            {{ $p->assignedEngineer->name }}
                                            <small>Project Engineer</small>
                                        </span>
                                    </span>
                                @else
                                    <span style="color: var(--muted); font-size: 11px;">Unassigned</span>
                                @endif
                            </td>
                            @if($showClientPo)
                            <td class="pj-po">
                                @if($p->client_po_number)
                                    <span class="pill pill-blue">PO #{{ $p->client_po_number }}</span>
                                @else
                                    <span class="pj-po-wait">Waiting</span>
                                @endif
                            </td>
                            @endif
                            @if($showProjectValues)<td class="num pj-val" data-label="Contract"><b>{{ number_format($p->contract_value, 2) }}</b></td>@endif
                            <td class="pj-status">
                                <span class="pill pill-{{ $p->statusTone() }}">
                                    <i></i>{{ $p->statusLabel() }}
                                </span>
                            </td>
                            <td class="ta-r pj-act">
                                @if(! $canOpenProjects)
                                @if($p->quotation && auth()->user()->can('downloadPdf', $p->quotation))
                                @php
                                    // data for the shared preview popup (quotations.partials.preview-modal)
                                    $quotePreview = [
                                        'number' => $p->quotation->displayNumber(),
                                        'doc' => route('quotations.document', $p->quotation),
                                        'pdf' => route('quotations.pdf', $p->quotation),
                                        'output' => 'tech',
                                    ];
                                @endphp
                                <span class="row-actions">
                                    <button class="act view" type="button" title="View Technical Quote" aria-label="View technical quote for {{ $p->project_number }}" data-quote-preview='@json($quotePreview)'>
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    </button>
                                    <a class="act download" href="{{ route('quotations.pdf', ['quotation' => $p->quotation, 'output' => 'tech']) }}" title="Download Technical Quote" aria-label="Download technical quote for {{ $p->project_number }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
                                    </a>
                                </span>
                                @endif
                                @else
                                <span class="row-actions">
                                    <a class="act view" href="{{ route('projects.show', $p) }}" title="View Project" aria-label="View project {{ $p->project_number }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                    </a>
                                    @can('projects.open')
                                    @if(!$p->client_po_number && $p->status !== 'closed')
                                    <button class="act add-po" type="button" title="Add Client PO" aria-label="Add Client PO for {{ $p->project_number }}" onclick="openRecordPoModal({{ json_encode($p) }})">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-plus"/></svg>
                                    </button>
                                    @endif
                                    @endcan
                                    @can('update', $p)
                                    <button class="act edit" type="button" title="Edit Project" aria-label="Edit project {{ $p->project_number }}" onclick="openEditProjectModal(this)"
                                        data-project-id="{{ $p->id }}"
                                        data-project-number="{{ $p->project_number }}"
                                        data-project-name="{{ $p->name }}"
                                        data-client-name="{{ $p->client_name }}"
                                        data-branch-id="{{ $p->branch_id }}"
                                        data-engineer-id="{{ $p->engineer_id }}"
                                        data-contract-value="{{ $p->contract_value }}"
                                        data-start-date="{{ $p->start_date?->format('Y-m-d') }}"
                                        data-expected-end-date="{{ $p->expected_end_date?->format('Y-m-d') }}"
                                        data-description="{{ $p->description }}"
                                        data-client-po-number="{{ $p->client_po_number }}"
                                        data-status-label="{{ $p->statusLabel() }}">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                    </button>
                                    @endcan
                                </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 10 - ($showProjectValues ? 0 : 1) - ($showClientPo ? 0 : 1) }}" class="empty">
                                No projects found matching your criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $projects->withQueryString()->links() }}
    </section>

    {{-- Activation Table: Awaiting Project / PO (not for accountants and project engineers) --}}
    @unless(auth()->user()->isAccountant() || auth()->user()->isEngineer())
    <section class="card" id="activationTable">
        <header class="card-head recent-head">
            <h2>Awaiting Project / PO</h2>

            <div class="head-actions">
                <form method="GET" action="{{ route('projects.index') }}#activationTable" class="recent-filters">
                    @include('partials.keep-sort')
                    {{-- keep the All Projects table's own filters when this one changes --}}
                    @foreach(['search', 'tab', 'branch_id', 'page'] as $keptParam)
                        @if(request()->filled($keptParam))
                            <input type="hidden" name="{{ $keptParam }}" value="{{ request($keptParam) }}">
                        @endif
                    @endforeach

                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="await_search" placeholder="Search quote, client..." value="{{ $awaitSearch }}" aria-label="Search awaiting projects" onchange="this.form.submit()">
                    </label>

                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="await_stage" aria-label="Filter by stage" onchange="this.form.submit()">
                            <option value="all" @selected($awaitStage === 'all')>All Stages</option>
                            <option value="awarded" @selected($awaitStage === 'awarded')>Awarded</option>
                            <option value="popending" @selected($awaitStage === 'popending')>PO Pending</option>
                        </select>
                    </span>

                    @if($branches->count() > 1)
                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                        <select name="await_branch" aria-label="Filter by branch" onchange="this.form.submit()">
                            <option value="">All Branches</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}" @selected($awaitBranch === $branch->id)>{{ $branch->short_name }}</option>
                            @endforeach
                        </select>
                    </span>
                    @endif
                </form>
            </div>
        </header>
        <div class="table-wrap page">
            <table @class(['table', 'hide-value' => ! $showProjectValues]) id="awaitList">
                <thead>
                    <tr>
                        <th class="dt-no">Sl No</th>
                        <th>Stage</th>
                        <th>Quote / Project</th>
                        <th>Client</th>
                        <th>Subject</th>
                        <th>Branch</th>
                        @if($showProjectValues)<th class="num">Value (AED)</th>@endif
                        @include('partials.date-sort', ['sortKey' => 'since_sort', 'sortPage' => 'awaiting_po_page', 'sortAnchor' => 'activationTable', 'sortLabel' => 'Since', 'sortDefault' => 'none'])
                        <th class="ta-r">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $hasAwaiting = false;
                        $awaitRowNo = $awaitingPager?->firstItem() ?? 1;
                    @endphp

                    {{-- Uninitiated Awarded Quotations --}}
                    @foreach($awardedWithoutProject as $q)
                        @php $hasAwaiting = true; @endphp
                        <tr>
                            <td class="dt-no aw-idx" data-label="Sl No">{{ $awaitRowNo++ }}</td>
                            <td class="aw-stage"><span class="pill pill-green"><i></i>Awarded</span></td>
                            <td class="strong aw-ref">
                                @can('view', $q)
                                <a href="{{ route('quotations.builder', ['id' => $q->id]) }}" class="pj-link">
                                    {{ $q->quote_number }}
                                </a>
                                @else
                                {{ $q->quote_number }}
                                @endcan
                            </td>
                            <td class="strong aw-client" data-label="Client" title="{{ $q->lead?->company_name ?? 'Client' }}">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($q->lead?->company_name ?? 'Client') }}" aria-hidden="true">{{ \App\Support\Avatar::initials($q->lead?->company_name ?? 'Client') }}</span>
                                    <span class="cell-text">
                                        {{ $q->lead?->company_name ?? 'Client' }}
                                        @if($q->lead?->contact_person)<small>Attn: {{ $q->lead->contact_person }}</small>@endif
                                    </span>
                                </span>
                            </td>
                            <td class="aw-subject" data-label="Subject" title="{{ $q->lead?->subject ?? 'Contract Award' }}">
                                <span class="cell-text">
                                    {{ $q->lead?->subject ?? 'Contract Award' }}
                                    @if($q->lead)<small>{{ $q->lead->departmentLabel() }}</small>@endif
                                </span>
                            </td>
                            <td class="aw-branch"><span class="pill pill-gray">{{ $q->branch->short_name }}</span></td>
                            @if($showProjectValues)<td class="num aw-val"><b>{{ number_format($q->grand_total, 2) }}</b></td>@endif
                            <td class="aw-since" data-label="Since">
                                <span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $q->award_date ? \Carbon\Carbon::parse($q->award_date)->format('d M Y') : $q->updated_at->format('d M Y') }}</span>
                            </td>
                            <td class="ta-r aw-act">
                                @can('projects.create')
                                <form action="{{ route('projects.create-from-quote', $q) }}" method="POST" style="display:inline;">
                                    @csrf
                                    <button class="btn btn-soft btn-sm" type="submit">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-briefcase"/></svg>
                                        Create Project
                                    </button>
                                </form>
                                @else
                                <span style="color:var(--muted)">Accountant only</span>
                                @endcan
                            </td>
                        </tr>
                    @endforeach

                    {{-- Projects Awaiting Client PO --}}
                    @foreach($projectsAwaitingPo as $p)
                        @php $hasAwaiting = true; @endphp
                        <tr>
                            <td class="dt-no aw-idx" data-label="Sl No">{{ $awaitRowNo++ }}</td>
                            <td class="aw-stage"><span class="pill pill-amber"><i></i>PO Pending</span></td>
                            <td class="strong aw-ref">
                                <a href="{{ route('projects.show', $p) }}" class="pj-link">
                                    {{ $p->project_number }}
                                </a>
                            </td>
                            <td class="strong aw-client" data-label="Client" title="{{ $p->client_name }}">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($p->client_name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($p->client_name) }}</span>
                                    <span class="cell-text">
                                        {{ $p->client_name }}
                                        @if($p->lead?->contact_person)<small>Attn: {{ $p->lead->contact_person }}</small>@endif
                                    </span>
                                </span>
                            </td>
                            <td class="aw-subject" data-label="Subject" title="{{ $p->name }}">
                                <span class="cell-text">
                                    {{ $p->name }}
                                    @if($p->lead)<small>{{ $p->lead->departmentLabel() }}</small>@endif
                                </span>
                            </td>
                            <td class="aw-branch"><span class="pill pill-gray">{{ $p->branch->short_name }}</span></td>
                            @if($showProjectValues)<td class="num aw-val"><b>{{ number_format($p->contract_value, 2) }}</b></td>@endif
                            <td class="aw-since" data-label="Since">
                                <span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $p->created_at->format('d M Y') }}</span>
                            </td>
                            <td class="ta-r aw-act">
                                <span class="row-actions">
                                    <span class="project-action-menu">
                                        <button class="act more" type="button" title="Project actions" aria-label="Project actions for {{ $p->project_number }}" aria-haspopup="menu" aria-expanded="false" onclick="toggleProjectActionMenu(event, this)">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-more-vertical"/></svg>
                                        </button>
                                        <div class="popover row-menu" role="menu" hidden>
                                            <a class="pop-item" role="menuitem" href="{{ route('projects.show', $p) }}">
                                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                                <span>View project</span>
                                            </a>
                                            @can('update', $p)
                                            <button class="pop-item" type="button" role="menuitem" onclick="closeProjectActionMenu(); openEditProjectModal(this)"
                                                data-project-id="{{ $p->id }}"
                                                data-project-number="{{ $p->project_number }}"
                                                data-project-name="{{ $p->name }}"
                                                data-client-name="{{ $p->client_name }}"
                                                data-branch-id="{{ $p->branch_id }}"
                                                data-engineer-id="{{ $p->engineer_id }}"
                                                data-contract-value="{{ $p->contract_value }}"
                                                data-start-date="{{ $p->start_date?->format('Y-m-d') }}"
                                                data-expected-end-date="{{ $p->expected_end_date?->format('Y-m-d') }}"
                                                data-description="{{ $p->description }}"
                                                data-client-po-number="{{ $p->client_po_number }}"
                                                data-status-label="{{ $p->statusLabel() }}">
                                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                                <span>Edit project</span>
                                            </button>
                                            @endcan
                                        </div>
                                    </span>
                                @can('projects.open')
                                <button class="btn btn-soft btn-sm" type="button" onclick="openRecordPoModal({{ json_encode($p) }})">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-plus"/></svg>
                                    Add PO
                                </button>
                                @else
                                <span style="color:var(--muted)">Accountant only</span>
                                @endcan
                                </span>
                            </td>
                        </tr>
                    @endforeach

                    @if(!$hasAwaiting)
                        <tr>
                            <td colspan="{{ $showProjectValues ? 9 : 8 }}" class="empty">
                                @if($awaitSearch !== '' || $awaitStage !== 'all' || $awaitBranch)
                                    Nothing matches these filters.
                                @else
                                    Nothing is waiting &mdash; every awarded quotation has an open project.
                                @endif
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>

        {{-- one pager for awarded quotations and PO Pending projects together --}}
        {{ $awaitingPager->withQueryString()->fragment('activationTable')->links() }}
    </section>
    @endunless
</div>

@if(auth()->user()->isEngineer())
    @include('quotations.partials.preview-modal')
@endif

{{-- Edit Project Modal --}}
<div class="modal-wrap" id="editProjectModal" style="display: none;" onclick="if(event.target === this) closeEditProjectModal()">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="editProjectTitle">
        <div class="modal-head">
            <div>
                <h3 id="editProjectTitle">Edit Project</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeEditProjectModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form id="editProjectForm" action="" method="POST">
            @csrf
            @method('PUT')
            <div class="modal-body">
                <div class="form-grid">
                    {{-- Project --}}
                    <div class="form-sec span-2">Project</div>

                    <div class="field span-2">
                        <label class="label req" for="editProjectName">Project Name / Subject</label>
                        <input class="input" id="editProjectName" name="name" type="text" required maxlength="200">
                    </div>

                    <div class="field">
                        <label class="label req" for="editProjectClient">Client / Customer Name</label>
                        <input class="input" id="editProjectClient" name="client_name" type="text" required maxlength="150">
                    </div>

                    <div class="field">
                        <label class="label req" for="editProjectBranch">Branch</label>
                        <select class="select" id="editProjectBranch" name="branch_id" required>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Contract & team --}}
                    <div class="form-sec span-2">Contract &amp; Team</div>

                    <div class="field">
                        <label class="label req" for="editProjectValue">Contract Value (AED)</label>
                        <input class="input" id="editProjectValue" name="contract_value" type="number" step="0.01" min="0" required>
                    </div>

                    <div class="field">
                        <label class="label" for="editProjectEngineer">Assigned Project Engineer</label>
                        <select class="select" id="editProjectEngineer" name="engineer_id">
                            <option value="">Select Project Engineer</option>
                            @foreach($engineers as $engineer)
                                <option value="{{ $engineer->id }}">{{ $engineer->name }} ({{ $engineer->branch?->short_name ?? 'No branch' }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field">
                        <label class="label" for="editProjectPoNumber">Client PO / LPO Number</label>
                        <input class="input" id="editProjectPoNumber" type="text" disabled>
                    </div>

                    <div class="field">
                        <label class="label" for="editProjectStatus">Current Status</label>
                        <input class="input" id="editProjectStatus" type="text" disabled>
                    </div>

                    {{-- Schedule --}}
                    <div class="form-sec span-2">Schedule</div>

                    <div class="field">
                        <label class="label" for="editProjectStartDate">Target Start Date</label>
                        <input class="input" id="editProjectStartDate" name="start_date" type="date">
                    </div>

                    <div class="field">
                        <label class="label" for="editProjectEndDate">Target Completion Date</label>
                        <input class="input" id="editProjectEndDate" name="expected_end_date" type="date">
                    </div>

                    {{-- Scope --}}
                    <div class="form-sec span-2">Scope</div>

                    <div class="field span-2">
                        <label class="label" for="editProjectDescription">Scope of Work & Notes</label>
                        <textarea class="textarea" id="editProjectDescription" name="description" rows="3" maxlength="2000"></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeEditProjectModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Create Project Modal --}}
<div class="modal-wrap" id="projectModal" style="display: none;" onclick="if(event.target === this) closeNewProjectModal()">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="projectModalTitle">
        <div class="modal-head">
            <div>
                <h3 id="projectModalTitle">Create Project</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeNewProjectModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form action="{{ route('projects.store') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field span-2">
                        <label class="label req" for="projName">Project Name / Subject</label>
                        <input class="input" id="projName" name="name" type="text" required placeholder="e.g. Festival City Retail Fitout & Partition Package">
                    </div>

                    <div class="field">
                        <label class="label req" for="projClient">Client / Customer Name</label>
                        <input class="input" id="projClient" name="client_name" type="text" required placeholder="e.g. Al Futtaim Group LLC">
                    </div>

                    <div class="field">
                        <label class="label req" for="projBranch">Branch</label>
                        <select class="select" id="projBranch" name="branch_id" required>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field">
                        <label class="label req" for="projValue">Contract Value (AED)</label>
                        <input class="input" id="projValue" name="contract_value" type="number" step="0.01" min="0" required placeholder="0.00">
                    </div>

                    <div class="field">
                        <label class="label" for="projEngineer">Assigned Project Engineer</label>
                        <select class="select" id="projEngineer" name="engineer_id">
                            <option value="">Select Project Engineer</option>
                            @foreach($engineers as $eng)
                                <option value="{{ $eng->id }}">{{ $eng->name }} ({{ $eng->branch->short_name }})</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- client PO details are optional here: they can be recorded later --}}
                    <div class="field">
                        <label class="label" for="projPoNumber">Client PO / LPO Number</label>
                        <input class="input" id="projPoNumber" name="client_po_number" type="text" placeholder="Optional — can be added later">
                    </div>

                    <div class="field">
                        <label class="label" for="projPoDate">Client PO Date</label>
                        <input class="input" id="projPoDate" name="client_po_date" type="date">
                    </div>

                    <div class="field">
                        <label class="label" for="projStartDate">Target Start Date</label>
                        <input class="input" id="projStartDate" name="start_date" type="date" value="{{ date('Y-m-d') }}">
                    </div>

                    <div class="field">
                        <label class="label" for="projEndDate">Target Completion Date</label>
                        <input class="input" id="projEndDate" name="expected_end_date" type="date">
                    </div>

                    <div class="field span-2">
                        <label class="label" for="projPoFile">Client PO Document</label>
                        <input class="input" id="projPoFile" name="po_file" type="file" accept=".pdf,.png,.jpg,.jpeg">
                    </div>

                    <div class="field span-2">
                        <label class="label" for="projDesc">Scope of Work & Notes</label>
                        <textarea class="textarea" id="projDesc" name="description" rows="3" placeholder="Key specifications, milestones, and scope summary..."></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeNewProjectModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Create Project
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Record Client PO Modal --}}
<div class="modal-wrap" id="recordPoModal" style="display: none;">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="recordPoTitle">
        <div class="modal-head">
            <div>
                <h3 id="recordPoTitle">Record Client PO</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeRecordPoModal()" aria-label="Close">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>

        <form id="recordPoForm" action="" method="POST" enctype="multipart/form-data">
            @csrf
            <div class="modal-body">
                <div class="form-grid">
                    <div class="field span-2">
                        <label class="label req" for="inPoNumber">Client PO / LPO Number</label>
                        <input class="input" id="inPoNumber" name="client_po_number" type="text" required placeholder="e.g. PO-2026-904">
                    </div>

                    <div class="field">
                        <label class="label req" for="inPoDate">PO Issue Date</label>
                        <input class="input" id="inPoDate" name="client_po_date" type="date" required value="{{ date('Y-m-d') }}">
                    </div>

                    <div class="field">
                        <label class="label req" for="inPoAmount">PO Amount (AED)</label>
                        <input class="input" id="inPoAmount" name="client_po_amount" type="number" step="0.01" min="0.01" required>
                    </div>

                    <div class="field span-2">
                        <label class="label req" for="inPoFile">Attach Client PO Document (PDF / Scan)</label>
                        <input class="input" id="inPoFile" name="po_file" type="file" accept=".pdf,.png,.jpg,.jpeg" required>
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

<script>
    let activeProjectActionMenu = null;

    function closeProjectActionMenu() {
        if (!activeProjectActionMenu) return;
        activeProjectActionMenu.menu.hidden = true;
        activeProjectActionMenu.button.setAttribute('aria-expanded', 'false');
        activeProjectActionMenu = null;
    }

    function toggleProjectActionMenu(event, button) {
        event.stopPropagation();
        if (activeProjectActionMenu?.button === button) {
            closeProjectActionMenu();
            return;
        }

        closeProjectActionMenu();
        const menu = button.nextElementSibling;
        menu.hidden = false;
        const bounds = button.getBoundingClientRect();
        const menuWidth = menu.offsetWidth;
        const menuHeight = menu.offsetHeight;
        let top = bounds.bottom + 6;
        if (top + menuHeight > window.innerHeight - 8) {
            top = Math.max(8, bounds.top - menuHeight - 6);
        }

        menu.style.left = Math.max(8, Math.min(bounds.right - menuWidth, window.innerWidth - menuWidth - 8)) + 'px';
        menu.style.top = top + 'px';
        button.setAttribute('aria-expanded', 'true');
        activeProjectActionMenu = { button, menu };
    }

    document.addEventListener('click', function (event) {
        if (!event.target.closest('.project-action-menu')) closeProjectActionMenu();
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeProjectActionMenu();
    });
    document.addEventListener('scroll', closeProjectActionMenu, { passive: true, capture: true });
    window.addEventListener('resize', closeProjectActionMenu);

    document.addEventListener('click', function (event) {
        const row = event.target.closest('tr.row-edit-trigger');
        if (!row || event.target.closest('a, button, input, select, textarea, label')) return;
        const editButton = row.querySelector('.act.edit');
        if (editButton) openEditProjectModal(editButton);
    });

    function openEditProjectModal(button) {
        const project = button.dataset;
        const form = document.getElementById('editProjectForm');

        document.getElementById('editProjectTitle').textContent = 'Edit Project · ' + project.projectNumber;
        document.getElementById('editProjectName').value = project.projectName;
        document.getElementById('editProjectClient').value = project.clientName;
        document.getElementById('editProjectBranch').value = project.branchId;
        document.getElementById('editProjectEngineer').value = project.engineerId;
        document.getElementById('editProjectValue').value = project.contractValue;
        document.getElementById('editProjectPoNumber').value = project.clientPoNumber || 'Not recorded';
        document.getElementById('editProjectStartDate').value = project.startDate;
        document.getElementById('editProjectEndDate').value = project.expectedEndDate;
        document.getElementById('editProjectStatus').value = project.statusLabel;
        document.getElementById('editProjectDescription').value = project.description;
        form.action = '/projects/' + project.projectId;
        document.getElementById('editProjectModal').style.display = 'grid';
    }

    function closeEditProjectModal() {
        document.getElementById('editProjectModal').style.display = 'none';
    }

    function openNewProjectModal() {
        document.getElementById('projectModal').style.display = 'grid';
    }

    function closeNewProjectModal() {
        document.getElementById('projectModal').style.display = 'none';
    }

    function openRecordPoModal(project) {
        document.getElementById('recordPoTitle').textContent = 'Record PO · ' + project.project_number;
        document.getElementById('recordPoForm').action = '/projects/' + project.id + '/po';
        document.getElementById('inPoAmount').value = project.contract_value || '';
        document.getElementById('recordPoModal').style.display = 'grid';
    }

    function closeRecordPoModal() {
        document.getElementById('recordPoModal').style.display = 'none';
    }
</script>
@endsection

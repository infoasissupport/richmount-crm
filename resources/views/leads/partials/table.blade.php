{{--
    Lead list table shared by the dashboard (Recent Leads) and Lead Management, same columns and cells as the prototype.
    Needs: $leads (paginator, eager-load assignedEngineer, createdBy, branch, latestQuotation, projects).
    Optional: $emptyText, $nameHeader (name column heading, default "Client Name"). Include leads.partials.row-tools once on the page for the ⋮ menu, Quick view and edit buttons.
--}}
<div class="table-wrap recent-wrap">
    <table class="table" id="recentTable">
        <thead>
            <tr>
                <th class="rl-no">Sl No</th>
                <th>Lead No</th>
                <th>{{ $nameHeader ?? 'Client Name' }}</th>
                <th>Assigned To</th>
                <th>Source</th>
                <th>Status</th>
                <th>
                    Date 
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true">
                        <use href="#i-arrow-down"/>
                    </svg>
                </th>
                <th>Recorded By</th>
                <th class="ta-c">Action</th>
            </tr>
        </thead>
        @php
            // avatar initials + colour (App\Support\Avatar, shared with the Quotations table)
            $initials = fn ($name) => \App\Support\Avatar::initials($name);
            $avTone = fn ($name) => \App\Support\Avatar::tone($name);
        @endphp
        <tbody>
            @forelse($leads as $lead)
                @php
                    [$srcIcon, $srcTone] = $lead->sourceStyle();
                    $leadName = $lead->customer_name ?: $lead->company_name;
                    // fields for the shared Edit Lead modal (leads.partials.form-modal)
                    $editLead = $lead->only(['id', 'lead_number', 'company_name', 'subject', 'contact_person', 'phone', 'email', 'rfq_number',
                        'branch_id', 'assigned_engineer_id', 'source', 'estimated_value', 'notes', 'stage'])
                        + ['lead_date' => $lead->lead_date?->format('Y-m-d'), 'recorded_by' => $lead->createdBy?->name];
                @endphp
                <tr class="lead-row @can('update', $lead) clickable @endcan" @can('update', $lead) data-edit-lead='@json($editLead)' @endcan>
                    <td class="rl-no">{{ $loop->iteration + ($leads->currentPage() - 1) * $leads->perPage() }}</td>
                    <td class="rl-leadno">{{ $lead->lead_number }}</td>
                    <td class="strong rl-name" title="{{ $leadName }}">
                        <span class="cell-who">
                            <span class="avatar sm av-{{ $avTone($leadName) }}" aria-hidden="true">{{ $initials($leadName) }}</span>
                            <span class="cell-text">
                                <a href="{{ route('leads.show', $lead) }}" class="rl-link">{{ $leadName }}</a>
                            </span>
                        </span>
                    </td>
                    <td class="rl-field rl-eng" data-label="Assigned To">
                        @if($lead->assignedEngineer)
                            <span class="cell-who">
                                <span class="avatar sm av-{{ $avTone($lead->assignedEngineer->name) }}" aria-hidden="true">{{ $initials($lead->assignedEngineer->name) }}</span>
                                <span class="cell-text">
                                    {{ $lead->assignedEngineer->name }}
                                    <small>Project Engineer</small>
                                </span>
                            </span>
                        @else
                            <span style="color: var(--muted); font-size: 11px;">Unassigned</span>
                        @endif
                    </td>
                    <td class="rl-field rl-src" data-label="Source">
                        <span class="pill pill-{{ $srcTone }} src-pill">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $srcIcon }}"/></svg>
                            {{ $lead->source ?: 'Direct' }}
                        </span>
                    </td>
                    <td class="rl-status">
                        <span class="pill pill-{{ $lead->statusTone() }}"><i></i>{{ $lead->statusLabel() }}</span>
                    </td>
                    <td class="rl-field rl-date" data-label="Date">
                        <span class="cell-date">
                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true">
                                <use href="#i-calendar"/>
                            </svg>
                            {{ $lead->lead_date ? $lead->lead_date->format('d M Y') : $lead->created_at->format('d M Y') }}
                        </span>
                    </td>
                    {{-- who recorded the lead: name only --}}
                    <td class="rl-field rl-recorded" data-label="Recorded By">
                        @if($lead->createdBy)
                            <span class="cell-who">
                                <span class="avatar sm av-{{ $avTone($lead->createdBy->name) }}" aria-hidden="true">{{ $initials($lead->createdBy->name) }}</span>
                                <span class="cell-text">{{ $lead->createdBy->name }}</span>
                            </span>
                        @else
                            <span style="color: var(--muted); font-size: 11px;">—</span>
                        @endif
                    </td>
                    <td class="ta-c rl-act">
                        <span class="row-actions">
                            <a href="{{ route('leads.show', $lead) }}" class="act view" title="View Lead Details">
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true">
                                    <use href="#i-eye"/>
                                </svg>
                                <span class="act-label">View</span>
                            </a>
                            @can('update', $lead)
                            <button type="button" class="act edit" title="Edit Lead" aria-label="Edit {{ $leadName }}" data-edit-lead='@json($editLead)'>
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true">
                                    <use href="#i-edit"/>
                                </svg>
                                <span class="act-label">Edit</span>
                            </button>
                            @endcan
                            @can('close', $lead)
                            @php
                                $closeLead = ['url' => route('leads.close', $lead), 'number' => $lead->lead_number];
                            @endphp
                            <button type="button" class="act close-lead" title="Close Lead" aria-label="Close {{ $leadName }}" data-close-lead='@json($closeLead)'>
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                                <span class="act-label">Close</span>
                            </button>
                            @endcan
                            @php
                                // next workflow step, same rules as the prototype's nextStep()
                                $q = ($lead->latestQuotation && auth()->user()?->can('view', $lead->latestQuotation))
                                    ? $lead->latestQuotation
                                    : null;
                                $project = $lead->projects->first();

                                    $hasEditableQuote = $q && in_array($q->status, ['draft', 'rejected'], true);
                                    $canQuoteFromQuick = auth()->user()->can('quotes.create')
                                        && ($hasEditableQuote || $lead->canCreateQuotation());

                                    // data for the Quick view drawer
                                    $quick = [
                                        'name' => $leadName,
                                        'initials' => $initials($leadName),
                                        'tone' => $avTone($leadName),
                                        'subject' => $lead->subject,
                                        'status' => $lead->statusLabel(),
                                        'statusTone' => $lead->statusTone(),
                                        'stage' => $lead->stage,
                                        'url' => route('leads.show', $lead),
                                        'edit' => auth()->user()->can('update', $lead) ? $editLead : null,
                                        'createQuoteUrl' => $canQuoteFromQuick
                                            ? ($hasEditableQuote
                                                ? route('quotations.builder', ['id' => $q->id])
                                                : route('quotations.builder', ['lead' => $lead->id]))
                                            : null,
                                        'createQuoteLabel' => $hasEditableQuote
                                            ? ($q->status === 'rejected' ? 'Edit Rejected Quotation' : 'Open Draft Quotation')
                                            : 'Create Quotation',
                                    'rows' => array_values(array_filter([
                                        ['Lead No', $lead->lead_number],
                                        ['Company', $lead->company_name ?: '—'],
                                        ['Contact', collect([$lead->contact_person, $lead->phone])->filter()->implode(' · ') ?: '—'],
                                        ['Project Subject', $lead->subject ?: '—'],
                                        ['Branch', $lead->branch?->name ?? '—'],
                                        ['Assigned Engineer', $lead->assignedEngineer?->name ?? 'Unassigned'],
                                        ['Source', $lead->source ?: '—'],
                                        ['Estimated Value', $lead->estimated_value > 0 ? 'AED ' . number_format($lead->estimated_value) : '—'],
                                        ['Created', $lead->created_at->format('d M Y')],
                                        $q ? ['Quotation', $q->displayNumber() . ' · ' . ($q->status === 'rejected' ? 'Revision Req.' : ($q->status === 'pending' ? 'Pending Approval' : ucfirst($q->status)))] : null,
                                        $project ? ['Project', $project->project_number] : null,
                                    ])),
                                ];
                            @endphp
                            <button type="button" class="act act-quick" title="Quick view" aria-label="Quick view of {{ $leadName }}" data-quick-view='@json($quick)'>
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-panel-right"/></svg>
                            </button>
                        </span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td class="empty" colspan="9" style="padding: 24px; text-align: center; color: var(--muted);">
                        {{ $emptyText ?? 'No leads found.' }}
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

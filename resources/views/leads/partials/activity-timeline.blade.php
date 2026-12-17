{{--
    Activity Timeline card on the lead details page.
    Needs: $lead (with activities.user).
--}}
<section class="card">
    <header class="card-head">
        <h2>
            Activity Timeline
        </h2>
    </header>
    {{-- each entry: who did it (avatar in their role colour, name, time), what happened, and a link to the quotation / project it concerns --}}
    <ul class="events lead-events">
        @forelse($lead->activities as $act)
            @php
                $linkedQuoteId = data_get($act->metadata, 'quotation_id');
                $linkedQuote = $linkedQuoteId && $lead->relationLoaded('quotations')
                    ? $lead->quotations->firstWhere('id', (int) $linkedQuoteId)
                    : null;
                $linkedProjectId = data_get($act->metadata, 'project_id');
                $linkedProject = $linkedProjectId && $lead->relationLoaded('projects')
                    ? $lead->projects->firstWhere('id', (int) $linkedProjectId)
                    : null;
                $timelineLink = null;
                if ($linkedProject && auth()->user()?->can('view', $linkedProject)) {
                    $timelineLink = ['href' => route('projects.show', $linkedProject), 'label' => 'Open Project'];
                } elseif ($linkedQuote && auth()->user()?->can('view', $linkedQuote)) {
                    $timelineLink = [
                        'href' => route('quotations.builder', ['id' => $linkedQuote->id]),
                        'label' => $linkedQuote->status === 'draft' && auth()->user()?->can('update', $linkedQuote) ? 'Edit Draft' : 'Open Quotation',
                    ];
                }
            @endphp
            @include('partials.timeline-entry', ['user' => $act->user, 'at' => $act->created_at, 'text' => $act->text, 'link' => $timelineLink])
        @empty
            <li class="empty-state">No timeline activity logged.</li>
        @endforelse
    </ul>
</section>

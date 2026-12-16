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
    <ul class="events">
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
            @endphp
            <li class="ev">
                <span class="ev-dot"></span>
                <div>
                    <strong>{{ $act->text }}</strong>
                    <small>
                        <time data-local-dt="dot" datetime="{{ $act->created_at->toIso8601String() }}">{{ $act->created_at->format('d M Y · h:i A') }}</time>
                        &bull; {{ $act->user?->name ?? 'System' }}
                        @if($linkedProject && auth()->user()?->can('view', $linkedProject))
                            &bull; <a href="{{ route('projects.show', $linkedProject) }}" style="color: var(--primary); font-weight: 600;">Open Project</a>
                        @elseif($linkedQuote && auth()->user()?->can('view', $linkedQuote))
                            &bull; <a href="{{ route('quotations.builder', ['id' => $linkedQuote->id]) }}" style="color: var(--primary); font-weight: 600;">{{ $linkedQuote->status === 'draft' && auth()->user()?->can('update', $linkedQuote) ? 'Edit Draft' : 'Open Quotation' }}</a>
                        @endif
                    </small>
                </div>
            </li>
        @empty
            <li class="empty-state">No timeline activity logged.</li>
        @endforelse
    </ul>
</section>

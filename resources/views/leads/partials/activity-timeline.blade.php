{{--
    Activity Timeline card on the lead details page.
    Needs: $lead (with activities.user).
--}}
<section class="card">
    <header class="card-head">
        <h2>
            <span class="head-ic">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-clock"/></svg>
            </span>
            Activity Timeline
        </h2>
    </header>
    <ul class="events">
        @forelse($lead->activities as $act)
            <li class="ev">
                <span class="ev-dot"></span>
                <div>
                    <strong>{{ $act->text }}</strong>
                    <small><time data-local-dt="dot" datetime="{{ $act->created_at->toIso8601String() }}">{{ $act->created_at->format('d M Y · h:i A') }}</time> &bull; {{ $act->user?->name ?? 'System' }}</small>
                </div>
            </li>
        @empty
            <li class="empty-state">No timeline activity logged.</li>
        @endforelse
    </ul>
</section>

{{--
    One timeline entry: who did it (avatar in their role colour, name, date and time),
    what happened, and an optional link to the record it concerns.
    Used inside a <ul class="events lead-events">.
    Needs: $user (?User), $at (Carbon), $text (string).
    Optional: $link (array{href: string, label: string}|null).
--}}
<li class="lev">
    @if($user)
        <span class="tb-avatar lev-avatar" data-role="{{ $user->role_name }}" aria-hidden="true">@include('partials.avatar-face', ['faceUser' => $user])</span>
    @else
        <span class="lev-avatar lev-system" aria-hidden="true">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-settings"/></svg>
        </span>
    @endif
    <div class="lev-body">
        <div class="lev-top">
            <strong class="lev-who">{{ $user?->name ?? 'System' }}</strong>
            <span class="lev-when">
                <span class="lev-time lev-date">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                    <time data-local-dt="date" datetime="{{ $at->toIso8601String() }}">{{ $at->format('d M Y') }}</time>
                </span>
                <span class="lev-time lev-clock">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-clock"/></svg>
                    <time data-local-dt="time" datetime="{{ $at->toIso8601String() }}">{{ $at->format('h:i A') }}</time>
                </span>
            </span>
        </div>
        <p class="lev-text">{{ $text }}</p>
        @if(! empty($link))
            <a class="lev-link" href="{{ $link['href'] }}">
                {{ $link['label'] }}
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
            </a>
        @endif
    </div>
</li>

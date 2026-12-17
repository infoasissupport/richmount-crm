{{--
    Notes & Comments card in the right column of the lead details page: the project engineer adds notes, everyone who can open the lead reads them.
    Needs: $lead (with comments.user).
--}}
<section class="card lead-comments" id="leadComments">
    <header class="card-head">
        <h2>
            Engineer Notes &amp; Comments ({{ $lead->comments->count() }})
        </h2>
    </header>

    @can('comment', $lead)
        <form class="lc-form" method="POST" action="{{ route('leads.comments.store', $lead) }}">
            @csrf
            <label class="field">
                <span class="field-label">Add a note or comment</span>
                <textarea name="body" rows="3" maxlength="2000" required placeholder="Site observations, client requests, follow-ups…">{{ old('body') }}</textarea>
            </label>
            <div class="lc-actions">
                <button class="btn btn-secondary btn-sm" type="submit">Post Comment</button>
            </div>
        </form>
    @endcan

    <ul class="lc-list">
        @forelse($lead->comments as $comment)
            @php $author = $comment->user?->name ?? 'Former user'; @endphp
            <li class="lc-item">
                <span class="avatar sm av-{{ \App\Support\Avatar::tone($author) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($author) }}</span>
                <div class="lc-body">
                    <div class="lc-meta">
                        <strong>{{ $author }}</strong>
                        <time data-local-dt="dot" datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->format('d M Y · h:i A') }}</time>
                    </div>
                    <p>{{ $comment->body }}</p>
                </div>
            </li>
        @empty
            <li class="empty-state">No comments yet.</li>
        @endforelse
    </ul>
</section>

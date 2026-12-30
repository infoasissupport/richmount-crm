{{-- Delete Draft from a row (project engineers): one popup for the whole list, filled from the clicked button's data-delete-quote --}}
<div class="modal-wrap confirm-wrap" id="deleteQuoteModal" style="display: none;" onclick="if(event.target === this) closeDeleteQuote()">
    <div class="modal confirm-modal reject-modal" role="dialog" aria-modal="true" aria-labelledby="deleteQuoteTitle">
        <span class="confirm-icon tone-danger" aria-hidden="true">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-x"/></svg>
        </span>
        <h3 id="deleteQuoteTitle">Delete Draft?</h3>
        <p>The draft quotation for <strong data-delete-client>{{ old('delete_quote_client') }}</strong> will be <strong>deleted</strong>. Tell us why it isn't needed.</p>
        <form id="deleteQuoteForm" method="POST" action="{{ old('delete_quote_url') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="delete_quote_url" value="{{ old('delete_quote_url') }}">
            <input type="hidden" name="delete_quote_client" value="{{ old('delete_quote_client') }}">
            <div class="field">
                <label class="label req" for="deleteQuoteReason">Reason for Deleting</label>
                <textarea class="textarea" id="deleteQuoteReason" name="delete_reason" rows="3" required minlength="3" maxlength="1000" placeholder="e.g. Created by mistake, or the client changed the scope.">{{ old('delete_reason') }}</textarea>
                @error('delete_reason')<small class="field-error" style="color: var(--red); font-size: 12px;">{{ $message }}</small>@enderror
            </div>
            <div class="confirm-actions">
                <button class="btn btn-ghost" type="button" onclick="closeDeleteQuote()">Cancel</button>
                <button class="btn btn-danger" type="submit">Delete Draft</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    function openDeleteQuote(d) {
        const wrap = document.getElementById('deleteQuoteModal');
        const form = document.getElementById('deleteQuoteForm');
        if (d) {
            form.action = d.url;
            form.delete_quote_url.value = d.url;
            form.delete_quote_client.value = d.client;
            wrap.querySelector('[data-delete-client]').textContent = d.client;
            form.delete_reason.value = '';
            wrap.querySelectorAll('.field-error').forEach(el => el.remove());
        }
        wrap.style.display = 'flex';
        wrap.classList.add('open');
        setTimeout(() => form.delete_reason.focus(), 50);
    }
    function closeDeleteQuote() {
        const wrap = document.getElementById('deleteQuoteModal');
        wrap.classList.remove('open');
        wrap.style.display = 'none';
    }
    // capture phase: the row itself opens the edit popup when clicked
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-delete-quote]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        openDeleteQuote(JSON.parse(btn.dataset.deleteQuote));
    }, true);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && document.getElementById('deleteQuoteModal').style.display !== 'none') closeDeleteQuote();
    });
    // a rejected reason sends the user back here: reopen the popup with the message
    @if($errors->has('delete_reason') && old('delete_quote_url'))
        document.addEventListener('DOMContentLoaded', () => openDeleteQuote(null));
    @endif
</script>
@endpush

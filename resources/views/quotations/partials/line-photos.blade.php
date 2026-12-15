{{--
    Line item photo strip (up to 3): thumbnails (click to enlarge) with an optional caption, Replace and Remove,
    + "Add photo". Photos upload right away (quotations.line-photo); each keeps a hidden {prefix}[photos][] field
    and a {prefix}[photo_captions][] field so Save and autosave carry them.
    Needs: $prefix (e.g. items[0]), $photos (array of public-disk paths), optional $captions. Behaviour: builder script.
--}}
@php
    $isReadOnly = $isReadOnly ?? false;
    $photos = array_values($photos ?? []);
    $captions = array_values($captions ?? []);
@endphp
<div class="li-photo" data-prefix="{{ $prefix }}">
    @foreach($photos as $n => $path)
        <span class="ph">
            <img src="{{ asset('storage/' . $path) }}" alt="Item photo {{ $n + 1 }}" title="Click to enlarge" data-photo-view>
            @unless($isReadOnly)
            <button type="button" data-photo-remove title="Remove photo" aria-label="Remove photo {{ $n + 1 }}">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
            <label class="ph-replace" title="Replace photo">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-image"/></svg>
                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-photo-replace data-plain aria-label="Replace photo {{ $n + 1 }}">
            </label>
            @endunless
            <input type="hidden" name="{{ $prefix }}[photos][]" value="{{ $path }}">
            <input type="text" class="ph-cap" name="{{ $prefix }}[photo_captions][]" value="{{ $captions[$n] ?? '' }}" maxlength="150" placeholder="{{ $isReadOnly ? '' : 'Caption' }}" @readonly($isReadOnly) aria-label="Caption for photo {{ $n + 1 }}">
        </span>
    @endforeach
    @unless($isReadOnly)
    <label class="ph-add" title="Add up to 3 photos" @if(count($photos) >= 3) hidden @endif>
        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-image"/></svg>
        <span class="ph-add-text">{{ count($photos) ? 'Add' : 'Add photo' }}</span>
        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" data-photo-input data-plain aria-label="Add a photo">
    </label>
    @endunless
</div>

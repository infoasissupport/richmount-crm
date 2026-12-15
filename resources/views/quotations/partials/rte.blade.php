{{--
    Line item description editor: Bold, text colour, highlight, bullet / numbered lists, clear formatting.
    The hidden .li-desc textarea keeps the original field name, so saving, autosave and the preview read it as before.
    Needs: $name, $value (saved HTML or plain text), $placeholder. Behaviour: rteInit() in the builder script.
--}}
@php $isReadOnly = $isReadOnly ?? false; @endphp
<div class="rte">
    @unless($isReadOnly)
    <div class="rte-bar" role="toolbar" aria-label="Text formatting">
        <button type="button" class="rte-btn" data-cmd="bold" title="Bold" aria-label="Bold"><b>B</b></button>
        <span class="rte-split">
            <button type="button" class="rte-btn" data-cmd="foreColor" data-color="#c00000" title="Text colour" aria-label="Text colour">
                <span class="rte-a">A</span><i class="rte-chip" style="background: #c00000"></i>
            </button>
            <label class="rte-pick" title="Choose text colour"><span aria-hidden="true">▾</span><input type="color" value="#c00000" data-for="foreColor" aria-label="Choose text colour"></label>
        </span>
        <span class="rte-split">
            <button type="button" class="rte-btn" data-cmd="hiliteColor" data-color="#fff59d" title="Background colour" aria-label="Background colour">
                <span class="rte-bg" style="background: #fff59d">A</span>
            </button>
            <label class="rte-pick" title="Choose background colour"><span aria-hidden="true">▾</span><input type="color" value="#fff59d" data-for="hiliteColor" aria-label="Choose background colour"></label>
        </span>
        <span class="rte-sep" aria-hidden="true"></span>
        <button type="button" class="rte-btn" data-cmd="insertUnorderedList" title="Bullet list" aria-label="Bullet list">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><circle cx="5" cy="7" r="1.6" fill="currentColor"/><circle cx="5" cy="12" r="1.6" fill="currentColor"/><circle cx="5" cy="17" r="1.6" fill="currentColor"/><path d="M10 7h10M10 12h10M10 17h10" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>
        </button>
        <button type="button" class="rte-btn" data-cmd="insertOrderedList" title="Numbered list" aria-label="Numbered list">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><text x="2" y="9" font-size="7" font-family="Arial" fill="currentColor">1</text><text x="2" y="15" font-size="7" font-family="Arial" fill="currentColor">2</text><text x="2" y="21" font-size="7" font-family="Arial" fill="currentColor">3</text><path d="M10 7h10M10 13h10M10 19h10" stroke="currentColor" stroke-width="2" stroke-linecap="round" fill="none"/></svg>
        </button>
        <span class="rte-sep" aria-hidden="true"></span>
        <button type="button" class="rte-btn" data-cmd="removeFormat" title="Clear formatting" aria-label="Clear formatting">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
        </button>
    </div>
    @endunless
    <div class="rte-area" contenteditable="{{ $isReadOnly ? 'false' : 'true' }}" role="textbox" aria-multiline="true" aria-readonly="{{ $isReadOnly ? 'true' : 'false' }}" aria-label="Item description" data-placeholder="{{ $placeholder }}"></div>
    <textarea class="li-desc" name="{{ $name }}" hidden>{{ $value }}</textarea>
</div>

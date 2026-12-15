{{--
    Section heading row in the builder's line items (e.g. PRELIMINARIES): a title across the table, no qty / price,
    with the section's live subtotal. Move up / down moves the whole section with its items.
    Saved with type=section (QuotationService::lineItemRows). Needs: $prefix (e.g. items[3]), $value.
--}}
@php $isReadOnly = $isReadOnly ?? false; @endphp
<tr class="section-row">
    <td class="li-no" aria-hidden="true" style="text-align: center;">
        <span class="sec-badge" title="Section Heading">
            <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-menu"/></svg>
        </span>
    </td>
    <td colspan="4">
        <div class="sec-head">
            <input class="li-in li-section" list="sectionSuggestions" name="{{ $prefix }}[description]" value="{{ $value }}" maxlength="200" placeholder="Section heading, e.g. PRELIMINARIES" aria-label="Section heading" @readonly($isReadOnly)>
            @unless($isReadOnly)
            <button class="btn btn-soft btn-sm sec-add-item" type="button" onclick="addItemToSection(this)" title="Add a line item at the end of this section">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                Add Line Item
            </button>
            @endunless
        </div>
        <input type="hidden" name="{{ $prefix }}[type]" value="section">
    </td>
    <td class="num sec-subtotal" title="Section subtotal"><small>Subtotal</small><b>AED 0.00</b></td>
    <td class="ta-c" style="white-space: nowrap;">
        @unless($isReadOnly)
        <div class="row-actions li-acts">
            <button type="button" class="act" onclick="moveRowUp(this)" title="Move section up (with its items)" aria-label="Move section up">
                <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-up"/></svg>
            </button>
            <button type="button" class="act" onclick="moveRowDown(this)" title="Move section down (with its items)" aria-label="Move section down">
                <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-down"/></svg>
            </button>
            <button type="button" class="act" onclick="removeSectionRow(this)" title="Remove section heading (its items stay)" aria-label="Remove section">
                <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        @endunless
    </td>
</tr>

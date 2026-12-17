{{--
    One line item row in the builder: description editor, photos, row type (Priced / Included / Excluded /
    Description only), qty, unit, rate and the calculated amount, which approvers may override.
    Used for saved rows, the first empty row and (with prefix __PREFIX__) the template for "Add Line Item".
    Needs: $prefix (e.g. items[3]), $number, $item (QuotationLineItem or null), $canOverrideAmount, $rowspan.
--}}
@php
    $isReadOnly = $isReadOnly ?? false;
    $kind = $item?->isNote() ? 'note' : ($item->pricing ?? 'priced');
    $unpriced = in_array($kind, ['included', 'excluded', 'note'], true);
    $manual = (bool) ($item->manual_amount ?? false);
    $amount = (float) ($item->total_amount ?? 0);
    $rowspan ??= 1;
    $cellAttrs = $rowspan > 1 ? 'rowspan="' . $rowspan . '"' : '';
@endphp
<tr class="item-row {{ $unpriced ? 'is-unpriced' : '' }} {{ $kind === 'note' ? 'is-note' : '' }}" data-kind="{{ $kind }}">
    <td class="li-no" {!! $cellAttrs !!}><span class="li-no-badge">{{ $number }}</span></td>
    <td>
        @include('quotations.partials.rte', ['name' => "{$prefix}[description]", 'value' => $item->description ?? '', 'placeholder' => 'Item specifications & scope', 'isReadOnly' => $isReadOnly])
        {{-- one tool line under the editor: photos, row type, hide qty / rate, + sub-description --}}
        <div class="li-tools">
        @include('quotations.partials.line-photos', ['prefix' => $prefix, 'photos' => $item->photos ?? [], 'captions' => $item->photo_captions ?? [], 'isReadOnly' => $isReadOnly])
        <div class="li-opts">
            <input type="hidden" class="li-type" name="{{ $prefix }}[type]" value="{{ $kind === 'note' ? 'note' : 'item' }}">
            <input type="hidden" class="li-pricing" name="{{ $prefix }}[pricing]" value="{{ $kind === 'note' ? 'priced' : $kind }}">
            <span class="select-wrap mini li-kind-wrap">
                <select class="li-kind" aria-label="Row type" onchange="applyRowKind(this.closest('tr'))" @if($isReadOnly) aria-disabled="true" tabindex="-1" @endif>
                    <option value="priced" @selected($kind === 'priced')>Priced item</option>
                    <option value="included" @selected($kind === 'included')>Included</option>
                    <option value="excluded" @selected($kind === 'excluded')>Excluded</option>
                    <option value="note" @selected($kind === 'note')>Description only</option>
                </select>
            </span>
            <label class="li-hide" @if(! in_array($kind, ['included', 'excluded'], true)) hidden @endif title="Print one Included / Excluded cell instead of qty, unit, rate and price">
                <input type="hidden" name="{{ $prefix }}[hide_pricing]" value="0">
                <input type="checkbox" name="{{ $prefix }}[hide_pricing]" value="1" @checked($item->hide_pricing ?? false) @if($isReadOnly) aria-disabled="true" tabindex="-1" @endif>
                Hide qty / rate
            </label>
            @unless($isReadOnly)
            <button type="button" class="btn btn-ghost btn-xs subdesc-add-btn" onclick="addSubDescRow(this)" title="Add a sub-description line to this item" aria-label="Add a sub-description line">+ Sub-desc</button>
            @endunless
        </div>
        </div>
    </td>
    <td class="num" {!! $cellAttrs !!}>
        <input class="li-in li-qty" type="number" step="any" min="0" name="{{ $prefix }}[quantity]" value="{{ $item && (float) $item->quantity > 0 ? (float) $item->quantity : '' }}" placeholder="0" oninput="calcRow(this)" @disabled($kind === 'note') @readonly($isReadOnly)>
    </td>
    <td {!! $cellAttrs !!}>
        @php
            // a new row starts at "None"; pick Nos, Sqm, M², Lsm or M³ when it applies
            $unitValue = (string) ($item->unit ?? '');
            // a unit saved before the dropdown (e.g. Mtr) stays selectable so the row keeps it
            $unitOptions = in_array($unitValue, \App\Models\QuotationLineItem::UNITS, true) || $unitValue === ''
                ? \App\Models\QuotationLineItem::UNITS
                : [...\App\Models\QuotationLineItem::UNITS, $unitValue];
        @endphp
        <span class="select-wrap mini li-unit-wrap">
            <select class="li-in li-unit" name="{{ $prefix }}[unit]" aria-label="Unit" @disabled($kind === 'note') @if($isReadOnly) aria-disabled="true" tabindex="-1" @endif>
                <option value="" @selected($unitValue === '')>None</option>
                @foreach($unitOptions as $unitOption)
                    <option value="{{ $unitOption }}" @selected($unitOption === $unitValue)>{{ $unitOption }}</option>
                @endforeach
            </select>
        </span>
    </td>
    <td class="num" {!! $cellAttrs !!}>
        <input class="li-in li-price" type="number" step="0.01" min="0" name="{{ $prefix }}[unit_price]" value="{{ $item && (float) $item->unit_price > 0 ? (float) $item->unit_price : '' }}" placeholder="0" oninput="calcRow(this)" @disabled($unpriced) @readonly($isReadOnly)>
    </td>
    <td class="num li-total" {!! $cellAttrs !!}>
        <b>{{ $unpriced ? ($kind === 'note' ? '—' : ucfirst($kind)) : 'AED ' . number_format($amount, 2) }}</b>
        @if($canOverrideAmount)
            <span class="li-amount-wrap" @if(! $manual) hidden @endif>
                <input type="hidden" class="li-manual" name="{{ $prefix }}[manual_amount]" value="{{ $manual ? 1 : 0 }}">
                <input class="li-in li-amount" type="number" step="0.01" min="0" name="{{ $prefix }}[amount]" value="{{ $manual ? $amount : '' }}" oninput="calcRow(this)" @readonly($isReadOnly) aria-label="Amount override (AED)">
            </span>
            @if($manual && ! $isReadOnly)
            {{-- only an amount already typed by an approver can be switched back to Qty × Rate; new overrides are no longer offered --}}
            <button type="button" class="li-override" onclick="toggleAmountOverride(this)" @if($unpriced) hidden @endif title="Use Qty × Rate again">Use Qty × Rate</button>
            @endif
        @elseif($manual)
            {{-- an approver's typed amount: sent back unchanged (the server keeps it only while qty and rate are unchanged) --}}
            <input type="hidden" class="li-manual" name="{{ $prefix }}[manual_amount]" value="1">
            <input type="hidden" class="li-amount" name="{{ $prefix }}[amount]" value="{{ $amount }}">
            <small class="li-override-note">Set by approver</small>
        @endif
    </td>
    <td class="ta-c" style="white-space: nowrap;">
        @unless($isReadOnly)
        <div class="row-actions li-acts">
            <button type="button" class="act" onclick="moveRowUp(this)" title="Move up" aria-label="Move up">
                <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-up"/></svg>
            </button>
            <button type="button" class="act" onclick="moveRowDown(this)" title="Move down" aria-label="Move down">
                <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-down"/></svg>
            </button>
            <button type="button" class="act" onclick="removeRow(this)" title="Remove item" aria-label="Remove item">
                <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        @endunless
    </td>
</tr>

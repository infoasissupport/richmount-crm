{{--
    A clause box in the quotation builder (Terms & Conditions, Payment Terms): one clause per line, with
    "Templates" (company-wide saved sets: use, save the current text, delete) and "Add from catalog"
    (a standard set, then single clauses added as the next numbered line). Behaviour: builder script.
    Needs: $kind (terms | payment), $name (form field), $label, $value, $placeholder,
    $standardSet, $standardLabel, $standardHint, $catalog (group => list of clauses).
--}}
@php
    $inputId = $kind . 'ClauseInput';
    $isReadOnly = $isReadOnly ?? false;
@endphp
<div class="field full clause-field" data-kind="{{ $kind }}">
    <div class="clause-head">
        <label for="{{ $inputId }}" class="field-label" style="margin-bottom: 0;">{{ $label }}</label>
        @unless($isReadOnly)
        <div class="head-actions">
            <div class="catalog-wrap">
                <button class="btn btn-ghost btn-sm" type="button" data-menu-btn="{{ $kind }}TemplateMenu" aria-haspopup="menu" aria-expanded="false" aria-controls="{{ $kind }}TemplateMenu">
                    Templates
                </button>
                <div class="popover catalog-menu" id="{{ $kind }}TemplateMenu" role="menu" hidden>
                    <div class="pop-head">Saved {{ strtolower($label) }}</div>
                    <div class="tpl-list" data-template-list="{{ $kind }}"></div>
                    <div class="pop-div"></div>
                    <button type="button" class="pop-item" role="menuitem" data-template-save="{{ $kind }}" data-target="{{ $inputId }}">
                        <span><strong>Save current as template…</strong><br><small>Everyone creating quotations can reuse it</small></span>
                    </button>
                </div>
            </div>
            <div class="catalog-wrap">
                <button class="btn btn-ghost btn-sm" type="button" data-menu-btn="{{ $kind }}CatalogMenu" aria-haspopup="menu" aria-expanded="false" aria-controls="{{ $kind }}CatalogMenu">
                    Add from catalog
                </button>
                <div class="popover catalog-menu" id="{{ $kind }}CatalogMenu" role="menu" hidden>
                    <div class="pop-head">Standard set</div>
                    <button type="button" class="pop-item" role="menuitem" data-clause-add="{{ $standardSet }}" data-clause-set="1" data-target="{{ $inputId }}">
                        <span><strong>{{ $standardLabel }}</strong><br><small>{{ $standardHint }}</small></span>
                    </button>
                    @foreach($catalog as $group => $clauses)
                        <div class="pop-div"></div>
                        <div class="pop-head">{{ $group }}</div>
                        @foreach($clauses as $clause)
                            <button type="button" class="pop-item" role="menuitem" data-clause-add="{{ $clause }}" data-target="{{ $inputId }}">
                                <span>{{ $clause }}</span>
                            </button>
                        @endforeach
                    @endforeach
                </div>
            </div>
        </div>
        @endunless
    </div>
    <textarea id="{{ $inputId }}" name="{{ $name }}" rows="5" maxlength="5000" placeholder="{{ $placeholder }}" @readonly($isReadOnly)>{{ $value }}</textarea>
</div>

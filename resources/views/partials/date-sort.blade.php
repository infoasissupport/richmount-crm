{{--
    Date heading of a table with up / down arrows; the arrow in use is coloured. Clicking it turns the order round.
    Needs $sortKey (query key ending in "_sort") and $sortPage (the table's page key, reset to page 1).
    Optional: $sortLabel, $sortAnchor (section to jump back to), $sortClear (other sort keys of the same table),
    $sortDefault ("asc", or "none" when the table does not start in the order of this date).
--}}
@php
    $sortDirection = \App\Support\DateSort::direction($sortKey, $sortDefault ?? 'desc');
    $sortNext = $sortDirection === 'desc' ? 'asc' : 'desc';
    $sortUrl = request()->fullUrlWithQuery([$sortKey => $sortNext, $sortPage => null] + array_fill_keys($sortClear ?? [], null));
    $sortTitle = $sortNext === 'asc' ? 'Show oldest first' : 'Show newest first';
@endphp
<th class="th-sort" aria-sort="{{ ['asc' => 'ascending', 'desc' => 'descending'][$sortDirection] ?? 'none' }}">
    <a href="{{ $sortUrl }}{{ isset($sortAnchor) ? '#'.$sortAnchor : '' }}" title="{{ $sortTitle }}">
        {{ $sortLabel ?? 'Date' }}
        <span class="sort-arrows" aria-hidden="true">
            <svg class="ic sm sort-up" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-arrow-up"/></svg>
            <svg class="ic sm sort-down" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-arrow-down"/></svg>
        </span>
    </a>
</th>

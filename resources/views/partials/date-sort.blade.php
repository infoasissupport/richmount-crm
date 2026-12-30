{{--
    Date heading of a table with up / down arrows; the arrow in use is coloured. Clicking it turns the order round.
    Needs $sortKey (query key ending in "_sort") and $sortPage (the table's page key, reset to page 1).
    Optional: $sortLabel, $sortAnchor (section to jump back to), $sortClear (other sort keys of the same table),
    $sortDefault ("asc", or "none" when the table does not start in the order of this date).
--}}
@php
    $sortDirection = \App\Support\DateSort::direction($sortKey, $sortDefault ?? 'desc');
    // another column of the table is sorted (partials.column-sort)
    if (is_string(request()->query($sortKey)) && str_contains(request()->query($sortKey), '-')) {
        $sortDirection = null;
    }
    $sortNext = $sortDirection === 'desc' ? 'asc' : 'desc';
    $sortUrl = request()->fullUrlWithQuery([$sortKey => $sortNext, $sortPage => null] + array_fill_keys($sortClear ?? [], null));
    $sortTitle = $sortNext === 'asc' ? 'Show oldest first' : 'Show newest first';
@endphp
<th class="th-sort" aria-sort="{{ ['asc' => 'ascending', 'desc' => 'descending'][$sortDirection] ?? 'none' }}">
    <a href="{{ $sortUrl }}{{ isset($sortAnchor) ? '#'.$sortAnchor : '' }}" title="{{ $sortTitle }}">
        {{ $sortLabel ?? 'Date' }}
        @include('partials.sort-arrows')
    </a>
</th>

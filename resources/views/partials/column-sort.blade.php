{{--
    Headings of a report table with up / down arrows; the arrow in use is coloured. Clicking one turns its order round.
    Needs $sortColumns (column name => label), $sortKey and $sortPage. Optional: $sortAnchor, $sortNumbers (names of amount columns).
--}}
@foreach($sortColumns as $sortColumn => $sortColumnLabel)
    @php
        $columnDirection = \App\Support\TableSort::chosen($sortKey, [$sortColumn])[1] ?? null;
        $columnUrl = request()->fullUrlWithQuery([$sortKey => $sortColumn.($columnDirection === 'asc' ? '-desc' : '-asc'), $sortPage => null]);
    @endphp
    <th @class(['th-sort', 'num' => in_array($sortColumn, $sortNumbers ?? [], true)]) aria-sort="{{ ['asc' => 'ascending', 'desc' => 'descending'][$columnDirection] ?? 'none' }}">
        <a href="{{ $columnUrl }}{{ isset($sortAnchor) ? '#'.$sortAnchor : '' }}" title="Sort by {{ $sortColumnLabel }}">
            {{ $sortColumnLabel }}
            @include('partials.sort-arrows')
        </a>
    </th>
@endforeach

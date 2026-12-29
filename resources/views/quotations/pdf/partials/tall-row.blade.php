{{--
    A tall item row of quotations.pdf.standard as nested blocks instead of a table row, so that dompdf can continue it on
    the next page. Same columns and rules as the items table; the figures print at the top of the row.
    Needs the item loop's variables: $line, $row, $number, $photos, $photosInCell, $widths, $cols, $priced, $hasNoFigures, $qty, $money.
--}}
@php
    $px = fn ($percent) => round(705.7 * $percent / 100, 1); // A4 width less the 44px side margins

    // figure cells right of the description: [column, columns covered, text, css class]
    if ($hasNoFigures($row)) {
        $figures = [[2, $cols - 2, '', '']];
    } elseif ($line->isUnpriced() && $line->hide_pricing) {
        $figures = [[2, $cols - 2, ucfirst($line->pricing), 'b']];
    } else {
        $figures = [
            [2, 1, (float) $line->quantity > 0 ? $qty($line->quantity) : '', ''],
            [3, 1, $line->unit, ''],
        ];
        if ($priced) {
            $figures[] = [4, 1, ! $line->isUnpriced() && (float) $line->unit_price > 0 ? $qty($line->unit_price) : '', ''];
            $figures[] = $line->isUnpriced()
                ? [5, 1, ucfirst($line->pricing), 'b']
                : [5, 1, (float) $line->total_amount > 0 ? $money($line->total_amount) : '', 'r'];
        }
    }
@endphp
<div class="tall">
    <div class="fig" style="left: 0; width: {{ $px($widths[0]) }}px;">{{ $number }}</div>
    @foreach($figures as [$column, $covers, $text, $class])
        <div class="fig {{ $class }}" style="left: {{ $px(array_sum(array_slice($widths, 0, $column))) + 4 }}px; width: {{ $px(array_sum(array_slice($widths, $column, $covers))) - 10 }}px;">@if($class === 'b')<b>{{ $text }}</b>@else{{ $text }}@endif</div>
    @endforeach
    {{-- one nested block per column edge, each drawing the rule on its right (the odd px make up for the border widths) --}}
    @foreach(array_reverse($figures) as [$column, $covers])
        <div class="rule" style="margin-right: {{ $px(array_sum(array_slice($widths, $column, $covers))) - 1.2 }}px;">
    @endforeach
    <div class="desc" style="margin-left: {{ $px($widths[0]) - 1.5 }}px;">
        @include('quotations.pdf.partials.item-description')
    </div>
    @foreach($figures as $figure)</div>@endforeach
</div>

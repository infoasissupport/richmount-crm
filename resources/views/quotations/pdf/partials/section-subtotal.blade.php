{{--
    Subtotal row closing a section in quotations.pdf.standard (section-based quotations).
    Needs: $rows, $sectionTotals (section row index => total), $before (index of the row after the section), $cols, $money.
--}}
@php
    $sectionIndex = collect(array_keys($sectionTotals))->filter(fn ($i) => $i < $before)->last();
@endphp
@if($sectionIndex !== null && $sectionTotals[$sectionIndex] > 0)
    <tr class="sub-t">
        <td colspan="{{ $cols - 1 }}">SUBTOTAL &ndash; {{ $rows[$sectionIndex]['line']->description }}</td>
        <td>AED {{ $money($sectionTotals[$sectionIndex]) }}</td>
    </tr>
@endif

{{-- One cell of pdf.report. Needs $value, $column, $under and the template's $tones, $icon and $fontClass. --}}
@php
    $type = $column['type'];
    $number = fn (float|int $amount): string => number_format($amount, 2).($column['label'] === 'Margin %' ? '%' : '');
@endphp
@if($value instanceof \App\Support\ReportCell && $value->isPill)
    @php [$toneText, $toneBackground] = $tones[$value->tone] ?? $tones['gray']; @endphp
    <td><span class="pill {{ $value->icon ? 'square' : '' }} {{ mb_strlen($value->value) > 34 ? 'long' : '' }} {{ $fontClass($value->value) }}" style="color: {{ $toneText }}; background: {{ $toneBackground }};">@if($value->icon)<img class="cell-icon" src="{{ $icon($value->icon, $toneText) }}" alt="">@else<span class="dot" style="background: {{ $toneText }};"></span>@endif{{ $value->value }}</span></td>
@elseif($value instanceof \App\Support\ReportCell && $value->small)
    <td class="strong">{{ $value->value }}<br><span class="small">{{ $value->small }}</span></td>
@elseif($value instanceof \App\Support\ReportCell)
    <td class="nowrap" style="font-weight: bold; color: {{ $tones[$value->tone][0] }};">{{ $number($value->value) }}</td>
@elseif($type === 'date')
    <td class="nowrap">@if($value)<img class="cell-icon" src="{{ $icon('calendar', '#7A808A') }}" alt="">{{ $value->format('d M Y') }}@else-@endif</td>
@elseif($type === 'person' && filled($value) && $value !== 'Main Float / Company')
    @php [$toneText, $toneBackground] = $tones[\App\Support\Avatar::tone($value)]; @endphp
    <td>
        <table class="person"><tr>
            <td><div class="avatar" style="color: {{ $toneText }}; background: {{ $toneBackground }};">{{ \App\Support\Avatar::initials($value) === '—' ? '-' : \App\Support\Avatar::initials($value) }}</div></td>
            <td class="{{ $fontClass($value) }}">{{ $value }}</td>
        </tr></table>
    </td>
@elseif(in_array($type, ['money', 'amount', 'money_in', 'money_out', 'balance'], true))
    @php
        $amountColor = match (true) {
            $type === 'money_in' => $tones['green'][0],
            $type === 'money_out', $type === 'balance' && $value < 0 => $tones['red'][0],
            $type === 'money' => '#454A53',
            default => '#121418',
        };
    @endphp
    <td class="nowrap" style="color: {{ $amountColor }}; {{ $type === 'money' ? '' : 'font-weight: bold;' }}">{{ $value === null ? (in_array($type, ['money', 'amount'], true) ? '-' : '') : $number($value) }}</td>
@elseif($type === 'count')
    <td><span class="pill" style="color: {{ $tones['gray'][0] }}; background: {{ $tones['gray'][1] }};">{{ $value }}</span></td>
@else
    <td class="{{ $column['label'] === 'Sl No' ? 'sl' : '' }} {{ ['code' => 'nowrap', 'reference' => 'strong nowrap', 'title' => 'strong', 'particulars' => 'capital'][$type] ?? '' }} {{ $fontClass($value) }}" @if($type === 'project') style="font-weight: bold; color: #951A3B; white-space: nowrap;" @endif>{{ $value ?? ($under ? '' : ($type === 'code' ? '-' : '')) }}@if($under)@if($value !== null)<br>@endif<span class="{{ $value === null ? '' : 'small' }} {{ $fontClass($under) }}">{{ $under }}</span>@endif</td>
@endif

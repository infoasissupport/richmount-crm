{{--
    KPI tiles (dashboard, Lead Management, Quotations). Needs $kpis from DashboardService (key, label, value, icon, note, trend, href).
    Optional: $gridClass, e.g. "four" for a four-column row.
    Same look as the Finance / Zoho / Projects figures: no icon, the number carries the card's colour
    (colours come from the card's position, see .kpi:nth-child in style.css; the engineer Rejected card is always red).
--}}
<section class="kpi-grid value-colored {{ $gridClass ?? '' }}" id="kpis" aria-label="Key figures">
    @foreach($kpis as $kpi)
        {{-- a card holding a slot for a future figure: same look as the others, but not a link --}}
        @if(!empty($kpi['placeholder']))
            <div class="kpi kpi-placeholder" data-kpi="{{ $kpi['key'] }}">
                <span class="kpi-value">{{ $kpi['value'] ?? '—' }}</span>
                <span class="kpi-label">{{ $kpi['label'] ?? '' }}</span>
            </div>
            @continue
        @endif
        <a class="kpi" href="{{ $kpi['href'] }}" data-kpi="{{ $kpi['key'] }}" title="Open {{ $kpi['label'] }}">
            @if(!empty($kpi['trend']))
                <span class="kpi-top kpi-top-trend">
                    <span class="kpi-trend {{ $kpi['trend']['direction'] }}" title="vs same period last year">
                        <svg class="ic xs" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true">
                            <use href="#i-arrow-{{ $kpi['trend']['direction'] }}"/>
                        </svg>
                        {{ $kpi['trend']['pct'] }}%
                    </span>
                </span>
            @endif
            <span class="kpi-value">{{ $kpi['value'] }}</span>
            <span class="kpi-label">{{ $kpi['label'] }}</span>
        </a>
    @endforeach
</section>

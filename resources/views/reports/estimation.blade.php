@extends('layouts.app')

{{--
    Reports page for estimation users: work flow with their leads and quotations, and only their own petty cash.
    No project profit, VAT or other users' figures. Needs $reportType (work|cash) and either the
    reports.partials.work-flow and reports.partials.estimation-leads data (work) or $ledger (cash),
    from ReportController::estimationReport.
--}}

@section('title', 'Reports')
@section('page_id', 'reports')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Reports</span>
@endsection

@section('content')
<section class="page-head rep-head rep-head-lined" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Reports</h1>
    </div>
    <nav class="rep-tabs" aria-label="Report type">
        @foreach(['work' => 'Work Flow', 'cash' => 'My Petty Cash'] as $tabKey => $tabLabel)
            <a href="{{ route('reports.index', ['type' => $tabKey]) }}" class="rep-tab {{ $reportType === $tabKey ? 'active' : '' }}" @if($reportType === $tabKey) aria-current="page" @endif>
                {{ $tabLabel }}
            </a>
        @endforeach
    </nav>
</section>

<div class="dash-scroll">

    @if($reportType === 'work')
        @include('reports.partials.work-flow')

    @else
        {{-- only the signed-in estimation user's own cash: where it came from and where it went --}}
        <section class="card fill">
            <header class="card-head ledger-head">
                <div class="ledger-name">
                    <h2>{{ auth()->user()->name }}_Petty Cash</h2>
                </div>
                @include('reports.partials.petty-cash-totals')
                @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only('cash_sort')) + ['type' => 'cash']])
            </header>

            @include('reports.partials.petty-cash-table', ['history' => $ledger['history'], 'sortKey' => 'cash_sort', 'sortPage' => 'cash_page', 'withNotes' => true, 'emptyText' => 'No petty cash received or spent yet.'])
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
    // Date range dropdown: a preset fills the dates and applies at once; Custom Range shows the two date fields
    function applyEstRange(select) {
        var option = select.options[select.selectedIndex];
        var custom = document.getElementById('estCustomRange');
        var from = select.form.elements['date_from'];
        var to = select.form.elements['date_to'];

        if (option.value === 'custom') {
            custom.hidden = false;
            from.focus();
            return;
        }

        custom.hidden = true;
        from.value = option.dataset.from || '';
        to.value = option.dataset.to || '';
        select.form.submit();
    }
</script>
@endpush

{{-- Export Excel / Download PDF buttons in a report table's card header. Needs $exportQuery: the report type, table and its search and filters. --}}
@if(auth()->user()->can('reports.export') || auth()->user()->isSuperAdmin() || auth()->user()->isAccountant())
    <div class="table-export">
        <a class="btn btn-act btn-act-excel" href="{{ route('reports.export', $exportQuery) }}">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
            <span><span class="lbl-wide">Export </span>Excel</span>
        </a>
        <a class="btn btn-pdf" href="{{ route('reports.pdf', $exportQuery) }}">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-file-text"/></svg>
            <span><span class="lbl-wide">Download </span>PDF</span>
        </a>
    </div>
@endif

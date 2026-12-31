{{--
    Work Flow tab for Accountant and Super Admin reports:
    1. VAT Report (UAE FTA VAT 201 Return)
    2. Awarded Quotations
    3. Payments Summary & Detail (To Receive & To Send)
    4. Lead Report
    5. Individual Project Full Expense Report
    6. Transfers Pending
    7. Rejected Expenses - Pending to Resubmit
--}}

{{-- 1. VAT Report --}}
<section class="card" id="workVat">
    <header class="card-head">
        <h2>VAT Report — FTA VAT 201 Return</h2>
        <span class="pill pill-info">{{ $vat['tax_period'] }}</span>
        @include('reports.partials.export-buttons', ['exportQuery' => ['type' => 'work', 'table' => 'vat-201-return']])
    </header>
    <div class="table-wrap recent-wrap">
        <table class="table" id="vatList">
            <thead>
                <tr>
                    <th>VAT Return Box</th>
                    <th class="num">Amount (AED)</th>
                    <th class="num">VAT Amount (AED)</th>
                </tr>
            </thead>
            <tbody>
                <tr class="vat-out">
                    <td class="v-box">
                        <b>Box 1: Standard Rated Supplies (Tax Invoices)</b>
                        <small>Output VAT collected on awarded contracting works</small>
                    </td>
                    <td class="num v-amount" data-label="Amount (AED)">{{ number_format($vat['standard_rated_supplies'], 2) }}</td>
                    <td class="num v-vat rep-pos" data-label="VAT Amount (AED)">{{ number_format($vat['output_vat'], 2) }}</td>
                </tr>
                <tr class="vat-in">
                    <td class="v-box">
                        <b>Box 9: Standard Rated Expenses (Purchases &amp; Receipts)</b>
                        <small>Input VAT paid on site materials, fuel, and supplies</small>
                    </td>
                    <td class="num v-amount" data-label="Amount (AED)">{{ number_format($vat['standard_rated_expenses'], 2) }}</td>
                    <td class="num v-vat rep-neg" data-label="VAT Amount (AED)">{{ number_format($vat['input_vat'], 2) }}</td>
                </tr>
                <tr class="vat-net">
                    <td class="v-box">
                        <b>Box 14: Net VAT Payable to Federal Tax Authority</b>
                        <small>(Output VAT minus Input VAT Recoverable)</small>
                    </td>
                    <td class="num v-amount v-empty" data-label="Amount (AED)">—</td>
                    <td class="num v-vat {{ $vat['net_vat_payable'] >= 0 ? 'rep-primary' : 'rep-pos' }}" data-label="Net VAT payable">
                        AED {{ number_format($vat['net_vat_payable'], 2) }}
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

{{-- 2. Awarded Quotations --}}
<section class="card" id="workAwardedQuotes">
    <header class="card-head recent-head">
        <h2>Awarded Quotations ({{ $awardedQuotes->total() }})</h2>
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#workAwardedQuotes" class="recent-filters table-filters">
                @include('reports.partials.keep-query', ['except' => ['awarded_search', 'awarded_branch', 'awarded_page']])
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="awarded_search" placeholder="Search quote no, lead, client..." aria-label="Search awarded quotations" value="{{ request('awarded_search') }}" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                    <select name="awarded_branch" aria-label="Filter awarded quotations by branch" onchange="this.form.submit()">
                        <option value="">All Branches</option>
                        @foreach($branchOptions as $branchOption)
                            <option value="{{ $branchOption->id }}" @selected((string) request('awarded_branch') === (string) $branchOption->id)>{{ $branchOption->name }}</option>
                        @endforeach
                    </select>
                </span>
            </form>
        </div>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['awarded_search', 'awarded_branch', 'awarded_sort'])) + ['type' => 'work', 'table' => 'awarded-quotations']])
    </header>
    <div class="table-wrap page">
        <table class="table eng-report-table">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    <th>Quote No</th>
                    @include('partials.date-sort', ['sortKey' => 'awarded_sort', 'sortPage' => 'awarded_page', 'sortAnchor' => 'workAwardedQuotes'])
                    <th>Lead No</th>
                    <th>Client Name</th>
                    <th>Project / Subject</th>
                    <th>Branch</th>
                    <th>Prepared By</th>
                    <th class="num">Amount (AED)</th>
                    <th>Project</th>
                </tr>
            </thead>
            <tbody>
                @forelse($awardedQuotes as $quote)
                    @php $qClient = $quote->customer_name ?: ($quote->lead?->company_name ?? '—'); @endphp
                    <tr>
                        <td data-label="Sl No" class="rl-no">{{ $awardedQuotes->firstItem() + $loop->index }}</td>
                        <td data-label="Quote No" class="strong">
                            <a href="{{ route('quotations.builder', ['id' => $quote->id]) }}" class="rl-link">{{ $quote->displayNumber() }}</a>
                        </td>
                        <td data-label="Date">
                            <span class="cell-date">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                {{ ($quote->award_date ?? $quote->quote_date)?->format('d M Y') ?? '—' }}
                            </span>
                        </td>
                        <td data-label="Lead No">{{ $quote->lead?->lead_number ?? '—' }}</td>
                        <td data-label="Client Name" class="strong" title="{{ $qClient }}">
                            <span class="cell-who">
                                <span class="avatar sm av-{{ \App\Support\Avatar::tone($qClient) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($qClient) }}</span>
                                <span class="cell-text">{{ $qClient }}</span>
                            </span>
                        </td>
                        <td data-label="Project / Subject" title="{{ $quote->subject ?: $quote->lead?->subject }}">
                            <span class="cell-text">{{ $quote->subject ?: ($quote->lead?->subject ?? '—') }}</span>
                        </td>
                        <td data-label="Branch">{{ $quote->branch?->name ?? '—' }}</td>
                        <td data-label="Prepared By">{{ $quote->preparedBy?->name ?? '—' }}</td>
                        <td data-label="Amount (AED)" class="num"><b>{{ number_format($quote->grand_total, 2) }}</b></td>
                        <td data-label="Project">
                            @if($quote->project)
                                <a href="{{ route('projects.show', $quote->project) }}" class="pill pill-green">{{ $quote->project->project_number }}</a>
                            @else
                                <span class="pill pill-amber"><i></i>Awaiting Project</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="ta-c empty">{{ request()->filled('awarded_search') || request()->filled('awarded_branch') ? 'No awarded quotations match your filter.' : 'No awarded quotations yet.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $awardedQuotes->links() }}
</section>

{{-- 3. Payments Summary & Detail (To Receive & To Send) --}}
<section class="card" id="workPayments">
    <header class="card-head ledger-head">
        <div class="ledger-name">
            <h2>Payments — To Receive &amp; To Send ({{ $paymentRows->total() }})</h2>
            <small>
                Credit Bills: AED {{ number_format($paymentSummary['credit_bills_total'], 2) }}
                &bull; Vendor POs: AED {{ number_format($paymentSummary['vendor_pos_total'], 2) }}
                &bull; Pending Transfers: AED {{ number_format($paymentSummary['pending_transfers_total'], 2) }}
            </small>
        </div>
        <div class="ledger-stats">
            <div class="ledger-stat">
                <small>Received</small>
                <b class="rep-pos">AED {{ number_format($paymentSummary['total_received'], 2) }}</b>
            </div>
            <div class="ledger-stat">
                <small>Payment to Send</small>
                <b class="rep-neg">AED {{ number_format($paymentSummary['total_payable'], 2) }}</b>
            </div>
            <div class="ledger-stat is-balance">
                <small>Payment to Receive</small>
                <b>AED {{ number_format($paymentSummary['total_receivable'], 2) }}</b>
            </div>
        </div>
    </header>
    <div class="card-head recent-head head-tools">
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#workPayments" class="recent-filters table-filters">
                @include('reports.partials.keep-query', ['except' => ['payment_search', 'payment_direction', 'payment_page']])
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="payment_search" placeholder="Search invoice, bill, PO, party..." aria-label="Search payment details" value="{{ request('payment_search') }}" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                    <select name="payment_direction" aria-label="Filter payments by direction" onchange="this.form.submit()">
                        <option value="">All Directions</option>
                        <option value="outstanding" @selected(request('payment_direction') === 'outstanding')>To Receive (Unpaid)</option>
                        <option value="receive" @selected(request('payment_direction') === 'receive')>All Client Invoices</option>
                        <option value="send" @selected(request('payment_direction') === 'send')>To Send (Payables &amp; Transfers)</option>
                    </select>
                </span>
            </form>
        </div>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['payment_search', 'payment_direction', 'payment_sort'])) + ['type' => 'work', 'table' => 'payment-details']])
    </div>
    <div class="table-wrap page">
        <table class="table eng-report-table">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    <th>Direction</th>
                    <th>Reference No</th>
                    @include('partials.date-sort', ['sortKey' => 'payment_sort', 'sortPage' => 'payment_page', 'sortAnchor' => 'workPayments'])
                    <th>Type</th>
                    <th>Client / Vendor / Staff</th>
                    <th>Project</th>
                    <th class="num">Total (AED)</th>
                    <th class="num">Settled (AED)</th>
                    <th class="num">Balance Due (AED)</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($paymentRows as $pRow)
                    <tr>
                        <td data-label="Sl No" class="rl-no">{{ $paymentRows->firstItem() + $loop->index }}</td>
                        <td data-label="Direction">
                            <span class="pill pill-{{ $pRow['direction_tone'] }}"><i></i>{{ $pRow['direction_label'] }}</span>
                        </td>
                        <td data-label="Reference No" class="strong">{{ $pRow['reference'] }}</td>
                        <td data-label="Date">
                            <span class="cell-date">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                {{ $pRow['date_label'] }}
                            </span>
                        </td>
                        <td data-label="Type">{{ $pRow['kind'] }}</td>
                        <td data-label="Party" class="strong" title="{{ $pRow['party'] }}"><span class="cell-text">{{ $pRow['party'] }}</span></td>
                        <td data-label="Project">
                            @if($pRow['project_id'])
                                <a href="{{ route('reports.project', $pRow['project_id']) }}" class="rl-link">
                                    {{ $pRow['project_number'] }}
                                </a>
                            @else
                                <span class="cell-text">{{ $pRow['project_name'] ?: '—' }}</span>
                            @endif
                        </td>
                        <td data-label="Total (AED)" class="num">{{ number_format($pRow['total'], 2) }}</td>
                        <td data-label="Settled (AED)" class="num rep-pos">{{ number_format($pRow['settled'], 2) }}</td>
                        <td data-label="Balance Due (AED)" class="num {{ $pRow['direction'] === 'send' ? 'rep-neg' : 'rep-primary' }}">
                            <b>{{ number_format($pRow['balance'], 2) }}</b>
                        </td>
                        <td data-label="Status"><span class="pill pill-{{ $pRow['status_tone'] }}"><i></i>{{ $pRow['status'] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="ta-c empty">No receivable or payable records match your filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $paymentRows->links() }}
</section>

{{-- 4. Lead Report --}}
@php
    $today = now()->startOfDay();
    $leadPresets = [
        'all' => ['All Time', null, null],
        'today' => ['Today', $today, $today],
        '7' => ['Last 7 Days', $today->copy()->subDays(6), $today],
        '30' => ['Last 30 Days', $today->copy()->subDays(29), $today],
        'month' => ['This Month', $today->copy()->startOfMonth(), $today],
        'last_month' => ['Last Month', $today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
        'year' => ['This Year', $today->copy()->startOfYear(), $today],
    ];
    $activeLeadRange = 'custom';
    foreach ($leadPresets as $rKey => [, $rFrom, $rTo]) {
        if ((request('lead_date_from') ?: null) === $rFrom?->toDateString() && (request('lead_date_to') ?: null) === $rTo?->toDateString()) {
            $activeLeadRange = $rKey;
            break;
        }
    }
@endphp
<section class="card" id="workLeads">
    <header class="card-head recent-head">
        <h2>Lead Report ({{ $leads->total() }})</h2>
        <form class="recent-filters est-filters" method="GET" action="{{ url()->current() }}#workLeads">
            @include('reports.partials.keep-query', ['except' => ['lead_search', 'lead_view', 'lead_branch', 'lead_date_from', 'lead_date_to', 'lead_page']])
            <label class="search-input recent-search">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                <input type="search" name="lead_search" value="{{ request('lead_search') }}" placeholder="Search lead no, quote no, client..." aria-label="Search lead report">
            </label>
            <span class="select-wrap with-icon est-range">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                <select name="lead_view" aria-label="Filter leads by quote stage" onchange="this.form.submit()">
                    @foreach(\App\Services\ReportService::ESTIMATION_LEAD_VIEW_LABELS as $vKey => $vLabel)
                        <option value="{{ $vKey }}" @selected($leadView === $vKey)>{{ $vKey === 'all' ? 'All Leads' : $vLabel }}</option>
                    @endforeach
                </select>
            </span>
            <span class="select-wrap with-icon est-range">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                <select name="lead_branch" aria-label="Filter leads by branch" onchange="this.form.submit()">
                    <option value="">All Branches</option>
                    @foreach($branchOptions as $branchOption)
                        <option value="{{ $branchOption->id }}" @selected((string) request('lead_branch') === (string) $branchOption->id)>{{ $branchOption->name }}</option>
                    @endforeach
                </select>
            </span>
            <span class="select-wrap with-icon est-range">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                <select aria-label="Lead date range" onchange="applyAccLeadRange(this)">
                    @foreach($leadPresets as $rKey => [$rLabel, $rFrom, $rTo])
                        <option value="{{ $rKey }}" data-from="{{ $rFrom?->toDateString() }}" data-to="{{ $rTo?->toDateString() }}" @selected($activeLeadRange === $rKey)>{{ $rLabel }}</option>
                    @endforeach
                    <option value="custom" @selected($activeLeadRange === 'custom')>Custom Range</option>
                </select>
            </span>
            <span class="est-custom-range" id="accLeadCustomRange" @if($activeLeadRange !== 'custom') hidden @endif>
                <input type="date" name="lead_date_from" value="{{ request('lead_date_from') }}" aria-label="Lead date from">
                <span class="est-range-sep" aria-hidden="true">to</span>
                <input type="date" name="lead_date_to" value="{{ request('lead_date_to') }}" aria-label="Lead date to">
            </span>
            <button class="btn btn-primary btn-sm" type="submit">Apply</button>
        </form>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['lead_search', 'lead_view', 'lead_branch', 'lead_date_from', 'lead_date_to', 'lead_sort'])) + ['type' => 'work', 'table' => 'lead-report']])
    </header>
    <div class="table-wrap page">
        <table class="table eng-report-table">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    <th>Lead No</th>
                    @include('partials.date-sort', ['sortKey' => 'lead_sort', 'sortPage' => 'lead_page', 'sortAnchor' => 'workLeads'])
                    <th>Client Name</th>
                    <th>Project</th>
                    <th>Branch</th>
                    <th>Assigned Engineer</th>
                    <th>Quotation</th>
                    <th>Quote Status</th>
                    <th class="num">Quote Value (AED)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($leads as $lead)
                    @php
                        $lQuote = $lead->latestQuotation;
                        $lClient = $lead->customer_name ?: $lead->company_name;
                    @endphp
                    <tr>
                        <td data-label="Sl No" class="rl-no">{{ $leads->firstItem() + $loop->index }}</td>
                        <td data-label="Lead No" class="strong"><a href="{{ route('leads.show', $lead) }}" class="rl-link">{{ $lead->lead_number }}</a></td>
                        <td data-label="Date">
                            <span class="cell-date">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                {{ $lead->lead_date?->format('d M Y') ?? '—' }}
                            </span>
                        </td>
                        <td data-label="Client Name" class="strong" title="{{ $lClient }}">
                            <span class="cell-who">
                                <span class="avatar sm av-{{ \App\Support\Avatar::tone($lClient) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($lClient) }}</span>
                                <span class="cell-text">{{ $lClient }}</span>
                            </span>
                        </td>
                        <td data-label="Project" title="{{ $lead->subject }}">
                            <span class="cell-text">
                                {{ $lead->subject ?: '—' }}
                                <small>{{ $lead->departmentLabel() }}</small>
                            </span>
                        </td>
                        <td data-label="Branch">{{ $lead->branch?->name ?? '—' }}</td>
                        <td data-label="Assigned Engineer">
                            @if($lead->assignedEngineer)
                                {{ $lead->assignedEngineer->name }}
                            @else
                                <span class="pill pill-red"><i></i>Not Assigned</span>
                            @endif
                        </td>
                        <td data-label="Quotation">{{ $lQuote?->quote_number ?? '—' }}</td>
                        <td data-label="Quote Status">
                            <span class="pill pill-{{ $lQuote?->statusTone() ?? 'gray' }}"><i></i>{{ $lQuote?->statusLabel() ?? 'Not Quoted' }}</span>
                        </td>
                        <td data-label="Quote Value (AED)" class="num"><b>{{ $lQuote ? number_format($lQuote->grand_total, 2) : '—' }}</b></td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="ta-c empty">No leads match this filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $leads->links() }}
</section>

{{-- 5. Individual Project Full Expense Report --}}
<section class="card" id="workProjectExpenses">
    <header class="card-head ledger-head">
        <div class="ledger-name">
            <h2>Project Expense Report ({{ $expenseTotals['count'] }})</h2>
            <small>Select a project for its full expense breakdown (excluding rejected &amp; voided)</small>
        </div>
        <div class="ledger-stats">
            <div class="ledger-stat">
                <small>Subtotal</small>
                <b>AED {{ number_format($expenseTotals['subtotal'], 2) }}</b>
            </div>
            <div class="ledger-stat">
                <small>VAT</small>
                <b>AED {{ number_format($expenseTotals['vat_amount'], 2) }}</b>
            </div>
            <div class="ledger-stat is-balance">
                <small>Grand Total</small>
                <b>AED {{ number_format($expenseTotals['grand_total'], 2) }}</b>
            </div>
        </div>
    </header>
    <div class="card-head recent-head head-tools">
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#workProjectExpenses" id="expFilters" class="recent-filters table-filters">
                @include('reports.partials.keep-query', ['except' => ['exp_project_id', 'exp_search', 'exp_category', 'exp_type', 'exp_status', 'exp_page']])
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-briefcase"/></svg>
                    <select name="exp_project_id" aria-label="Filter expenses by project" onchange="this.form.submit()">
                        <option value="">All Projects</option>
                        <option value="overhead" @selected(request('exp_project_id') === 'overhead')>General / Overhead</option>
                        @foreach($projectOptions as $projOption)
                            <option value="{{ $projOption->id }}" @selected((string) request('exp_project_id') === (string) $projOption->id)>{{ $projOption->project_number }} · {{ $projOption->name }}</option>
                        @endforeach
                    </select>
                </span>
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="exp_search" placeholder="Search expense no, vendor, staff..." aria-label="Search project expenses" value="{{ request('exp_search') }}" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                    <select name="exp_category" aria-label="Filter expenses by category" onchange="this.form.submit()">
                        <option value="">All Categories</option>
                        @foreach(\App\Support\ExpenseCategory::options() as $cKey => $cLabel)
                            <option value="{{ $cKey }}" @selected(request('exp_category') === $cKey)>{{ $cLabel }}</option>
                        @endforeach
                    </select>
                </span>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-wallet"/></svg>
                    <select name="exp_type" aria-label="Filter expenses by payment method" onchange="this.form.submit()">
                        <option value="">All Methods</option>
                        @foreach(\App\Models\Expense::PAYMENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}" @selected(request('exp_type') === $tKey)>{{ $tLabel }}</option>
                        @endforeach
                    </select>
                </span>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check-circle"/></svg>
                    <select name="exp_status" aria-label="Filter expenses by status" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        <option value="pending" @selected(request('exp_status') === 'pending')>Pending</option>
                        <option value="approved" @selected(request('exp_status') === 'approved')>Approved</option>
                    </select>
                </span>
            </form>
            @if(filled(request('exp_project_id')) && request('exp_project_id') !== 'overhead')
                <a class="btn btn-ghost btn-sm" href="{{ route('reports.project', request('exp_project_id')) }}">Full Project Report</a>
            @endif
        </div>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['exp_project_id', 'exp_search', 'exp_category', 'exp_type', 'exp_status', 'exp_sort'])) + ['type' => 'work', 'table' => 'project-expense-report']])
    </div>
    <div class="table-wrap page">
        <table class="table eng-report-table">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    <th>Expense No</th>
                    @include('partials.date-sort', ['sortKey' => 'exp_sort', 'sortPage' => 'exp_page', 'sortAnchor' => 'workProjectExpenses'])
                    <th>Project</th>
                    <th>Submitted By</th>
                    <th>Category</th>
                    <th>Vendor</th>
                    <th>Paid By</th>
                    <th class="num">Subtotal (AED)</th>
                    <th class="num">VAT (AED)</th>
                    <th class="num">Total (AED)</th>
                    <th>Status</th>
                    <th class="ta-c">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($projectExpenses as $exp)
                    @php [$payTone, $payIcon] = $exp->paymentStyle(); @endphp
                    <tr class="clickable" data-expense-view='@json($exp->viewPayload())' onclick="if(!event.target.closest('a,button')) openExpenseViewModal(this)">
                        <td data-label="Sl No" class="rl-no">{{ $projectExpenses->firstItem() + $loop->index }}</td>
                        <td data-label="Expense No" class="strong">{{ $exp->expense_number }}</td>
                        <td data-label="Date">
                            <span class="cell-date">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                {{ $exp->date?->format('d M Y') ?? '—' }}
                            </span>
                        </td>
                        <td data-label="Project">
                            @if($exp->project)
                                <a href="{{ route('reports.project', $exp->project) }}" class="rl-link">{{ $exp->project->project_number }}</a>
                                <small class="cell-text">{{ $exp->project->name }}</small>
                            @else
                                <span style="color: var(--muted);">General / Overhead</span>
                            @endif
                        </td>
                        <td data-label="Submitted By">{{ $exp->user?->name ?? '—' }}</td>
                        <td data-label="Category">{{ $exp->categoryLabel() }}</td>
                        <td data-label="Vendor" title="{{ $exp->vendor_name }}"><span class="cell-text">{{ $exp->vendor_name ?: '—' }}</span></td>
                        <td data-label="Paid By">
                            <span class="pill pill-{{ $payTone }} src-pill">
                                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $payIcon }}"/></svg>
                                {{ $exp->paymentLabel() }}
                            </span>
                        </td>
                        <td data-label="Subtotal (AED)" class="num">{{ number_format($exp->subtotal, 2) }}</td>
                        <td data-label="VAT (AED)" class="num">{{ number_format($exp->vat_amount, 2) }}</td>
                        <td data-label="Total (AED)" class="num"><b>{{ number_format($exp->grand_total, 2) }}</b></td>
                        <td data-label="Status"><span class="pill pill-{{ $exp->statusTone() }}"><i></i>{{ ucfirst($exp->status) }}</span></td>
                        <td data-label="Action" class="ta-c">
                            <span class="row-actions">
                                <button type="button" class="act view" title="View Expense" aria-label="View {{ $exp->expense_number }}" onclick="openExpenseViewModal(this.closest('[data-expense-view]'))">
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                </button>
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="13" class="ta-c empty">No expenses match your filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $projectExpenses->links() }}
</section>

{{-- 6. Transfers Pending --}}
<section class="card" id="workTransfers">
    <header class="card-head recent-head">
        <h2>Transfers Pending ({{ $pendingTransfers->total() }})</h2>
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#workTransfers" class="recent-filters table-filters">
                @include('reports.partials.keep-query', ['except' => ['transfer_search', 'transfer_status', 'transfer_page']])
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="transfer_search" placeholder="Search transfer no, sender, receiver..." aria-label="Search pending transfers" value="{{ request('transfer_search') }}" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                    <select name="transfer_status" aria-label="Filter transfers by status" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        <option value="pending" @selected(request('transfer_status') === 'pending')>Pending Receiver Approval</option>
                        <option value="{{ \App\Models\Transfer::STATUS_RECEIVER_APPROVED }}" @selected(request('transfer_status') === \App\Models\Transfer::STATUS_RECEIVER_APPROVED)>Pending Accountant Verification</option>
                    </select>
                </span>
            </form>
            @if($pendingTransfers->total() > 0)
                <a class="btn btn-ghost btn-sm" href="{{ route('finance.index') }}#pendingTransfersTable">Open in Finance</a>
            @endif
        </div>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['transfer_search', 'transfer_status', 'transfer_sort'])) + ['type' => 'work', 'table' => 'transfers-pending']])
    </header>
    <div class="table-wrap page">
        <table class="table eng-report-table">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    <th>Transfer No</th>
                    @include('partials.date-sort', ['sortKey' => 'transfer_sort', 'sortPage' => 'transfer_page', 'sortAnchor' => 'workTransfers'])
                    <th>From</th>
                    <th>To</th>
                    <th class="num">Amount (AED)</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pendingTransfers as $transfer)
                    <tr>
                        <td data-label="Sl No" class="rl-no">{{ $pendingTransfers->firstItem() + $loop->index }}</td>
                        <td data-label="Transfer No" class="strong">{{ $transfer->transfer_number }}</td>
                        <td data-label="Date">
                            <span class="cell-date">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                {{ $transfer->date?->format('d M Y') ?? '—' }}
                            </span>
                        </td>
                        <td data-label="From">
                            @if($transfer->fromUser)
                                {{ $transfer->fromUser->name }}
                            @else
                                Main Float / Company
                            @endif
                        </td>
                        <td data-label="To" class="strong">{{ $transfer->toUser?->name ?? '—' }}</td>
                        <td data-label="Amount (AED)" class="num"><b>{{ number_format($transfer->amount, 2) }}</b></td>
                        <td data-label="Status"><span class="pill pill-{{ $transfer->statusTone() }}"><i></i>{{ $transfer->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="ta-c empty">{{ request()->filled('transfer_search') || request()->filled('transfer_status') ? 'No pending transfers match your filter.' : 'No transfers waiting.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $pendingTransfers->links() }}
</section>

{{-- 7. Rejected Expenses - Pending to Resubmit --}}
<section class="card" id="workRejectedExpenses">
    <header class="card-head recent-head">
        <h2>Rejected Expenses - Pending to Resubmit ({{ $rejectedExpenses->total() }})</h2>
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#workRejectedExpenses" class="recent-filters table-filters">
                @include('reports.partials.keep-query', ['except' => ['rejected_search', 'rejected_category', 'rejected_page']])
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="rejected_search" placeholder="Search expense no, submitted by, vendor, project..." aria-label="Search rejected expenses" value="{{ request('rejected_search') }}" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                    <select name="rejected_category" aria-label="Filter rejected expenses by category" onchange="this.form.submit()">
                        <option value="">All Categories</option>
                        @foreach(\App\Support\ExpenseCategory::options() as $categoryKey => $categoryLabel)
                            <option value="{{ $categoryKey }}" @selected(request('rejected_category') === $categoryKey)>{{ $categoryLabel }}</option>
                        @endforeach
                    </select>
                </span>
            </form>
        </div>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['rejected_search', 'rejected_category', 'rejected_sort'])) + ['type' => 'work', 'table' => 'rejected-expenses']])
    </header>
    <div class="table-wrap page">
        <table class="table eng-report-table">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    @include('partials.column-sort', ['sortKey' => 'rejected_sort', 'sortPage' => 'rejected_page', 'sortAnchor' => 'workRejectedExpenses', 'sortColumns' => ['number' => 'Expense No']])
                    @include('partials.date-sort', ['sortKey' => 'rejected_sort', 'sortPage' => 'rejected_page', 'sortAnchor' => 'workRejectedExpenses'])
                    @include('partials.column-sort', ['sortKey' => 'rejected_sort', 'sortPage' => 'rejected_page', 'sortAnchor' => 'workRejectedExpenses', 'sortColumns' => ['submitted_by' => 'Submitted By', 'project' => 'Project', 'category' => 'Category', 'amount' => 'Amount (AED)', 'reason' => 'Rejection Reason'], 'sortNumbers' => ['amount']])
                    <th class="ta-c">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rejectedExpenses as $expense)
                    <tr class="clickable" data-expense-view='@json($expense->viewPayload())' onclick="if(!event.target.closest('a,button')) openExpenseViewModal(this)">
                        <td data-label="Sl No" class="rl-no">{{ $rejectedExpenses->firstItem() + $loop->index }}</td>
                        <td data-label="Expense No" class="strong">{{ $expense->expense_number }}</td>
                        <td data-label="Date">
                            <span class="cell-date">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                {{ $expense->date?->format('d M Y') ?? '—' }}
                            </span>
                        </td>
                        <td data-label="Submitted By">{{ $expense->user?->name ?? '—' }}</td>
                        <td data-label="Project" title="{{ $expense->project?->name }}">
                            <span class="cell-text">
                                @if($expense->project)
                                    {{ $expense->project->project_number }}
                                    <small>{{ $expense->project->name }}</small>
                                @else
                                    <span style="color: var(--muted);">General / Overhead</span>
                                @endif
                            </span>
                        </td>
                        <td data-label="Category">{{ $expense->categoryLabel() }}</td>
                        <td data-label="Amount (AED)" class="num"><b>{{ number_format($expense->grand_total, 2) }}</b></td>
                        <td data-label="Rejection Reason" title="{{ $expense->rejection_reason }}">
                            @if($expense->rejection_reason)
                                <span class="pill pill-red eng-reject-reason"><i></i><span>{{ $expense->rejection_reason }}</span></span>
                            @else
                                —
                            @endif
                        </td>
                        <td data-label="Action" class="ta-c">
                            <span class="row-actions">
                                <button type="button" class="act view" title="View Expense" aria-label="View {{ $expense->expense_number }}" onclick="openExpenseViewModal(this.closest('[data-expense-view]'))">
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
                                </button>
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="ta-c empty">{{ request()->filled('rejected_search') || request()->filled('rejected_category') ? 'No rejected expenses match your search.' : 'No rejected expenses.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $rejectedExpenses->links() }}
</section>

@include('expenses.partials.view-modal')

@push('scripts')
<script>
    function applyAccLeadRange(select) {
        var option = select.options[select.selectedIndex];
        var custom = document.getElementById('accLeadCustomRange');
        var from = select.form.elements['lead_date_from'];
        var to = select.form.elements['lead_date_to'];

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

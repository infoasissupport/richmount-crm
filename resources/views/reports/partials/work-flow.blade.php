{{--
    Work Flow tab shared by the project engineer and estimation reports: leads pending to quote, pending transfers
    and rejected expenses. Needs $quoteStatuses, $pendingToQuote, $pendingTransfers and $rejectedExpenses, from
    ReportController::workFlowReport. Estimation users also get the Detailed Lead Report ($leads);
    site in charge users only get the transfers and rejected expenses.
--}}
@isset($leads)
    @include('reports.partials.estimation-leads')
@endisset

@unless(auth()->user()->isSiteInCharge())
<section class="card" id="pendingQuote">
    <header class="card-head recent-head">
        <h2>Leads Pending to Quote ({{ $pendingToQuote->total() }})</h2>
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#pendingQuote" class="recent-filters table-filters">
                @include('reports.partials.keep-query', ['except' => ['quote_search', 'quote_status', 'quote_page']])
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="quote_search" placeholder="Search by lead no, client, project..." aria-label="Search leads pending to quote" value="{{ request('quote_search') }}" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                    <select name="quote_status" aria-label="Filter leads by status" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        @foreach($quoteStatuses as $leadStatus)
                            <option value="{{ $leadStatus }}" @selected(request('quote_status') === $leadStatus)>{{ (new \App\Models\Lead(['status' => $leadStatus]))->statusLabel() }}</option>
                        @endforeach
                    </select>
                </span>
            </form>
        </div>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['quote_search', 'quote_status', 'quote_sort'])) + ['type' => 'work', 'table' => 'leads-pending-to-quote']])
    </header>
    <div class="table-wrap recent-wrap">
        <table class="table eng-report-table">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    @include('partials.column-sort', ['sortKey' => 'quote_sort', 'sortPage' => 'quote_page', 'sortAnchor' => 'pendingQuote', 'sortColumns' => ['number' => 'Lead No']])
                    @include('partials.date-sort', ['sortKey' => 'quote_sort', 'sortPage' => 'quote_page', 'sortAnchor' => 'pendingQuote'])
                    @include('partials.column-sort', ['sortKey' => 'quote_sort', 'sortPage' => 'quote_page', 'sortAnchor' => 'pendingQuote', 'sortColumns' => ['client' => 'Client Name', 'project' => 'Project', 'status' => 'Status']])
                </tr>
            </thead>
            <tbody>
                @forelse($pendingToQuote as $lead)
                    <tr>
                        @php $pendingClient = $lead->customer_name ?: $lead->company_name; @endphp
                        <td data-label="Sl No" class="rl-no">{{ $pendingToQuote->firstItem() + $loop->index }}</td>
                        <td data-label="Lead No">{{ $lead->lead_number }}</td>
                        <td data-label="Date"><span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $lead->lead_date?->format('d M Y') ?? '—' }}</span></td>
                        <td data-label="Client Name" class="strong" title="{{ $pendingClient }}">
                            <span class="cell-who">
                                <span class="avatar sm av-{{ \App\Support\Avatar::tone($pendingClient) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($pendingClient) }}</span>
                                <span class="cell-text"><a href="{{ route('leads.show', $lead) }}" class="rl-link">{{ $pendingClient }}</a></span>
                            </span>
                        </td>
                        <td data-label="Project" title="{{ $lead->subject }}">
                            <span class="cell-text">
                                {{ $lead->subject ?: '—' }}
                                <small>{{ $lead->departmentLabel() }}</small>
                            </span>
                        </td>
                        <td data-label="Status"><span class="pill pill-{{ $lead->statusTone() }}"><i></i>{{ $lead->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="ta-c empty">{{ request()->filled('quote_search') || request()->filled('quote_status') ? 'No leads match your search.' : (auth()->user()->isEngineer() ? 'Every assigned lead has a quotation.' : 'Every open lead has a quotation.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $pendingToQuote->links() }}
</section>
@endunless

<section class="card" id="pendingTransfers">
    <header class="card-head recent-head">
        <h2>Transfers Pending ({{ $pendingTransfers->total() }})</h2>
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#pendingTransfers" class="recent-filters table-filters">
                @include('reports.partials.keep-query', ['except' => ['transfer_search', 'transfer_status', 'transfer_page']])
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="transfer_search" placeholder="Search by transfer no, sender, receiver..." aria-label="Search pending transfers" value="{{ request('transfer_search') }}" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                    <select name="transfer_status" aria-label="Filter transfers by status" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        <option value="pending" @selected(request('transfer_status') === 'pending')>Pending Receiver Approval</option>
                        <option value="{{ \App\Models\Transfer::STATUS_RECEIVER_APPROVED }}" @selected(request('transfer_status') === \App\Models\Transfer::STATUS_RECEIVER_APPROVED)>Pending Accountant Verification</option>
                        <option value="rejected" @selected(request('transfer_status') === 'rejected')>Rejected - Pending to Resubmit</option>
                    </select>
                </span>
            </form>
        </div>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['transfer_search', 'transfer_status', 'transfer_sort'])) + ['type' => 'work', 'table' => 'transfers-pending']])
    </header>
    <div class="table-wrap recent-wrap">
        <table class="table eng-report-table">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    @include('partials.column-sort', ['sortKey' => 'transfer_sort', 'sortPage' => 'transfer_page', 'sortAnchor' => 'pendingTransfers', 'sortColumns' => ['number' => 'Transfer No']])
                    @include('partials.date-sort', ['sortKey' => 'transfer_sort', 'sortPage' => 'transfer_page', 'sortAnchor' => 'pendingTransfers'])
                    @include('partials.column-sort', ['sortKey' => 'transfer_sort', 'sortPage' => 'transfer_page', 'sortAnchor' => 'pendingTransfers', 'sortColumns' => ['from' => 'From', 'to' => 'To', 'amount' => 'Amount (AED)', 'status' => 'Status'], 'sortNumbers' => ['amount']])
                </tr>
            </thead>
            <tbody>
                @forelse($pendingTransfers as $transfer)
                    <tr>
                        <td data-label="Sl No" class="rl-no">{{ $pendingTransfers->firstItem() + $loop->index }}</td>
                        <td data-label="Transfer No" class="strong">{{ $transfer->transfer_number }}</td>
                        <td data-label="Date"><span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $transfer->date?->format('d M Y') }}</span></td>
                        <td data-label="From">
                            <span class="cell-who">
                                @if($transfer->fromUser)
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($transfer->fromUser->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($transfer->fromUser->name) }}</span>
                                    <span class="cell-text">{{ $transfer->fromUser->name }}</span>
                                @else
                                    <span class="avatar sm t-company" aria-hidden="true"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-building"/></svg></span>
                                    <span class="cell-text">Main Float / Company</span>
                                @endif
                            </span>
                        </td>
                        <td data-label="To" class="strong">
                            @if($transfer->toUser)
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($transfer->toUser->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($transfer->toUser->name) }}</span>
                                    <span class="cell-text">{{ $transfer->toUser->name }}</span>
                                </span>
                            @else
                                —
                            @endif
                        </td>
                        <td data-label="Amount (AED)" class="num"><b>{{ number_format($transfer->amount, 2) }}</b></td>
                        <td data-label="Status" @if($transfer->status === 'rejected') title="{{ $transfer->rejection_reason }}" @endif>
                            <span class="pill pill-{{ $transfer->statusTone() }}"><i></i>{{ $transfer->statusLabel() }}</span>
                            @if($transfer->status === 'rejected')
                                <a class="t-needs" href="{{ route('expenses.index', ['transfer_search' => $transfer->transfer_number]) }}#transfersTable">{{ $transfer->resubmitLabelFor(auth()->user()) }}</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="ta-c empty">{{ request()->filled('transfer_search') || request()->filled('transfer_status') ? 'No transfers match your search.' : 'No transfers waiting.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $pendingTransfers->links() }}
</section>

<section class="card" id="rejectedExpenses">
    <header class="card-head recent-head">
        <h2>Rejected Expenses - Pending to Resubmit ({{ $rejectedExpenses->total() }})</h2>
        <div class="head-actions">
            <form method="GET" action="{{ url()->current() }}#rejectedExpenses" class="recent-filters table-filters">
                @include('reports.partials.keep-query', ['except' => ['rejected_search', 'rejected_category', 'rejected_page']])
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="rejected_search" placeholder="Search by expense no, vendor, project..." aria-label="Search rejected expenses" value="{{ request('rejected_search') }}" onchange="this.form.submit()">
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
            @if($rejectedExpenses->total() > 0)
                <a class="btn btn-ghost btn-sm" href="{{ route('expenses.index', ['tab' => 'rejected']) }}">Open in Expenses</a>
            @endif
        </div>
        @include('reports.partials.export-buttons', ['exportQuery' => array_filter(request()->only(['rejected_search', 'rejected_category', 'rejected_sort'])) + ['type' => 'work', 'table' => 'rejected-expenses']])
    </header>
    <div class="table-wrap recent-wrap">
        <table class="table eng-report-table">
            <thead>
                <tr>
                    <th class="rl-no">Sl No</th>
                    @include('partials.column-sort', ['sortKey' => 'rejected_sort', 'sortPage' => 'rejected_page', 'sortAnchor' => 'rejectedExpenses', 'sortColumns' => ['number' => 'Expense No']])
                    @include('partials.date-sort', ['sortKey' => 'rejected_sort', 'sortPage' => 'rejected_page', 'sortAnchor' => 'rejectedExpenses'])
                    @include('partials.column-sort', ['sortKey' => 'rejected_sort', 'sortPage' => 'rejected_page', 'sortAnchor' => 'rejectedExpenses', 'sortColumns' => ['project' => 'Project', 'category' => 'Category', 'amount' => 'Amount (AED)', 'reason' => 'Rejection Reason'], 'sortNumbers' => ['amount']])
                </tr>
            </thead>
            <tbody>
                @forelse($rejectedExpenses as $expense)
                    <tr>
                        <td data-label="Sl No" class="rl-no">{{ $rejectedExpenses->firstItem() + $loop->index }}</td>
                        <td data-label="Expense No" class="strong">{{ $expense->expense_number }}</td>
                        <td data-label="Date"><span class="cell-date"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>{{ $expense->date?->format('d M Y') }}</span></td>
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
                    </tr>
                @empty
                    <tr><td colspan="7" class="ta-c empty">{{ request()->filled('rejected_search') || request()->filled('rejected_category') ? 'No rejected expenses match your search.' : 'No rejected expenses.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $rejectedExpenses->links() }}
</section>

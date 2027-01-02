@extends('layouts.app')

@section('title', 'Zoho Books')
@section('page_id', 'zoho')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Zoho Books</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Zoho Books</h1>
    </div>
    <div class="page-actions" style="display: flex; gap: 8px; flex-wrap: wrap;">
        @can('zoho.sync')
            @if($status['connected'] && !$status['is_mock'] && $status['has_oauth_connection'])
                <form action="{{ route('zoho.disconnect') }}" method="POST" style="display:inline;" data-confirm="The Zoho Books connection token will be removed. Syncing stops until you connect again." data-confirm-title="Disconnect Zoho Books?" data-confirm-ok="Disconnect" data-confirm-tone="danger">
                    @csrf
                    <button class="btn btn-ghost" type="submit">
                        Disconnect
                    </button>
                </form>
            @endif
            @if($status['connected'])
                <form action="{{ route('zoho.sync') }}" method="POST" id="zohoSyncForm" style="display:inline;">
                    @csrf
                    <button class="btn btn-primary" type="submit" id="syncNowBtn">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
                        Sync Queue Now
                    </button>
                </form>
            @endif
        @endcan
    </div>
</section>

<div class="dash-scroll">
    {{-- OAuth Connection Setup Card (shown when mock mode is disabled and no OAuth token is saved yet) --}}
    @if(!$status['connected'])
    <section class="card" style="padding: 20px;">
        <header class="card-head" style="padding: 0 0 12px 0; margin-bottom: 14px;">
            <h2>Connect to Zoho Books</h2>
        </header>
        <p style="font-size: 13px; color: var(--muted); margin-bottom: 14px;">
            Authorize Rich Mount Business Suite with your Zoho Books organization to sync Engineer Petty Cash accounts, Vendors, Projects, Fund Transfers, Expenses, and Tax Invoices.
        </p>

        <div class="info-box" style="margin-bottom: 14px;">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-info"/></svg>
            <span>
                In Zoho Developer Console, create a <strong>Server-based Application</strong> matching your Zoho account region below and set Authorized Redirect URI to:
                <code style="font-family: monospace; font-weight: 600;">{{ $redirectUri }}</code>
            </span>
        </div>

        @can('zoho.sync')
        <form action="{{ route('zoho.connect') }}" method="POST" class="form-grid">
            @csrf
            <div class="field span-2">
                <label class="label req" for="zohoAccountsServer">Zoho Region / Data Center</label>
                <select class="select" id="zohoAccountsServer" name="accounts_server" required>
                    @php $selectedServer = $status['accounts_server'] ?? config('zoho.accounts_url', 'https://accounts.zoho.com'); @endphp
                    @foreach(config('zoho.accounts_servers', []) as $serverUrl => $serverLabel)
                        <option value="{{ $serverUrl }}" {{ $selectedServer === $serverUrl ? 'selected' : '' }}>{{ $serverLabel }}</option>
                    @endforeach
                </select>
                <small style="color: var(--muted); font-size: 11.5px;">If Zoho says "Invalid Client / Client ID passed does not exist", select the region where your Zoho Books account was created (e.g. UAE <code>accounts.zoho.ae</code> or India <code>accounts.zoho.in</code>).</small>
            </div>

            <div class="field">
                <label class="label req" for="zohoClientId">Zoho Client ID</label>
                <input class="input" id="zohoClientId" name="client_id" type="text" required
                       value="{{ str_contains(strtolower((string) $status['client_id']), 'demo') ? '' : $status['client_id'] }}"
                       placeholder="1000.XXXXXXXXXXXXXXXXXXXXXXXXXXXXXX">
            </div>

            <div class="field">
                <label class="label req" for="zohoClientSecret">Zoho Client Secret</label>
                <input class="input" id="zohoClientSecret" name="client_secret" type="password"
                       {{ $status['has_client_secret'] ? '' : 'required' }}
                       placeholder="{{ $status['has_client_secret'] ? 'Saved in configuration (leave blank to reuse)' : 'Enter Zoho Client Secret' }}">
            </div>

            <div class="field span-2" style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 4px;">
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
                    Connect Zoho Books
                </button>
            </div>
        </form>
        @endcan
    </section>
    @endif

    {{-- Connection status banner --}}
    @php
        $zohoMode = $status['is_mock'] ? ['Demo mode', 'amber'] : ($status['connected'] ? ['Live', 'green'] : ['Not connected', 'red']);
    @endphp
    <section class="card zoho-conn {{ $status['connected'] ? 'is-on' : 'is-off' }}" id="zohoStatus">
        <span class="zc-icon" aria-hidden="true">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-{{ $status['connected'] ? 'check-circle' : 'alert' }}"/></svg>
        </span>

        <div class="zc-body">
            <div class="zc-title">
                <h2>{{ $status['connected'] ? 'Connected to Zoho Books' : 'Awaiting Zoho Books Authorization' }}</h2>
                <span class="pill pill-{{ $zohoMode[1] }}"><i></i>{{ $zohoMode[0] }}</span>
            </div>
            <div class="zc-meta">
                <span title="Organization">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                    {{ $status['organization_name'] ?: '—' }}
                </span>
                @if($status['organization_id'])
                    <span title="Organization ID">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-bookmark"/></svg>
                        Org ID {{ $status['organization_id'] }}
                    </span>
                @endif
                <span title="Last sync">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-clock"/></svg>
                    @if($status['last_sync'])
                        Last sync <time data-local-dt="datetime" datetime="{{ $status['last_sync']->toIso8601String() }}">{{ $status['last_sync']->format('d M Y, h:i A') }}</time>
                    @else
                        Not synced yet
                    @endif
                </span>
            </div>
        </div>

        @if($status['connected'] && !$status['is_mock'] && !empty($status['organizations']))
            @can('zoho.sync')
            <form action="{{ route('zoho.organization') }}" method="POST" class="zc-org">
                @csrf
                <label class="label" for="zohoOrgSelect">Organization</label>
                <span class="select-wrap">
                    <select name="organization_id" id="zohoOrgSelect" class="select sm" onchange="this.form.submit()">
                        @foreach($status['organizations'] as $org)
                            <option value="{{ $org['organization_id'] }}" {{ ($org['organization_id'] ?? '') === $status['organization_id'] ? 'selected' : '' }}>
                                {{ $org['name'] ?? $org['organization_id'] }}
                            </option>
                        @endforeach
                    </select>
                </span>
            </form>
            @endcan
        @endif
    </section>

    {{-- Sync figures (same KPI cards as Expenses / Finance; colour follows meaning, not position) --}}
    <section class="kpi-grid four value-colored zoho-kpis" aria-label="Zoho sync figures">
        <div class="kpi static" style="--kpi-c: var(--green); --kpi-soft: var(--green-soft);">
            <span class="kpi-value">{{ number_format($status['synced_count']) }}</span>
            <span class="kpi-label">Synced</span>
            <span class="kpi-note">Records in Zoho Books</span>
        </div>

        <div class="kpi static" style="--kpi-c: var(--amber); --kpi-soft: var(--amber-soft);">
            <span class="kpi-value">{{ number_format($status['pending_count']) }}</span>
            <span class="kpi-label">Pending Sync</span>
            <span class="kpi-note">Queued to send</span>
        </div>

        @php $hasFailures = $status['failed_count'] > 0; @endphp
        <div class="kpi static" style="{{ $hasFailures ? '--kpi-c: var(--red); --kpi-soft: var(--red-soft);' : '--kpi-c: var(--muted); --kpi-soft: var(--gray-soft);' }}">
            <span class="kpi-value">{{ number_format($status['failed_count']) }}</span>
            <span class="kpi-label">Failed</span>
            <span class="kpi-note">{{ $hasFailures ? 'Retry from the sync log below' : 'No errors' }}</span>
        </div>

        <div class="kpi static" style="--kpi-c: var(--primary); --kpi-soft: var(--primary-soft);">
            <span class="kpi-value">{{ number_format($status['petty_cash_accounts_count']) }}</span>
            <span class="kpi-label">Petty Cash Accounts</span>
            <span class="kpi-note">One per engineer</span>
        </div>
    </section>

    {{-- Live Zoho Books Explorer (when connected to live Zoho API) --}}
    @if($status['connected'] && !$status['is_mock'])
    <section class="card" style="padding: 16px;">
        <header class="card-head" style="padding: 0 0 12px 0;">
            <h2>Live Zoho Books Explorer</h2>
            <div class="head-actions">
                <form method="GET" action="{{ route('zoho.index') }}" style="display: flex; gap: 8px; align-items: center;">
                    <select name="pull" class="select sm" aria-label="Select Zoho resource to inspect">
                        <option value="">Select Zoho data to inspect...</option>
                        <option value="chartofaccounts" {{ $liveResource === 'chartofaccounts' ? 'selected' : '' }}>Petty Cash Accounts</option>
                        <option value="vendors" {{ $liveResource === 'vendors' ? 'selected' : '' }}>Vendors</option>
                        <option value="customers" {{ $liveResource === 'customers' ? 'selected' : '' }}>Customers</option>
                        <option value="projects" {{ $liveResource === 'projects' ? 'selected' : '' }}>Projects</option>
                        <option value="expenses" {{ $liveResource === 'expenses' ? 'selected' : '' }}>Expenses</option>
                        <option value="invoices" {{ $liveResource === 'invoices' ? 'selected' : '' }}>Invoices</option>
                    </select>
                    <button class="btn btn-soft btn-sm" type="submit">Fetch Live Data</button>
                </form>
            </div>
        </header>

        @if($liveError)
            <div class="info-box bad" style="margin-top: 8px;">
                <span>{{ $liveError }}</span>
            </div>
        @elseif($liveResource)
            <div class="table-wrap" style="margin-top: 8px;">
                <table class="table" style="font-size: 11.5px;">
                    @if($liveResource === 'chartofaccounts')
                        <thead><tr><th>Account Name</th><th>Account Type</th><th>Parent Account</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                            @forelse($liveItems as $item)
                                <tr>
                                    <td class="strong">{{ $item['account_name'] ?? '—' }}</td>
                                    <td>{{ ucfirst((string) ($item['account_type'] ?? 'cash')) }}</td>
                                    <td>{{ $item['parent_account_name'] ?? '—' }}</td>
                                    <td class="num">{{ number_format((float) ($item['bcy_balance'] ?? 0), 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="empty">No cash accounts found in Zoho Books.</td></tr>
                            @endforelse
                        </tbody>
                    @elseif(in_array($liveResource, ['vendors', 'customers', 'contacts']))
                        <thead><tr><th>Name</th><th>Company Name</th><th>Email</th><th class="num">Payables / Receivables</th></tr></thead>
                        <tbody>
                            @forelse($liveItems as $item)
                                <tr>
                                    <td class="strong">{{ $item['contact_name'] ?? '—' }}</td>
                                    <td>{{ $item['company_name'] ?? '—' }}</td>
                                    <td>{{ $item['email'] ?? '—' }}</td>
                                    <td class="num">{{ number_format((float) ($item['outstanding_payable_amount'] ?? $item['outstanding_receivable_amount'] ?? 0), 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="empty">No contacts found in Zoho Books.</td></tr>
                            @endforelse
                        </tbody>
                    @elseif($liveResource === 'projects')
                        <thead><tr><th>Customer</th><th>Project Name</th><th>Billing Method</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse($liveItems as $item)
                                <tr>
                                    <td>{{ $item['customer_name'] ?? '—' }}</td>
                                    <td class="strong">{{ $item['project_name'] ?? '—' }}</td>
                                    <td>{{ ucwords(str_replace('_', ' ', (string) ($item['billing_type'] ?? 'fixed_cost_for_project'))) }}</td>
                                    <td><span class="pill pill-blue">{{ ucfirst((string) ($item['status'] ?? 'active')) }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="empty">No projects found in Zoho Books.</td></tr>
                            @endforelse
                        </tbody>
                    @elseif($liveResource === 'expenses')
                        <thead><tr>@include('partials.date-sort', ['sortKey' => 'pull_sort', 'sortPage' => 'page', 'sortDefault' => 'none'])<th>Vendor</th><th>Paid Through</th><th>Reference</th><th class="num">Total</th></tr></thead>
                        <tbody>
                            @forelse($liveItems as $item)
                                <tr>
                                    <td>{{ $item['date'] ?? '—' }}</td>
                                    <td class="strong">{{ $item['vendor_name'] ?? '—' }}</td>
                                    <td>{{ $item['paid_through_account_name'] ?? '—' }}</td>
                                    <td>{{ $item['reference_number'] ?? '—' }}</td>
                                    <td class="num">{{ number_format((float) ($item['total'] ?? 0), 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="empty">No expenses found in Zoho Books.</td></tr>
                            @endforelse
                        </tbody>
                    @elseif($liveResource === 'invoices')
                        <thead><tr><th>Invoice #</th><th>Customer</th><th>Status</th><th class="num">Total</th></tr></thead>
                        <tbody>
                            @forelse($liveItems as $item)
                                <tr>
                                    <td class="strong">{{ $item['invoice_number'] ?? '—' }}</td>
                                    <td>{{ $item['customer_name'] ?? '—' }}</td>
                                    <td><span class="pill pill-info">{{ ucfirst((string) ($item['status'] ?? 'draft')) }}</span></td>
                                    <td class="num">{{ number_format((float) ($item['total'] ?? 0), 2) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="empty">No invoices found in Zoho Books.</td></tr>
                            @endforelse
                        </tbody>
                    @endif
                </table>
            </div>
        @endif
    </section>
    @endif

    {{-- Sync Log: same layout as the dashboard's Recent Leads table (search + icon filter, icon pills, cards on mobile) --}}
    <section class="card fill" id="zohoLog">
        <header class="card-head recent-head">
            <h2>Sync Log</h2>
            <div class="head-actions">
                <form method="GET" action="{{ route('zoho.index') }}" id="zohoLogFilterForm" class="recent-filters">
                    @include('partials.keep-sort')
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="search" id="zohoLogSearch" placeholder="Search by reference, entity, message..." aria-label="Search sync log" value="{{ request('search') }}" onchange="document.getElementById('zohoLogFilterForm').submit()">
                    </label>

                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="tab" id="zohoLogTab" aria-label="Filter by sync status" onchange="document.getElementById('zohoLogFilterForm').submit()">
                            @foreach([
                                'all' => 'All Status',
                                'failed' => 'Failed (' . $status['failed_count'] . ')',
                                'queued' => 'Pending Sync (' . $status['pending_count'] . ')',
                                'synced' => 'Synced (' . $status['synced_count'] . ')',
                            ] as $tKey => $tLabel)
                                <option value="{{ $tKey }}" {{ $tab === $tKey ? 'selected' : '' }}>{{ $tLabel }}</option>
                            @endforeach
                        </select>
                    </span>
                </form>
            </div>
        </header>

        @php
            // entity → [icon, pill colour]
            $entityStyles = [
                'invoice' => ['invoice', 'blue'],
                'expense' => ['receipt', 'purple'],
                'project' => ['briefcase', 'primary'],
                'transfer' => ['refresh', 'amber'],
                'vendor' => ['building', 'green'],
                'account' => ['wallet', 'pink'],
            ];
            $statusLabels = ['queued' => 'Pending', 'syncing' => 'Syncing', 'synced' => 'Synced', 'failed' => 'Failed'];
        @endphp

        <div class="table-wrap">
            <table class="table cards" id="zohoLogTable">
                <thead>
                    <tr>
                        <th class="dt-no">Sl No</th>
                        <th>Reference</th>
                        <th>Entity</th>
                        <th>Status</th>
                        <th>Message</th>
                        @include('partials.date-sort', ['sortKey' => 'log_sort', 'sortPage' => 'page'])
                        <th class="ta-c">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        @php [$entityIcon, $entityTone] = $entityStyles[$log->entity_type] ?? ['refresh', 'gray']; @endphp
                        <tr>
                            <td class="dt-no" data-label="Sl No">{{ $logs->firstItem() + $loop->index }}</td>
                            <td data-label="">
                                <span class="cell-text">
                                    <b>{{ $log->reference ?: '—' }}</b>
                                    <small>{{ ucfirst(str_replace('_', ' ', $log->action)) }}</small>
                                </span>
                            </td>
                            <td data-label="Entity">
                                <span class="pill pill-{{ $entityTone }} src-pill">
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $entityIcon }}"/></svg>
                                    {{ ucfirst($log->entity_type) }}
                                </span>
                            </td>
                            <td data-label="Status">
                                <span class="pill pill-{{ $log->statusTone() }}"><i></i>{{ $statusLabels[$log->status] ?? ucfirst($log->status) }}</span>
                            </td>
                            <td data-label="Message" title="{{ $log->message }}">
                                <span class="cell-text zoho-log-msg">{{ $log->message ?: '—' }}</span>
                            </td>
                            <td data-label="Date">
                                <span class="cell-date">
                                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                    <span class="cell-text">
                                        <time data-local-dt="date" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('d M Y') }}</time>
                                        <small><time data-local-dt="time" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('h:i A') }}</time></small>
                                    </span>
                                </span>
                            </td>
                            <td class="ta-c cell-act">
                                <span class="row-actions">
                                    @if($log->status === 'failed')
                                        @can('zoho.sync')
                                            <form action="{{ route('zoho.retry', $log) }}" method="POST" style="display:inline;">
                                                @csrf
                                                <button class="act edit" type="submit" title="Retry sync" aria-label="Retry sync of {{ $log->reference }}">
                                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-refresh"/></svg>
                                                </button>
                                            </form>
                                        @else
                                            <span style="color: var(--muted); font-size: 11px;">Awaiting retry</span>
                                        @endcan
                                    @else
                                        <span style="color: var(--muted);">—</span>
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="empty" colspan="7" style="padding: 24px; text-align: center; color: var(--muted);">
                                No sync log entries match the selected filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- outside the scrolling table box, so it stays pinned under the rows --}}
        {{ $logs->withQueryString()->links() }}
    </section>
</div>
{{-- shown in the middle of the page from the click on Sync Queue Now until the page reloads with the result --}}
<div class="sync-loader" id="zohoSyncLoader" role="status" aria-live="polite" hidden>
    <div class="sync-loader-box">
        <span class="sync-loader-ring" aria-hidden="true">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-refresh"/></svg>
        </span>
        <strong>Syncing with Zoho Books</strong>
        <p>This can take a moment. Please keep this page open.</p>
        <span class="sync-loader-bar" aria-hidden="true"></span>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        var form = document.getElementById('zohoSyncForm');
        var loader = document.getElementById('zohoSyncLoader');
        if (!form) return;
        form.addEventListener('submit', function () { loader.hidden = false; });
        // coming back with the browser's Back button restores the page as it was left: take the loader off again
        window.addEventListener('pageshow', function (e) { if (e.persisted) loader.hidden = true; });
    })();
</script>
@endpush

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
        <h1>Zoho Books</h1>
        <p class="sub">Two-way sync for petty cash accounts, vendors, projects, transfers, expenses, and tax invoices.</p>
    </div>
    <div class="page-actions" style="display: flex; gap: 8px; flex-wrap: wrap;">
        @can('zoho.sync')
            @if($status['connected'] && !$status['is_mock'] && $status['has_oauth_connection'])
                <form action="{{ route('zoho.disconnect') }}" method="POST" style="display:inline;" onsubmit="return confirm('Disconnect Zoho Books OAuth token?')">
                    @csrf
                    <button class="btn btn-ghost" type="submit">
                        Disconnect
                    </button>
                </form>
            @endif
            @if($status['connected'])
                <form action="{{ route('zoho.sync') }}" method="POST" style="display:inline;">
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
            Authorize Rich Mount ERP with your Zoho Books organization to sync Engineer Petty Cash accounts, Vendors, Projects, Fund Transfers, Expenses, and Tax Invoices.
        </p>

        <div class="info-box" style="margin-bottom: 14px;">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-info"/></svg>
            <span>
                Authorized Redirect URI in Zoho Developer Console:
                <code style="font-family: monospace; font-weight: 600;">{{ $redirectUri }}</code>
            </span>
        </div>

        @can('zoho.sync')
        <form action="{{ route('zoho.connect') }}" method="POST" class="form-grid">
            @csrf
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

    {{-- Connection Status & Mini-stats --}}
    <section class="card" id="zohoStatus" style="padding: 16px;">
        <div class="zoho-status" style="justify-content: space-between; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span class="zs-dot" style="{{ $status['connected'] ? 'background: #10b981;' : 'background: #ef4444;' }}"></span>
                <div>
                    <strong>{{ $status['connected'] ? 'Connected to Zoho Books' : 'Awaiting Zoho Books Authorization' }}</strong>
                    <small style="display: block;">
                        {{ $status['organization_name'] }}
                        @if($status['organization_id']) (Org ID: {{ $status['organization_id'] }}) @endif
                        &bull;
                        {{ $status['is_mock'] ? 'Demonstration integration layer (mock enabled)' : ($status['connected'] ? 'Live OAuth2 API connected' : 'Not connected') }}
                        &bull;
                        Last sync: {{ $status['last_sync'] ? $status['last_sync']->format('d M Y, h:i A') : 'Not synced yet' }}
                    </small>
                </div>
            </div>

            @if($status['connected'] && !$status['is_mock'] && !empty($status['organizations']))
                @can('zoho.sync')
                <form action="{{ route('zoho.organization') }}" method="POST" style="display: flex; align-items: center; gap: 8px;">
                    @csrf
                    <select name="organization_id" class="select sm" aria-label="Select Zoho Organization" onchange="this.form.submit()" style="min-width: 220px;">
                        @foreach($status['organizations'] as $org)
                            <option value="{{ $org['organization_id'] }}" {{ ($org['organization_id'] ?? '') === $status['organization_id'] ? 'selected' : '' }}>
                                {{ $org['name'] ?? $org['organization_id'] }}
                            </option>
                        @endforeach
                    </select>
                </form>
                @endcan
            @endif
        </div>

        <div class="mini-stats" style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-top: 12px; margin-bottom: 0;">
            <div style="background: var(--bg-subtle); padding: 12px; border-radius: 8px; border: 1px solid var(--border);">
                <small style="color: var(--muted); font-size: 11px; text-transform: uppercase;">Synced</small>
                <strong style="display: block; font-size: 20px; font-weight: 700; color: #10b981;">{{ $status['synced_count'] }}</strong>
            </div>

            <div style="background: var(--bg-subtle); padding: 12px; border-radius: 8px; border: 1px solid var(--border);">
                <small style="color: var(--muted); font-size: 11px; text-transform: uppercase;">Pending Sync</small>
                <strong style="display: block; font-size: 20px; font-weight: 700; color: #f59e0b;">{{ $status['pending_count'] }}</strong>
            </div>

            <div class="{{ $status['failed_count'] > 0 ? 'bad' : '' }}" style="background: var(--bg-subtle); padding: 12px; border-radius: 8px; border: 1px solid var(--border);">
                <small style="color: var(--muted); font-size: 11px; text-transform: uppercase;">Failed</small>
                <strong style="display: block; font-size: 20px; font-weight: 700; color: {{ $status['failed_count'] > 0 ? '#ef4444' : 'var(--text)' }};">
                    {{ $status['failed_count'] }}
                </strong>
            </div>

            <div style="background: var(--bg-subtle); padding: 12px; border-radius: 8px; border: 1px solid var(--border);">
                <small style="color: var(--muted); font-size: 11px; text-transform: uppercase;">Petty Cash Accounts</small>
                <strong style="display: block; font-size: 20px; font-weight: 700; color: var(--primary);">{{ $status['petty_cash_accounts_count'] }}</strong>
            </div>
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
                        <thead><tr><th>Date</th><th>Vendor</th><th>Paid Through</th><th>Reference</th><th class="num">Total</th></tr></thead>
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

    {{-- Sync Logs Table --}}
    <section class="card fill" id="zohoLog" >
        <header class="card-head">
            <h2>
                <span class="head-ic">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-book"/></svg>
                </span>
                Sync Log
            </h2>

            <div class="card-actions">
                <form method="GET" action="{{ route('zoho.index') }}" style="display: flex; gap: 8px;">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input class="input sm" type="search" name="search" placeholder="Search reference, entity..." value="{{ request('search') }}" style="width: 220px;">
                </form>
            </div>
        </header>

        {{-- Tabs --}}
        <div class="table-tabs" style="display: flex; gap: 8px; border-bottom: 1px solid var(--border); padding: 0 16px 8px 16px; margin-bottom: 12px;">
            @php
                $syncTabs = [
                    'all' => 'All',
                    'failed' => 'Failed (' . $status['failed_count'] . ')',
                    'queued' => 'Pending Sync (' . $status['pending_count'] . ')',
                    'synced' => 'Synced (' . $status['synced_count'] . ')',
                ];
            @endphp
            @foreach($syncTabs as $tKey => $tLabel)
                <a href="{{ route('zoho.index', ['tab' => $tKey, 'search' => request('search')]) }}"
                   class="tab-link {{ $tab === $tKey ? 'active' : '' }}"
                   style="padding: 6px 14px; font-size: 11.5px; border-radius: 6px; text-decoration: none; color: {{ $tab === $tKey ? '#fff' : 'var(--text)' }}; background: {{ $tab === $tKey ? 'var(--primary)' : 'var(--bg-subtle)' }}; font-weight: 500;">
                    {{ $tLabel }}
                </a>
            @endforeach
        </div>

        <div class="table-wrap">
            <table class="table" style="font-size: 11.5px;">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Entity</th>
                        <th>Reference</th>
                        <th>Action</th>
                        <th>Status</th>
                        <th>Message</th>
                        <th class="ta-c">Retry</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <td>{{ $log->created_at->format('d M Y h:i A') }}</td>
                            <td>
                                <span class="pill pill-info" style="font-size: 10px; text-transform: uppercase;">
                                    {{ $log->entity_type }}
                                </span>
                            </td>
                            <td class="strong">{{ $log->reference }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $log->action)) }}</td>
                            <td>
                                <span class="pill pill-{{ $log->statusTone() }}">
                                    {{ ucfirst($log->status) }}
                                </span>
                            </td>
                            <td style="max-width: 280px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: var(--muted);" title="{{ $log->message }}">
                                {{ $log->message ?: '—' }}
                            </td>
                            <td class="ta-c">
                                @if($log->status === 'failed')
                                    @can('zoho.sync')
                                    <form action="{{ route('zoho.retry', $log) }}" method="POST" style="display:inline;">
                                        @csrf
                                        <button class="btn btn-soft btn-sm" type="submit" title="Retry synchronization">
                                            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-refresh"/></svg>
                                            Retry
                                        </button>
                                    </form>
                                    @else
                                    <span style="color: var(--muted); font-size: 10px;">Failed</span>
                                    @endcan
                                @else
                                    <span style="color: var(--muted); font-size: 11px;">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="ta-c" style="padding: 32px; color: var(--muted);">
                                No sync log entries match the selected filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->total() > 0)
            {{ $logs->withQueryString()->links() }}
        @endif
    </section>
</div>
@endsection

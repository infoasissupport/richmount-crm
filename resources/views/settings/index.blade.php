@extends('layouts.app')

@section('title', 'Settings')
@section('page_id', 'settings')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Settings</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Settings</h1>
    </div>
</section>

{{-- layout and phone behaviour: .settings-* rules in style.css --}}
<div class="dash-scroll">
    <div class="settings-grid">
        {{-- Display Preferences --}}
        <section class="card" id="prefs">
            <header class="card-head">
                <h2>Preferences</h2>
            </header>
            <div class="set-list">
                <div class="set-row set-desktop-only">
                    <div class="set-text">
                        <strong>Collapse sidebar</strong>
                        <small>Show icons only on desktop</small>
                    </div>
                    <label class="switch">
                        <input type="checkbox" id="prefCollapse" onchange="toggleSidebarCollapse(this.checked)" aria-label="Collapse sidebar">
                        <i></i>
                    </label>
                </div>

                <div class="set-row">
                    <div class="set-text">
                        <strong>Compact tables</strong>
                        <small>Tighter row spacing in all tables</small>
                    </div>
                    <label class="switch">
                        <input type="checkbox" id="prefCompact" onchange="toggleCompactTables(this.checked)" aria-label="Compact tables">
                        <i></i>
                    </label>
                </div>
            </div>
        </section>

        {{-- Workflow & Demo Controls --}}
        <section class="card" id="demo">
            <header class="card-head">
                <h2>Workflow &amp; Role Controls</h2>
            </header>
            <div class="set-list">
                @if(auth()->user()?->isSuperAdmin())
                <div class="set-row set-row-field">
                    <div class="set-text">
                        <strong>Current role</strong>
                        <small>Switch active user to experience permissions</small>
                    </div>
                    <form action="{{ route('auth.switch-user') }}" method="POST" id="switchRoleForm" class="set-control">
                        @csrf
                        <span class="select-wrap">
                            <select name="user_id" onchange="this.form.submit()" aria-label="Current role">
                                @foreach($users as $u)
                                    <option value="{{ $u->id }}" {{ auth()->id() === $u->id ? 'selected' : '' }}>
                                        {{ $u->name }} ({{ $u->role_label }})
                                    </option>
                                @endforeach
                            </select>
                        </span>
                    </form>
                </div>
                @endif

                <div class="set-row set-row-field">
                    <div class="set-text">
                        <strong>Quotation approver</strong>
                        <small>Choose who can approve quotations</small>
                    </div>
                    <form action="{{ route('settings.approver') }}" method="POST" id="approverForm" class="set-control">
                        @csrf
                        <span class="select-wrap">
                            <select name="quote_approver" onchange="this.form.submit()" aria-label="Quotation approver">
                                <option value="estimation" {{ $quoteApprover === 'estimation' ? 'selected' : '' }}>Estimation User (and Admin)</option>
                                <option value="admin" {{ $quoteApprover === 'admin' ? 'selected' : '' }}>Super Admin only</option>
                            </select>
                        </span>
                    </form>
                </div>

                <div class="set-row">
                    <div class="set-text">
                        <strong>Saved filter view</strong>
                        <small>Reset custom branch / period filters</small>
                    </div>
                    <button class="btn btn-ghost btn-sm" type="button" onclick="localStorage.removeItem('rm_filters'); window.showToast ? window.showToast('Saved filters cleared.', 'ok') : alert('Saved filters cleared.');">
                        Clear
                    </button>
                </div>
            </div>
        </section>
    </div>

    {{-- Company & System Info --}}
    <section class="card fill" id="about">
        <header class="card-head">
            <h2>Company &amp; Business Suite Configuration</h2>
        </header>
        <dl class="set-kv">
            <dt>Company</dt>
            <dd><strong>Rich Mount Contracting LLC</strong></dd>

            <dt>Base Currency</dt>
            <dd><b>AED (United Arab Emirates Dirham)</b></dd>

            <dt>Standard UAE VAT Rate</dt>
            <dd>5.00%</dd>

            <dt>Configured Branches</dt>
            <dd>{{ $branchesCount }} operational branches (Head Office, Branch 1 (R &amp; A), Branch 2 (N &amp; R))</dd>

            <dt>Accounting Integration</dt>
            <dd>Zoho Books (two-way sync for Petty Cash, Invoices, and Projects)</dd>

            <dt>Audit Journal Entries</dt>
            <dd>{{ number_format($auditCount) }} logged events in system audit trail</dd>
        </dl>
    </section>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const app = document.getElementById('app');
        if (localStorage.getItem('rm_sidebar_collapsed') === 'true') {
            document.getElementById('prefCollapse').checked = true;
            if (app) app.classList.add('collapsed');
        }
        if (localStorage.getItem('rm_compact_tables') === 'true') {
            document.getElementById('prefCompact').checked = true;
            document.body.classList.add('compact');
        }
    });

    function toggleSidebarCollapse(checked) {
        const app = document.getElementById('app');
        if (app) app.classList.toggle('collapsed', checked);
        localStorage.setItem('rm_sidebar_collapsed', checked);
    }

    function toggleCompactTables(checked) {
        document.body.classList.toggle('compact', checked);
        localStorage.setItem('rm_compact_tables', checked);
    }
</script>
@endpush
@endsection

@extends('layouts.app')

@section('title', 'Users & Roles')
@section('page_id', 'users')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Users &amp; Roles</span>
@endsection

@section('content')
<section class="page-head users-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Users &amp; Roles</h1>
    </div>
    <div class="page-actions">
        @can('roles.edit')
        <button class="btn btn-ghost" type="button" onclick="openCreateRoleModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-shield"/></svg>
            New User Type
        </button>
        @endcan
        @can('users.edit')
        <button class="btn btn-primary" type="button" onclick="openCreateUserModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
            New User
        </button>
        @endcan
    </div>
</section>

<div class="dash-scroll">
    {{-- Users Directory Card --}}
    <section class="card" id="usersTable">
        {{-- same header, search and filter design as the dashboard's Recent Leads --}}
        <header class="card-head recent-head">
            <h2>Users</h2>
            <div class="head-actions">
                <form method="GET" action="{{ route('users.index') }}" class="recent-filters">
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search by name or email..." aria-label="Search users" data-live-search autocomplete="off">
                    </label>
                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="role" aria-label="Filter by role" onchange="this.form.submit()">
                            <option value="">All Roles</option>
                            @foreach($roles as $r)
                                <option value="{{ $r->name }}" {{ request('role') == $r->name ? 'selected' : '' }}>{{ \App\Models\User::labelForRole($r) }}</option>
                            @endforeach
                        </select>
                    </span>
                </form>
            </div>
        </header>

        <div class="table-wrap recent-wrap">
            {{-- below 1200px each row becomes a card (#usersList rules in style.css) --}}
            <table class="table" id="usersList">
                <thead>
                    <tr>
                        <th class="rl-no">Sl No</th>
                        <th>Name</th>
                        <th>Role</th>
                        <th>Branch Access</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th class="ta-c">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $u)
                        <tr>
                            <td class="rl-no u-idx">{{ $users->firstItem() + $loop->index }}</td>
                            <td class="strong u-name" title="{{ $u->name }}">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($u->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($u->name) }}</span>
                                    <span class="cell-text">
                                        {{ $u->name }}
                                        <small>{{ $u->engineer_code ? 'Code: '.$u->engineer_code : $u->role_label }}</small>
                                    </span>
                                </span>
                            </td>
                            <td class="u-role">
                                @php
                                    $tone = match($u->role_name) {
                                        'super_admin' => 'primary',
                                        'accountant' => 'purple',
                                        'estimation' => 'amber',
                                        'engineer' => 'blue',
                                        default => 'green'
                                    };
                                @endphp
                                <span class="pill pill-{{ $tone }}"><i></i>{{ $u->role_label }}</span>
                            </td>
                            <td class="u-branch">
                                <span class="pill pill-gray">{{ $u->all_branches ? 'All Branches' : ($u->branch ? \Illuminate\Support\Str::replaceEnd(' Branch', '', $u->branch->name) : '—') }}</span>
                            </td>
                            <td class="u-email"><svg class="ic sm u-ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-mail"/></svg><span>{{ $u->email }}</span></td>
                            <td class="u-phone"><svg class="ic sm u-ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-phone"/></svg><span>{{ $u->phone ?: '—' }}</span></td>
                            <td class="u-status">
                                <span class="pill {{ $u->is_active ? 'pill-green' : 'pill-red' }}">
                                    <i></i>{{ $u->is_active ? 'Active' : 'Locked' }}
                                </span>
                            </td>
                            <td class="ta-c u-act">
                                <span class="row-actions">
                                    @can('users.edit')
                                    <button class="act edit" type="button" title="Edit" onclick="openEditUserModal({{ json_encode($u) }})">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                    </button>
                                    @endcan

                                    @if(auth()->user()?->isSuperAdmin() && auth()->id() !== $u->id && ! $u->isSuperAdmin())
                                    <form action="{{ route('users.toggle-lock', $u) }}" method="POST" style="display:inline;"
                                          data-confirm="{{ $u->is_active ? "Lock {$u->name}'s account? They will be signed out immediately and cannot access the account." : "Unlock {$u->name}'s account so they can sign in again?" }}"
                                          data-confirm-title="{{ $u->is_active ? 'Lock user account?' : 'Unlock user account?' }}"
                                          data-confirm-ok="{{ $u->is_active ? 'Lock Account' : 'Unlock Account' }}"
                                          data-confirm-tone="{{ $u->is_active ? 'danger' : 'success' }}">
                                        @csrf
                                        <button class="act {{ $u->is_active ? 'lock-user' : 'unlock-user' }}" type="submit"
                                                title="{{ $u->is_active ? 'Lock account' : 'Unlock account' }}"
                                                aria-label="{{ $u->is_active ? 'Lock account for ' . $u->name : 'Unlock account for ' . $u->name }}">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-{{ $u->is_active ? 'lock' : 'unlock' }}"/></svg>
                                        </button>
                                    </form>
                                    @endif

                                    @if(auth()->user()?->isSuperAdmin() && auth()->id() !== $u->id && $u->is_active)
                                    <form action="{{ route('auth.switch-user') }}" method="POST" style="display:inline;">
                                        @csrf
                                        <input type="hidden" name="user_id" value="{{ $u->id }}">
                                        <button class="act switch-user" type="submit" title="Switch to this user" aria-label="Switch to {{ $u->name }}">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-users"/></svg>
                                        </button>
                                    </form>
                                    @endif

                                    @can('users.edit')
                                    @if(auth()->id() !== $u->id)
                                    <form action="{{ route('users.destroy', $u) }}" method="POST" style="display:inline;" data-confirm="User {{ $u->name }} will be deleted." data-confirm-title="Delete user?" data-confirm-ok="Delete" data-confirm-tone="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button class="act delete" type="submit" title="Delete" aria-label="Delete {{ $u->name }}">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                                        </button>
                                    </form>
                                    @endif
                                    @endcan
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="empty">No users found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $users->withQueryString()->links() }}
    </section>

    {{-- Roles & Permissions Matrix Card --}}
    @php
        $groups = [
            'Dashboard' => ['dashboard.view'],
            'Leads' => ['leads.view', 'leads.create', 'leads.edit', 'leads.assign', 'leads.delete'],
            'Quotations' => ['quotes.view', 'quotes.create', 'quotes.edit', 'quotes.submit', 'quotes.approve', 'quotes.send', 'quotes.award'],
            'Projects' => ['projects.view', 'projects.create', 'projects.open', 'projects.edit'],
            'Expenses & Cash' => ['expenses.view', 'expenses.create', 'expenses.approve', 'payments.create', 'transfers.view', 'transfers.create', 'transfers.edit', 'transfers.approve'],
            'Finance' => ['transactions.view', 'transactions.approve', 'invoices.view', 'invoices.create', 'invoices.submit'],
            'Reports & Integrations' => ['reports.view', 'reports.export', 'zoho.view', 'zoho.sync'],
            'Administration' => ['users.view', 'users.edit', 'roles.view', 'roles.edit', 'branches.view', 'branches.edit', 'settings.view', 'settings.edit', 'audit.view'],
        ];

        $roleShort = [
            'super_admin' => 'Admin',
            'estimation' => 'Estimation',
            'engineer' => 'Engineer',
            'accountant' => 'Accounts',
        ];
        $roleList = $roles->mapWithKeys(fn ($r) => [$r->name => \App\Models\User::labelForRole($r)])->all();
        $totalMatrixCols = 3 + count($roleList);

        // users with roles.edit tick/untick permissions here (saved at once); Super Admin's column stays read-only
        $canEditMatrix = auth()->user()->can('roles.edit');
    @endphp

    <section class="card" id="matrix">
        <header class="card-head recent-head">
            <h2>Roles &amp; Permissions Matrix</h2>
            <div class="head-actions">
                {{-- filters and pages run in the browser, so ticks made in Edit mode survive moving between pages --}}
                <form class="recent-filters" onsubmit="return false;" role="search">
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" id="matrixSearch" placeholder="Search permission or key..." aria-label="Search permissions" autocomplete="off">
                    </label>
                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select id="matrixModule" aria-label="Filter permissions by module">
                            <option value="">All Modules</option>
                            @foreach(array_keys($groups) as $moduleTitle)
                                <option value="{{ $moduleTitle }}">{{ $moduleTitle }}</option>
                            @endforeach
                        </select>
                    </span>
                </form>
            @if($canEditMatrix)
                    <button type="button" class="btn btn-ghost btn-sm" onclick="openCreateRoleModal()">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
                        Add User Type
                    </button>
                    <button type="button" class="btn btn-sm mx-edit" id="matrixEditBtn" aria-label="Edit permissions">
                        <span class="mx-edit-ic"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg></span>
                        <span class="mx-edit-label">Edit Permissions</span>
                    </button>
                    <button type="button" class="btn btn-sm mx-cancel" id="matrixCancelBtn" hidden>
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                        Cancel
                    </button>
                    <button type="button" class="btn btn-primary btn-sm" id="matrixSaveBtn" hidden>
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                        Save Changes
                    </button>
            @endif
            </div>
        </header>

        {{-- User Types Strip --}}
        <div class="ut-strip" id="userTypesBar">
            <span class="ut-label">User Types</span>
            <div class="ut-chips">
                @foreach($roles as $r)
                    @php
                        $rLabel = \App\Models\User::labelForRole($r);
                        $rCount = (int) ($roleUserCounts[$r->name] ?? 0);
                        $isCustom = ! in_array($r->name, \App\Models\User::SYSTEM_ROLES, true);
                        $rPayload = [
                            'id' => $r->id,
                            'name' => $r->name,
                            'display_name' => $rLabel,
                            'permissions' => $r->permissions->pluck('name')->values()->all(),
                        ];
                    @endphp
                    <span class="ut-chip {{ $isCustom ? 'is-custom' : '' }}">
                        <span class="ut-name">{{ $rLabel }}</span>
                        <span class="ut-count" title="{{ $rCount }} {{ $rCount === 1 ? 'user' : 'users' }}">{{ $rCount }}</span>
                        @if($canEditMatrix && $isCustom)
                            <button type="button" class="ut-act" title="Edit {{ $rLabel }}" aria-label="Edit {{ $rLabel }}" onclick="openEditRoleModal({{ json_encode($rPayload) }})">
                                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                            </button>
                            @if($rCount === 0)
                                <form method="POST" action="{{ route('roles.destroy', $r) }}" style="display:inline;" data-confirm="User type {{ $rLabel }} will be deleted." data-confirm-title="Delete user type?" data-confirm-ok="Delete" data-confirm-tone="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="ut-act del" title="Delete {{ $rLabel }}" aria-label="Delete {{ $rLabel }}">
                                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
                                    </button>
                                </form>
                            @endif
                        @endif
                    </span>
                @endforeach
            </div>
        </div>

        <div class="table-wrap recent-wrap mx-scroll">
            <table class="table matrix {{ $roles->count() > 4 ? 'has-custom-roles' : '' }}" id="permMatrix">
                <thead>
                    <tr>
                        <th class="rl-no mx-no">Sl No</th>
                        <th>Permission</th>
                        <th class="mx-key">Key</th>
                        @foreach($roleList as $roleKey => $roleLabel)
                            <th class="ta-c mx-role"><span class="role-full">{{ $roleLabel }}</span><span class="role-short">{{ $roleShort[$roleKey] ?? \Illuminate\Support\Str::limit($roleLabel, 14) }}</span></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @php $permRowNo = 0; @endphp
                    @foreach($groups as $groupTitle => $permKeys)
                        <tr class="group" data-mx-group="{{ $groupTitle }}"><td colspan="{{ $totalMatrixCols }}"><strong>{{ $groupTitle }}</strong></td></tr>
                        @foreach($permKeys as $pKey)
                            @php $permLabel = ucwords(str_replace(['.', '_'], ' ', $pKey)); @endphp
                            <tr data-mx-row data-mx-group="{{ $groupTitle }}" data-mx-search="{{ strtolower($permLabel.' '.$pKey.' '.$groupTitle) }}">
                                <td class="rl-no mx-no">{{ ++$permRowNo }}</td>
                                <td class="strong">{{ $permLabel }}</td>
                                <td class="mx-key"><code>{{ $pKey }}</code></td>
                                @foreach($roleList as $roleKey => $roleLabel)
                                    @php
                                        $roleModel = $roles->firstWhere('name', $roleKey);
                                        $has = $roleModel && $roleModel->hasPermissionTo($pKey);
                                    @endphp
                                    <td class="ta-c">
                                        @if($canEditMatrix && $roleKey !== 'super_admin')
                                            <label class="perm-toggle">
                                                <input type="checkbox" data-perm-role="{{ $roleKey }}" data-perm-key="{{ $pKey }}" @checked($has) disabled
                                                       aria-label="{{ $roleLabel }}: {{ ucwords(str_replace(['.', '_'], ' ', $pKey)) }}">
                                                <span class="perm-box"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg></span>
                                            </label>
                                        @elseif($has)
                                            <span class="tick yes" @if($roleKey === 'super_admin' && $canEditMatrix) data-tip="Super Admin always has every permission" @endif><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg></span>
                                        @else
                                            <span class="tick no" style="color:#aaa;">—</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                    <tr class="mx-empty" hidden><td colspan="{{ $totalMatrixCols }}" class="empty">No permissions match your search.</td></tr>
                </tbody>
            </table>
        </div>
        <nav class="pager dt-pager" id="matrixPager" role="navigation" aria-label="Permission pages">
            <span class="pager-info"></span>
            <span class="pager-btns"></span>
        </nav>
    </section>

    {{-- Audit Log Card --}}
    @can('audit.view')
    <section class="card" id="auditLog">
        <header class="card-head recent-head">
            <h2>Audit Log (Recent Activity)</h2>
            <div class="head-actions">
                <form method="GET" action="{{ route('users.index') }}#auditLog" class="recent-filters">
                    @include('reports.partials.keep-query', ['except' => ['audit_search', 'audit_action', 'audit_period', 'audit_page']])
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="audit_search" value="{{ request('audit_search') }}" placeholder="Search user, details or IP..." aria-label="Search audit log" data-live-search autocomplete="off">
                    </label>
                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="audit_action" aria-label="Filter by action" onchange="this.form.submit()">
                            <option value="">All Actions</option>
                            @foreach($auditActions as $auditAction)
                                <option value="{{ $auditAction }}" @selected(request('audit_action') === $auditAction)>{{ ucfirst(str_replace('_', ' ', $auditAction)) }}</option>
                            @endforeach
                        </select>
                    </span>
                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                        <select name="audit_period" aria-label="Filter by date" onchange="this.form.submit()">
                            <option value="">All Time</option>
                            <option value="today" @selected(request('audit_period') === 'today')>Today</option>
                            <option value="7" @selected(request('audit_period') === '7')>Last 7 Days</option>
                            <option value="30" @selected(request('audit_period') === '30')>Last 30 Days</option>
                        </select>
                    </span>
                </form>
            </div>
        </header>
        <div class="table-wrap recent-wrap">
            {{-- below 1200px each entry becomes a card (#auditList rules in style.css) --}}
            <table class="table" id="auditList">
                <thead>
                    <tr>
                        <th class="rl-no">Sl No</th>
                        @include('partials.date-sort', ['sortKey' => 'audit_sort', 'sortPage' => 'audit_page', 'sortAnchor' => 'auditLog', 'sortLabel' => 'When'])
                        <th>User</th>
                        <th>Action</th>
                        <th>Target</th>
                        <th>Details</th>
                        <th>IP Address</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($auditLogs as $log)
                        @php
                            $actionTone = match (true) {
                                in_array($log->action, ['created', 'approved', 'login', 'permission_granted', 'unlocked'], true) => 'green',
                                in_array($log->action, ['deleted', 'rejected', 'permission_revoked', 'locked'], true) => 'red',
                                default => 'blue',
                            };
                        @endphp
                        <tr>
                            <td class="rl-no al-idx">{{ $auditLogs->firstItem() + $loop->index }}</td>
                            <td class="al-when">
                                <span class="cell-date">
                                    <svg class="ic sm u-ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                                    <span class="cell-text">
                                        <time data-local-dt="date" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('d M Y') }}</time>
                                        <small><time data-local-dt="time" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('h:i A') }}</time></small>
                                    </span>
                                </span>
                            </td>
                            <td class="strong al-user" title="{{ $log->user?->name ?? 'System' }}">
                                <span class="cell-who">
                                    @if($log->user)
                                        <span class="avatar sm av-{{ \App\Support\Avatar::tone($log->user->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($log->user->name) }}</span>
                                    @else
                                        <span class="avatar sm t-company" aria-hidden="true"><svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-settings"/></svg></span>
                                    @endif
                                    <span class="cell-text">
                                        {{ $log->user?->name ?? 'System' }}
                                        <small>{{ $log->user?->role_label ?? 'Automated' }}</small>
                                    </span>
                                </span>
                            </td>
                            <td class="al-action">
                                <span class="pill pill-{{ $actionTone }}"><i></i>{{ ucfirst(str_replace('_', ' ', $log->action)) }}</span>
                            </td>
                            <td class="al-target">
                                @if($log->entity_type)
                                    <span class="pill pill-gray">{{ $log->entity_type }}@if($log->entity_id) #{{ $log->entity_id }}@endif</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="al-desc" title="{{ $log->description }}">{{ $log->description ?: '—' }}</td>
                            <td class="al-ip"><code>{{ $log->ip_address ?: '—' }}</code></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty">{{ request()->hasAny(['audit_search', 'audit_action', 'audit_period']) ? 'No audit events match these filters.' : 'No audit events recorded yet.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $auditLogs->links() }}
    </section>
    @endcan
</div>

{{-- Create / Edit User Modal --}}
<div class="modal-wrap" id="userModal" style="display: none;">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="modal-head">
            <div>
                <h3 id="modalTitle">Create New User</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeUserModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form id="userForm" method="POST" action="{{ route('users.store') }}">
            @csrf
            <input type="hidden" name="_method" id="userMethod" value="POST">

            <div class="modal-body">
                <div class="form-grid">
                    <label class="field">
                        <span class="field-label req">Full Name</span>
                        <input name="name" id="userNameInput" required maxlength="100" placeholder="e.g. Tariq Mansour">
                    </label>

                    <label class="field">
                        <span class="field-label req">Email Address</span>
                        <input name="email" id="userEmailInput" type="email" required maxlength="100" placeholder="name@richmount.ae">
                    </label>

                    <label class="field">
                        <span class="field-label">Password <span id="pwdHint" class="field-hint">(leave blank to keep existing)</span></span>
                        <input name="password" id="userPasswordInput" type="password" minlength="6" placeholder="Min 6 characters">
                    </label>

                    <label class="field">
                        <span class="field-label">Phone Number</span>
                        <input name="phone" id="userPhoneInput" maxlength="30" placeholder="+971 50 000 0000">
                    </label>

                    <label class="field">
                        <span class="field-label req">Role / User Type</span>
                        <span class="select-wrap">
                            <select name="role_name" id="userRoleSelect" required onchange="syncRoleFields(this.value)">
                                @foreach($roles as $r)
                                    <option value="{{ $r->name }}"
                                            @if($r->name === 'super_admin') id="superAdminRoleOption" @endif
                                            @selected($r->name === 'engineer')>
                                        {{ \App\Models\User::labelForRole($r) }}{{ $r->name === 'super_admin' ? ' (All access)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </span>
                    </label>

                    <label class="field" id="branchField">
                        <span class="field-label">Primary Branch</span>
                        <span class="select-wrap">
                            <select name="branch_id" id="userBranchSelect">
                                @foreach($branches as $b)
                                    <option value="{{ $b->id }}">{{ $b->name }} ({{ $b->code }})</option>
                                @endforeach
                            </select>
                        </span>
                    </label>

                    {{-- engineers only (syncRoleFields) --}}
                    <label class="field" id="engCodeField">
                        <span class="field-label">Engineer Code</span>
                        <input name="engineer_code" id="userEngCodeInput" maxlength="20" placeholder="e.g. e7">
                    </label>

                    <label class="field" id="zohoAccountField">
                        <span class="field-label">Zoho Petty Cash Account ID</span>
                        <input name="zoho_petty_cash_account_id" id="userZohoAccountInput" maxlength="80" placeholder="e.g. zoho_petty_user">
                    </label>

                    <label class="switch-row" for="userAllBranches">
                        <span class="switch-row-text">
                            <b>All branches access</b>
                            <small>Can see every branch, not just the primary one</small>
                        </span>
                        <span class="switch">
                            <input type="checkbox" name="all_branches" id="userAllBranches" value="1">
                            <i></i>
                        </span>
                    </label>

                    <label class="switch-row" for="userIsActive">
                        <span class="switch-row-text">
                            <b>Account unlocked (Active)</b>
                            <small>Turn off to lock this user and prevent access</small>
                        </span>
                        <span class="switch">
                            <input type="checkbox" name="is_active" id="userIsActive" value="1" checked>
                            <i></i>
                        </span>
                    </label>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeUserModal()">Cancel</button>
                <button class="btn btn-primary" type="submit" id="modalSubmitBtn">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Save User
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Create / Edit User Type Modal --}}
@can('roles.edit')
<div class="modal-wrap" id="roleModal" style="display: none;" onclick="if (event.target === this) closeRoleModal()">
    <div class="modal modal-lg" role="dialog" aria-modal="true" aria-labelledby="roleModalTitle">
        <div class="modal-head">
            <div>
                <h3 id="roleModalTitle">New User Type</h3>
                <p id="roleModalSub" style="margin: 2px 0 0; font-size: 12px; color: var(--muted);">Add a custom user type and choose what users with this type can access.</p>
            </div>
            <button class="icon-btn" type="button" onclick="closeRoleModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form id="roleForm" method="POST" action="{{ route('roles.store') }}">
            @csrf
            <input type="hidden" name="_method" id="roleFormMethod" value="POST">
            <div class="modal-body" style="display: grid; gap: 16px;">
                <div class="form-grid">
                    <label class="field">
                        <span class="field-label req">User Type Name</span>
                        <input name="display_name" id="roleDisplayNameInput" required maxlength="80" placeholder="e.g. Site Supervisor, Operations Manager">
                    </label>

                    <label class="field" id="roleCopyFromWrap">
                        <span class="field-label">Copy Permissions From (Optional)</span>
                        <span class="select-wrap">
                            <select name="copy_from" id="roleCopyFromSelect" onchange="applyRoleTemplatePermissions(this.value)">
                                <option value="">Start empty (select manually below)</option>
                                @foreach($roles as $r)
                                    @if($r->name !== 'super_admin')
                                        <option value="{{ $r->name }}">{{ \App\Models\User::labelForRole($r) }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </span>
                    </label>
                </div>

                <div>
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px;">
                        <span class="field-label" style="margin: 0;">Roles &amp; Permissions</span>
                        <div style="display: flex; gap: 8px;">
                            <button type="button" class="btn btn-ghost btn-sm" onclick="toggleAllRoleModalPermissions(true)">Select All</button>
                            <button type="button" class="btn btn-ghost btn-sm" onclick="toggleAllRoleModalPermissions(false)">Clear All</button>
                        </div>
                    </div>
                    <div class="role-perm-groups">
                        @foreach($groups as $groupTitle => $permKeys)
                            <div class="role-perm-card">
                                <div class="role-perm-head">{{ $groupTitle }}</div>
                                <div class="role-perm-items">
                                    @foreach($permKeys as $pKey)
                                        <label class="role-perm-item">
                                            <input type="checkbox" name="permissions[]" value="{{ $pKey }}" class="role-modal-perm">
                                            <span>{{ ucwords(str_replace(['.', '_'], ' ', $pKey)) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeRoleModal()">Cancel</button>
                <button class="btn btn-primary" type="submit" id="roleModalSubmitBtn">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Save User Type
                </button>
            </div>
        </form>
    </div>
</div>
@endcan

<script>
    const hasSuperAdmin = @json($hasSuperAdmin ?? false);
    const rolePermissionsMap = @json($rolePermissionsMap ?? []);

    function toggleSuperAdminOption(allow) {
        const opt = document.getElementById('superAdminRoleOption');
        if (!opt) return;
        opt.hidden = !allow;
        opt.disabled = !allow;
    }

    function openCreateUserModal() {
        document.getElementById('modalTitle').textContent = 'Create New User';
        document.getElementById('userMethod').value = 'POST';
        document.getElementById('userForm').action = "{{ route('users.store') }}";
        document.getElementById('userPasswordInput').required = true;
        document.getElementById('pwdHint').style.display = 'none';
        toggleSuperAdminOption(!hasSuperAdmin);
        
        document.getElementById('userNameInput').value = '';
        document.getElementById('userEmailInput').value = '';
        document.getElementById('userPasswordInput').value = '';
        document.getElementById('userRoleSelect').value = 'engineer';
        document.getElementById('userPhoneInput').value = '';
        document.getElementById('userEngCodeInput').value = '';
        document.getElementById('userZohoAccountInput').value = '';
        document.getElementById('userAllBranches').checked = false;
        document.getElementById('userIsActive').checked = true;
        syncRoleFields('engineer');

        document.getElementById('userModal').style.display = 'grid';
    }

    function openEditUserModal(user) {
        document.getElementById('modalTitle').textContent = 'Edit ' + user.name;
        document.getElementById('userMethod').value = 'PUT';
        document.getElementById('userForm').action = "/users/" + user.id;
        document.getElementById('userPasswordInput').required = false;
        document.getElementById('pwdHint').style.display = 'inline';
        toggleSuperAdminOption(!hasSuperAdmin || user.role_name === 'super_admin');

        document.getElementById('userNameInput').value = user.name || '';
        document.getElementById('userEmailInput').value = user.email || '';
        document.getElementById('userPasswordInput').value = '';
        document.getElementById('userRoleSelect').value = user.role_name || 'engineer';
        document.getElementById('userBranchSelect').value = user.branch_id || '';
        document.getElementById('userPhoneInput').value = user.phone || '';
        document.getElementById('userEngCodeInput').value = user.engineer_code || '';
        document.getElementById('userZohoAccountInput').value = user.zoho_petty_cash_account_id || '';
        document.getElementById('userAllBranches').checked = !!user.all_branches;
        document.getElementById('userIsActive').checked = !!user.is_active;
        syncRoleFields(user.role_name || 'engineer');

        document.getElementById('userModal').style.display = 'grid';
    }

    function closeUserModal() {
        document.getElementById('userModal').style.display = 'none';
    }

    function setRoleModalPermissions(permList) {
        const set = new Set(Array.isArray(permList) ? permList : []);
        document.querySelectorAll('.role-modal-perm').forEach(function (cb) {
            cb.checked = set.has(cb.value);
        });
    }

    function toggleAllRoleModalPermissions(checked) {
        document.querySelectorAll('.role-modal-perm').forEach(function (cb) {
            cb.checked = !!checked;
        });
    }

    function applyRoleTemplatePermissions(roleName) {
        if (!roleName) {
            setRoleModalPermissions([]);
            return;
        }
        setRoleModalPermissions(rolePermissionsMap[roleName] || []);
    }

    function openCreateRoleModal() {
        const modal = document.getElementById('roleModal');
        if (!modal) return;
        document.getElementById('roleModalTitle').textContent = 'New User Type';
        document.getElementById('roleModalSub').textContent = 'Add a custom user type and choose what users with this type can access.';
        document.getElementById('roleForm').action = "{{ route('roles.store') }}";
        document.getElementById('roleFormMethod').value = 'POST';
        document.getElementById('roleDisplayNameInput').value = '';
        document.getElementById('roleCopyFromWrap').style.display = '';
        document.getElementById('roleCopyFromSelect').value = '';
        setRoleModalPermissions(['dashboard.view']);
        modal.style.display = 'grid';
    }

    function openEditRoleModal(role) {
        const modal = document.getElementById('roleModal');
        if (!modal) return;
        document.getElementById('roleModalTitle').textContent = 'Edit User Type: ' + (role.display_name || role.name);
        document.getElementById('roleModalSub').textContent = 'Update the user type name or permissions.';
        document.getElementById('roleForm').action = "/roles/" + role.id;
        document.getElementById('roleFormMethod').value = 'PUT';
        document.getElementById('roleDisplayNameInput').value = role.display_name || '';
        document.getElementById('roleCopyFromWrap').style.display = 'none';
        document.getElementById('roleCopyFromSelect').value = '';
        setRoleModalPermissions(role.permissions || []);
        modal.style.display = 'grid';
    }

    function closeRoleModal() {
        const modal = document.getElementById('roleModal');
        if (modal) modal.style.display = 'none';
    }

    function syncRoleFields(role) {
        var isEng = role === 'engineer';
        var engField = document.getElementById('engCodeField');
        var zohoField = document.getElementById('zohoAccountField');
        if (engField) engField.style.display = isEng ? 'block' : 'none';
        if (zohoField) zohoField.style.display = isEng ? 'block' : 'none';
        
        if (role === 'super_admin' || role === 'accountant') {
            document.getElementById('userAllBranches').checked = true;
        }
    }
    // Roles & Permissions matrix: search + module filter and 10 permissions a page, all in the browser
    // (rows are only hidden, so unsaved ticks in Edit mode are kept when moving between pages).
    (function () {
        const table = document.getElementById('permMatrix');
        const pager = document.getElementById('matrixPager');
        if (!table || !pager) return;
        const search = document.getElementById('matrixSearch');
        const moduleSelect = document.getElementById('matrixModule');
        const rows = Array.from(table.querySelectorAll('tr[data-mx-row]'));
        const groupRows = Array.from(table.querySelectorAll('tr.group[data-mx-group]'));
        const emptyRow = table.querySelector('tr.mx-empty');
        const info = pager.querySelector('.pager-info');
        const btns = pager.querySelector('.pager-btns');
        const perPage = 10;
        const chevron = function (flip) {
            return '<svg class="ic sm' + (flip ? ' flip' : '') + '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>';
        };
        let page = 1;

        const button = function (html, label, target, opts) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-ghost btn-sm' + (opts.num ? ' pager-num' : '') + (opts.active ? ' active' : '');
            b.innerHTML = html;
            if (label) b.setAttribute('aria-label', label);
            if (opts.active) b.setAttribute('aria-current', 'page');
            if (opts.disabled) b.disabled = true;
            else if (!opts.active) b.addEventListener('click', function () { page = target; render(); });
            return b;
        };

        function render() {
            const q = (search.value || '').trim().toLowerCase();
            const mod = moduleSelect.value;
            const matched = rows.filter(function (r) {
                return (!mod || r.dataset.mxGroup === mod) && (!q || r.dataset.mxSearch.includes(q));
            });
            const lastPage = Math.max(1, Math.ceil(matched.length / perPage));
            page = Math.min(Math.max(1, page), lastPage);
            const shown = matched.slice((page - 1) * perPage, page * perPage);

            rows.forEach(function (r) { r.hidden = !shown.includes(r); });
            groupRows.forEach(function (g) {
                g.hidden = !shown.some(function (r) { return r.dataset.mxGroup === g.dataset.mxGroup; });
            });
            emptyRow.hidden = matched.length > 0;
            const scrollBox = table.closest('.table-wrap');
            if (scrollBox) { scrollBox.scrollTop = 0; }

            info.textContent = matched.length
                ? 'Showing ' + ((page - 1) * perPage + 1) + '–' + ((page - 1) * perPage + shown.length) + ' of ' + matched.length
                : 'No records';
            btns.replaceChildren();
            btns.appendChild(button(chevron(true), 'Previous page', page - 1, { disabled: page === 1 }));
            const start = Math.max(1, Math.min(page - 1, lastPage - 2));
            for (let n = start; n <= Math.min(lastPage, start + 2); n++) {
                btns.appendChild(button(String(n), 'Page ' + n, n, { num: true, active: n === page }));
            }
            btns.appendChild(button(chevron(false), 'Next page', page + 1, { disabled: page === lastPage }));
        }

        search.addEventListener('input', function () { page = 1; render(); });
        moduleSelect.addEventListener('change', function () { page = 1; render(); });
        render();
    })();
    // Roles & Permissions matrix: read-only until Edit; Save sends every changed box, Cancel puts them back.
    (function () {
        const editBtn = document.getElementById('matrixEditBtn');
        if (!editBtn) return;
        const cancelBtn = document.getElementById('matrixCancelBtn');
        const saveBtn = document.getElementById('matrixSaveBtn');
        const matrix = document.getElementById('matrix');
        const boxes = Array.from(document.querySelectorAll('input[data-perm-role]'));

        const changedBoxes = function () {
            return boxes.filter(function (box) { return box.checked !== box.defaultChecked; });
        };
        const updateSaveLabel = function () {
            const count = changedBoxes().length;
            saveBtn.disabled = count === 0;
            saveBtn.lastChild.textContent = count ? ' Save Changes (' + count + ')' : ' Save Changes';
        };
        const setEditing = function (on) {
            matrix.classList.toggle('is-editing', on);
            boxes.forEach(function (box) { box.disabled = !on; });
            editBtn.hidden = on;
            cancelBtn.hidden = !on;
            saveBtn.hidden = !on;
            if (on) updateSaveLabel();
        };

        boxes.forEach(function (box) {
            box.addEventListener('change', function () {
                box.closest('.perm-toggle').classList.toggle('is-changed', box.checked !== box.defaultChecked);
                updateSaveLabel();
            });
        });

        editBtn.addEventListener('click', function () { setEditing(true); });

        cancelBtn.addEventListener('click', function () {
            boxes.forEach(function (box) {
                box.checked = box.defaultChecked;
                box.closest('.perm-toggle').classList.remove('is-changed');
            });
            setEditing(false);
        });

        saveBtn.addEventListener('click', async function () {
            const changes = changedBoxes();
            if (!changes.length) return;
            saveBtn.disabled = true;
            cancelBtn.disabled = true;

            let failed = 0;
            for (const box of changes) {
                try {
                    const res = await fetch("{{ route('roles.permissions.update') }}", {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
                        body: JSON.stringify({ role: box.dataset.permRole, permission: box.dataset.permKey, granted: box.checked }),
                    });
                    if (!res.ok) throw new Error();
                    box.defaultChecked = box.checked;
                    box.closest('.perm-toggle').classList.remove('is-changed');
                } catch (e) {
                    failed++;
                }
            }

            cancelBtn.disabled = false;
            if (failed) {
                updateSaveLabel();
                window.showToast && window.showToast(failed + ' change' + (failed === 1 ? '' : 's') + ' could not be saved. Please try again.', 'error');
                return;
            }
            setEditing(false);
            window.showToast && window.showToast(changes.length + ' permission change' + (changes.length === 1 ? '' : 's') + ' saved.', 'ok');
        });
    })();
</script>
@endsection

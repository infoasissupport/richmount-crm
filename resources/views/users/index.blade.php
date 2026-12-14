@extends('layouts.app')

@section('title', 'Users & Roles')
@section('page_id', 'users')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Users &amp; Roles</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Users &amp; Roles</h1>
    </div>
    <div class="page-actions">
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
                            <option value="super_admin" {{ request('role') == 'super_admin' ? 'selected' : '' }}>Super Admin</option>
                            <option value="estimation" {{ request('role') == 'estimation' ? 'selected' : '' }}>Estimation User</option>
                            <option value="engineer" {{ request('role') == 'engineer' ? 'selected' : '' }}>Project Engineer</option>
                            <option value="accountant" {{ request('role') == 'accountant' ? 'selected' : '' }}>Accountant</option>
                        </select>
                    </span>
                </form>
            </div>
        </header>

        <div class="table-wrap tall">
            {{-- below 1200px each row becomes a card (#usersList rules in style.css) --}}
            <table class="table" id="usersList">
                <thead>
                    <tr>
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
                            <td class="strong u-name">
                                <span class="cell-who">
                                    <span class="avatar sm av-pink">{{ $u->initials }}</span>
                                    <span class="cell-text">
                                        {{ $u->name }}
                                        @if($u->engineer_code)<small>Code: {{ $u->engineer_code }}</small>@endif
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
                                        default => 'gray'
                                    };
                                @endphp
                                <span class="pill pill-{{ $tone }}"><i></i>{{ $u->role_label }}</span>
                            </td>
                            <td class="u-branch">
                                <svg class="ic sm u-ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                                {{ $u->all_branches ? 'All Branches' : ($u->branch ? \Illuminate\Support\Str::replaceEnd(' Branch', '', $u->branch->name) : '—') }}
                            </td>
                            <td class="u-email"><svg class="ic sm u-ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-mail"/></svg><span>{{ $u->email }}</span></td>
                            <td class="u-phone"><svg class="ic sm u-ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-phone"/></svg><span>{{ $u->phone ?: '—' }}</span></td>
                            <td class="u-status">
                                <span class="pill {{ $u->is_active ? 'pill-green' : 'pill-red' }}">
                                    <i></i>{{ $u->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="ta-c u-act">
                                <span class="row-actions">
                                    @can('users.edit')
                                    <button class="act edit" type="button" title="Edit" onclick="openEditUserModal({{ json_encode($u) }})">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                    </button>
                                    @endcan

                                    @if(auth()->id() !== $u->id)
                                    <form action="{{ route('auth.switch-user') }}" method="POST" style="display:inline;">
                                        @csrf
                                        <input type="hidden" name="user_id" value="{{ $u->id }}">
                                        <button class="act" type="submit" title="Switch to this user">
                                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-log-out"/></svg>
                                        </button>
                                    </form>
                                    @endif

                                    @can('users.edit')
                                    @if(auth()->id() !== $u->id)
                                    <form action="{{ route('users.destroy', $u) }}" method="POST" style="display:inline;" data-confirm="User {{ $u->name }} will be deleted." data-confirm-title="Delete user?" data-confirm-ok="Delete" data-confirm-tone="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button class="act delete" type="submit" title="Delete">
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
                            <td colspan="7" class="empty">No users found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->total() > 0)
            {{ $users->withQueryString()->links() }}
        @endif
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

        $roleList = [
            'super_admin' => 'Super Admin',
            'estimation' => 'Estimation User',
            'engineer' => 'Project Engineer',
            'accountant' => 'Accountant',
        ];
        // short column headings used on phones
        $roleShort = ['super_admin' => 'Admin', 'estimation' => 'Estimation', 'engineer' => 'Engineer', 'accountant' => 'Accounts'];

        // users with roles.edit tick/untick permissions here (saved at once); Super Admin's column stays read-only
        $canEditMatrix = auth()->user()->can('roles.edit');
    @endphp

    <section class="card" id="matrix">
        <header class="card-head">
            <h2>Roles &amp; Permissions Matrix</h2>
            @if($canEditMatrix)
                <div class="head-actions">
                    <button type="button" class="btn btn-ghost btn-sm" id="matrixEditBtn">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                        Edit
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm" id="matrixCancelBtn" hidden>Cancel</button>
                    <button type="button" class="btn btn-primary btn-sm" id="matrixSaveBtn" hidden>
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                        Save Changes
                    </button>
                </div>
            @endif
        </header>
        <div class="table-wrap tall">
            <table class="table matrix">
                <thead>
                    <tr>
                        <th>Permission</th>
                        <th class="mx-key">Key</th>
                        @foreach($roleList as $roleKey => $roleLabel)
                            <th class="ta-c mx-role"><span class="role-full">{{ $roleLabel }}</span><span class="role-short">{{ $roleShort[$roleKey] }}</span></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($groups as $groupTitle => $permKeys)
                        <tr class="group"><td colspan="6"><strong>{{ $groupTitle }}</strong></td></tr>
                        @foreach($permKeys as $pKey)
                            <tr>
                                <td class="strong">{{ ucwords(str_replace(['.', '_'], ' ', $pKey)) }}</td>
                                <td class="mx-key"><code>{{ $pKey }}</code></td>
                                @foreach($roleList as $roleKey => $roleLabel)
                                    @php
                                        $roleModel = $roles->firstWhere('name', $roleKey);
                                        $has = $roleModel && $roleModel->hasPermissionTo($pKey);
                                    @endphp
                                    <td class="ta-c">
                                        @if($canEditMatrix && in_array($roleKey, \App\Http\Requests\User\UpdateRolePermissionRequest::EDITABLE_ROLES, true))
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
                </tbody>
            </table>
        </div>
    </section>

    {{-- Audit Log Card --}}
    @can('audit.view')
    <section class="card" id="auditLog">
        <header class="card-head">
            <h2>Audit Log (Recent Activity)</h2>
        </header>
        <div class="table-wrap tall">
            {{-- below 1200px each entry becomes a card (#auditList rules in style.css) --}}
            <table class="table" id="auditList">
                <thead>
                    <tr>
                        <th>When</th>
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
                                in_array($log->action, ['created', 'approved', 'login', 'permission_granted'], true) => 'green',
                                in_array($log->action, ['deleted', 'rejected', 'permission_revoked'], true) => 'red',
                                default => 'blue',
                            };
                        @endphp
                        <tr>
                            <td class="al-when"><svg class="ic sm u-ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-clock"/></svg><time data-local-dt="dot" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('d M Y · h:i A') }}</time></td>
                            <td class="strong al-user">{{ $log->user?->name ?? 'System' }}</td>
                            <td class="al-action">
                                <span class="pill pill-{{ $actionTone }}">{{ ucfirst(str_replace('_', ' ', $log->action)) }}</span>
                            </td>
                            <td class="al-target">{{ $log->entity_type }} @if($log->entity_id)#{{ $log->entity_id }}@endif</td>
                            <td class="al-desc">{{ $log->description ?: '—' }}</td>
                            <td class="al-ip"><code>{{ $log->ip_address ?: '—' }}</code></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty">No audit events recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($auditLogs->total() > 0)
            {{ $auditLogs->links() }}
        @endif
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
                        <span class="field-label req">Role</span>
                        <span class="select-wrap">
                            <select name="role_name" id="userRoleSelect" required onchange="syncRoleFields(this.value)">
                                <option value="super_admin" id="superAdminRoleOption">Super Admin (All access)</option>
                                <option value="estimation">Estimation User</option>
                                <option value="engineer" selected>Project Engineer</option>
                                <option value="accountant">Accountant</option>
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
                            <b>Account is active</b>
                            <small>Turn off to block this user from signing in</small>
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

<script>
    const hasSuperAdmin = @json($hasSuperAdmin ?? false);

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

        document.getElementById('userModal').style.display = 'grid';
    }

    function closeUserModal() {
        document.getElementById('userModal').style.display = 'none';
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

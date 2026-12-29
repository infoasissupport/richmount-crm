@extends('layouts.app')

@section('title', 'Branches')
@section('page_id', 'branches')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Branches</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Branches</h1>
    </div>
    <div class="page-actions">
        @can('branches.edit')
        <button class="btn btn-primary" type="button" onclick="openCreateBranchModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
            New Branch
        </button>
        @endcan
    </div>
</section>

<div class="dash-scroll">
    {{-- Branches Card --}}
    <section class="card" id="branchesTable">
        <header class="card-head recent-head">
            <h2>
                All Branches
            </h2>
            {{-- same filter bar as the other lists; keeps the engineers filter when this one changes --}}
            <div class="head-actions">
            <form method="GET" action="{{ route('branches.index') }}" class="recent-filters">
                @foreach(['engineer_search' => $engineerSearch, 'engineer_branch' => $engineerBranch] as $keepName => $keepValue)
                    @if($keepValue !== '')<input type="hidden" name="{{ $keepName }}" value="{{ $keepValue }}">@endif
                @endforeach
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="branch_search" value="{{ $branchSearch }}" placeholder="Search code, name, address, TRN..." aria-label="Search branches" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                    <select name="branch_status" aria-label="Filter branches by status" onchange="this.form.submit()">
                        <option value="">All Status</option>
                        <option value="active" @selected($branchStatus === 'active')>Active</option>
                        <option value="inactive" @selected($branchStatus === 'inactive')>Inactive</option>
                    </select>
                </span>
            </form>
            </div>
        </header>

        <div class="table-wrap recent-wrap">
            {{-- below 1200px each row becomes a card (#branchList rules in style.css) --}}
            <table class="table" id="branchList">
                <thead>
                    <tr>
                        <th class="rl-no">Sl No</th>
                        <th>Code</th>
                        <th>Branch Name</th>
                        <th>Country</th>
                        <th>Quote Format</th>
                        <th>TRN Number</th>
                        <th class="num">Engineers</th>
                        <th class="num">Total Users</th>
                        <th>Status</th>
                        <th class="ta-c">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($branches as $b)
                        <tr>
                            <td class="rl-no b-idx">{{ $branches->firstItem() + $loop->index }}</td>
                            <td class="strong b-code">{{ $b->code }}</td>
                            <td class="strong b-name" title="{{ $b->address }}">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($b->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($b->name) }}</span>
                                    <span class="cell-text">
                                        {{ $b->name }}
                                        @if($b->address)<small>{{ $b->address }}</small>@endif
                                    </span>
                                </span>
                            </td>
                            <td class="b-country" data-label="Country">{{ $b->country }}</td>
                            <td class="b-format">
                                @php
                                    $fmtLabel = match($b->quote_format) {
                                        'format_1' => 'Quote Format 1',
                                        'format_2' => 'Quote Format 2',
                                        'format_3' => 'Quote Format 3',
                                        default => $b->quote_format
                                    };
                                @endphp
                                <span class="pill pill-primary"><i></i>{{ $fmtLabel }}</span>
                            </td>
                            <td class="b-trn" data-label="TRN"><code>{{ $b->trn_number ?: '—' }}</code></td>
                            <td class="num b-eng" data-label="Engineers"><span class="pill pill-blue">{{ $b->engineers_count }}</span></td>
                            <td class="num b-users" data-label="Users"><span class="pill pill-gray">{{ $b->users_count }}</span></td>
                            <td class="b-status">
                                <span class="pill {{ $b->is_active ? 'pill-green' : 'pill-red' }}">
                                    <i></i>{{ $b->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="ta-c b-act">
                                <span class="row-actions">
                                    @can('branches.edit')
                                    <button class="act edit" type="button" title="Edit" onclick="openEditBranchModal({{ json_encode($b) }})">
                                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-edit"/></svg>
                                    </button>

                                    @if($b->users_count == 0)
                                    <form action="{{ route('branches.destroy', $b) }}" method="POST" style="display:inline;" data-confirm="Branch {{ $b->name }} will be deleted." data-confirm-title="Delete branch?" data-confirm-ok="Delete" data-confirm-tone="danger">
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
                            <td colspan="10" class="empty">{{ $branchSearch !== '' || $branchStatus !== '' ? 'No branches match your filters.' : 'No branches configured.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $branches->links() }}
    </section>

    {{-- Engineers by Branch Card --}}
    <section class="card" id="engineersTable">
        <header class="card-head recent-head">
            <h2>
                Engineers by Branch
            </h2>
            <div class="head-actions">
            <form method="GET" action="{{ route('branches.index') }}#engineersTable" class="recent-filters">
                @foreach(['branch_search' => $branchSearch, 'branch_status' => $branchStatus] as $keepName => $keepValue)
                    @if($keepValue !== '')<input type="hidden" name="{{ $keepName }}" value="{{ $keepValue }}">@endif
                @endforeach
                <label class="search-input recent-search">
                    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                    <input type="search" name="engineer_search" value="{{ $engineerSearch }}" placeholder="Search name, email, phone, code..." aria-label="Search engineers" onchange="this.form.submit()">
                </label>
                <span class="select-wrap mini with-icon">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-building"/></svg>
                    <select name="engineer_branch" aria-label="Filter engineers by branch" onchange="this.form.submit()">
                        <option value="">All Branches</option>
                        @foreach($branchOptions as $branchOption)
                            <option value="{{ $branchOption->id }}" @selected($engineerBranch === (string) $branchOption->id)>{{ $branchOption->name }}</option>
                        @endforeach
                        <option value="none" @selected($engineerBranch === 'none')>Unassigned</option>
                    </select>
                </span>
            </form>
            </div>
        </header>

        <div class="table-wrap recent-wrap">
            {{-- below 1200px each row becomes a card (#engList rules in style.css) --}}
            <table class="table" id="engList">
                <thead>
                    <tr>
                        <th class="rl-no">Sl No</th>
                        <th>Engineer</th>
                        <th>Branch</th>
                        <th>Code</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Zoho Petty Cash Account</th>
                        <th class="num">Cash in Hand (AED)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($engineers as $eng)
                        <tr>
                            <td class="rl-no e-idx">{{ $engineers->firstItem() + $loop->index }}</td>
                            <td class="strong e-name" title="{{ $eng->name }}">
                                <span class="cell-who">
                                    <span class="avatar sm av-{{ \App\Support\Avatar::tone($eng->name) }}" aria-hidden="true">{{ \App\Support\Avatar::initials($eng->name) }}</span>
                                    <span class="cell-text">
                                        {{ $eng->name }}
                                        <small>Project Engineer</small>
                                    </span>
                                </span>
                            </td>
                            <td class="e-branch"><span class="pill pill-gray">{{ $eng->branch?->short_name ?? 'Unassigned' }}</span></td>
                            <td class="e-code"><code>{{ $eng->engineer_code ?: '—' }}</code></td>
                            <td class="e-email"><svg class="ic sm u-ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-mail"/></svg><span>{{ $eng->email }}</span></td>
                            <td class="e-phone"><svg class="ic sm u-ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-phone"/></svg><span>{{ $eng->phone ?: '—' }}</span></td>
                            <td class="e-zoho" data-label="Zoho petty cash account">
                                <span class="pill pill-gray src-pill">
                                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-book"/></svg>
                                    {{ $eng->zoho_petty_cash_account_id ?: 'Petty Cash - ' . $eng->name }}
                                </span>
                            </td>
                            <td @class(['num e-cash', 'is-neg' => $eng->cash_balance < 0]) data-label="Cash in hand"><b>{{ number_format($eng->cash_balance, 2) }}</b></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="empty">{{ $engineerSearch !== '' || $engineerBranch !== '' ? 'No engineers match your filters.' : 'No project engineers found.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $engineers->links() }}
    </section>
</div>

{{-- Create / Edit Branch Modal --}}
<div class="modal-wrap" id="branchModal" style="display: none;">
    <div class="modal modal-md" role="dialog" aria-modal="true" aria-labelledby="branchModalTitle">
        <div class="modal-head">
            <div>
                <h3 id="branchModalTitle">New Branch</h3>
            </div>
            <button class="icon-btn" type="button" onclick="closeBranchModal()" aria-label="Close">
                <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        <form id="branchForm" method="POST" action="{{ route('branches.store') }}">
            @csrf
            <input type="hidden" name="_method" id="branchMethod" value="POST">

            <div class="modal-body">
                <div class="form-grid">
                    <label class="field">
                        <span class="field-label req">Branch Name</span>
                        <input name="name" id="branchNameInput" required maxlength="100" placeholder="e.g. Head Office">
                    </label>

                    <label class="field">
                        <span class="field-label req">Short Name</span>
                        <input name="short_name" id="branchShortInput" required maxlength="50" placeholder="e.g. Head Office">
                    </label>

                    <label class="field">
                        <span class="field-label req">Branch Code</span>
                        <input name="code" id="branchCodeInput" required maxlength="20" placeholder="e.g. RMC">
                    </label>

                    <label class="field">
                        <span class="field-label">Document Number Prefix</span>
                        <input name="number_prefix" id="branchNumberPrefixInput" maxlength="16" placeholder="e.g. RMC, RMW, RMA" style="text-transform: uppercase;">
                    </label>

                    <label class="field">
                        <span class="field-label req">Country</span>
                        <input name="country" id="branchCountryInput" required maxlength="50" value="UAE">
                    </label>

                    <label class="field">
                        <span class="field-label req">Quote Format Template</span>
                        <span class="select-wrap">
                            <select name="quote_format" id="branchFormatSelect" required>
                                <option value="format_1">Format 1 (Dubai Standard)</option>
                                <option value="format_2">Format 2 (Abu Dhabi Technical)</option>
                                <option value="format_3">Format 3 (Northern Emirates)</option>
                            </select>
                        </span>
                    </label>

                    <label class="field">
                        <span class="field-label">TRN Number (VAT)</span>
                        <input name="trn_number" id="branchTrnInput" maxlength="50" placeholder="e.g. 100 234 567 800 001">
                    </label>

                    <label class="field span-2">
                        <span class="field-label">Office Address</span>
                        <input name="address" id="branchAddressInput" maxlength="255" placeholder="Building, Suite, City">
                    </label>

                    <label class="field">
                        <span class="field-label">Contact Phone</span>
                        <input name="phone" id="branchPhoneInput" maxlength="30" placeholder="+971 4 000 0000">
                    </label>

                    <label class="field">
                        <span class="field-label">Email Address</span>
                        <input name="email" id="branchEmailInput" type="email" maxlength="100" placeholder="branch@richmount.ae">
                    </label>

                    <label class="switch-row span-2" for="branchIsActive">
                        <span class="switch-row-text">
                            <b>Branch is active</b>
                            <small>Turn off to mark this branch as inactive</small>
                        </span>
                        <span class="switch">
                            <input type="checkbox" name="is_active" id="branchIsActive" value="1" checked>
                            <i></i>
                        </span>
                    </label>
                </div>
            </div>

            <div class="modal-foot">
                <button class="btn btn-ghost" type="button" onclick="closeBranchModal()">Cancel</button>
                <button class="btn btn-primary" type="submit">
                    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-check"/></svg>
                    Save Branch
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openCreateBranchModal() {
        document.getElementById('branchModalTitle').textContent = 'New Branch';
        document.getElementById('branchMethod').value = 'POST';
        document.getElementById('branchForm').action = "{{ route('branches.store') }}";
        
        document.getElementById('branchNameInput').value = '';
        document.getElementById('branchShortInput').value = '';
        document.getElementById('branchCodeInput').value = '';
        document.getElementById('branchNumberPrefixInput').value = '';
        document.getElementById('branchCountryInput').value = 'UAE';
        document.getElementById('branchFormatSelect').value = 'format_1';
        document.getElementById('branchTrnInput').value = '';
        document.getElementById('branchAddressInput').value = '';
        document.getElementById('branchPhoneInput').value = '';
        document.getElementById('branchEmailInput').value = '';
        document.getElementById('branchIsActive').checked = true;

        document.getElementById('branchModal').style.display = 'grid';
    }

    function openEditBranchModal(branch) {
        document.getElementById('branchModalTitle').textContent = 'Edit ' + branch.name;
        document.getElementById('branchMethod').value = 'PUT';
        document.getElementById('branchForm').action = "/branches/" + branch.id;

        document.getElementById('branchNameInput').value = branch.name || '';
        document.getElementById('branchShortInput').value = branch.short_name || '';
        document.getElementById('branchCodeInput').value = branch.code || '';
        document.getElementById('branchNumberPrefixInput').value = branch.number_prefix || branch.code || '';
        document.getElementById('branchCountryInput').value = branch.country || 'UAE';
        document.getElementById('branchFormatSelect').value = branch.quote_format || 'format_1';
        document.getElementById('branchTrnInput').value = branch.trn_number || '';
        document.getElementById('branchAddressInput').value = branch.address || '';
        document.getElementById('branchPhoneInput').value = branch.phone || '';
        document.getElementById('branchEmailInput').value = branch.email || '';
        document.getElementById('branchIsActive').checked = !!branch.is_active;

        document.getElementById('branchModal').style.display = 'grid';
    }

    function closeBranchModal() {
        document.getElementById('branchModal').style.display = 'none';
    }
</script>
@endsection

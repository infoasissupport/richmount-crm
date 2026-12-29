<aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <a class="brand" href="{{ route('dashboard') }}" aria-label="Rich Mount Business Suite home">
        <img class="brand-logo" src="{{ asset('images/rich-mount-logo.png') }}" alt="Rich Mount Business Suite Logo" width="64" height="49">
        {{-- collapsed sidebar: the mountain mark alone, since the full logo is too small to read in the narrow rail --}}
        <img class="brand-mark" src="{{ asset('images/rich-mount-mark.png') }}" alt="" width="48" height="39" aria-hidden="true">
        <span class="brand-text">
            <span class="brand-name">RICH MOUNT</span>
            <span class="brand-sub">BUSINESS SUITE</span>
        </span>
    </a>
    <button class="sidebar-close" type="button" onclick="document.getElementById('app').classList.remove('nav-open')" aria-label="Close menu">
        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-x"/></svg>
    </button>

    <div class="sidebar-inner">
        <!-- <label class="side-search">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
            <input type="search" id="menuSearch" placeholder="Search menu..." aria-label="Search menu">
        </label> -->

        <nav class="nav" id="nav">
            {{-- Dashboard --}}
            @can('dashboard.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" title="Dashboard" {{ request()->routeIs('dashboard') ? 'aria-current="page"' : '' }}>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-nav-dashboard"/></svg></span>
                    <span class="nav-label">Dashboard</span>
                </a>
            </div>
            @endcan

            {{-- Lead Management --}}
            @can('leads.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('leads.*') ? 'active' : '' }}" href="{{ route('leads.index') }}" title="Lead Management" @if(request()->routeIs('leads.*')) aria-current="page" @endif>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-user-plus"/></svg></span>
                    <span class="nav-label">Lead Management</span>
                </a>
            </div>
            @endcan

            {{-- Quotations --}}
            @can('quotes.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('quotations.*') ? 'active' : '' }}" href="{{ route('quotations.index') }}" title="Quotations" @if(request()->routeIs('quotations.*')) aria-current="page" @endif>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-nav-quotes"/></svg></span>
                    <span class="nav-label">Quotations</span>
                </a>
            </div>
            @endcan

            {{-- Projects --}}
            @can('projects.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('projects.*') ? 'active' : '' }}" href="{{ route('projects.index') }}" title="Projects" @if(request()->routeIs('projects.*')) aria-current="page" @endif>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-briefcase"/></svg></span>
                    <span class="nav-label">Projects</span>
                </a>
            </div>
            @endcan

            {{-- Expenses --}}
            @can('expenses.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('expenses.*') ? 'active' : '' }}" href="{{ route('expenses.index') }}" title="Expenses" @if(request()->routeIs('expenses.*')) aria-current="page" @endif>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-wallet"/></svg></span>
                    <span class="nav-label">Expenses</span>
                </a>
            </div>
            @endcan

            {{-- Finance / Approval Center --}}
            @can('transactions.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('finance.*') ? 'active' : '' }}" href="{{ route('finance.index') }}" title="Finance" @if(request()->routeIs('finance.*')) aria-current="page" @endif>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-nav-finance"/></svg></span>
                    <span class="nav-label">Finance</span>
                </a>
            </div>
            @endcan

            {{-- Zoho Books --}}
            @can('zoho.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('zoho.*') ? 'active' : '' }}" href="{{ route('zoho.index') }}" title="Zoho Books" {{ request()->routeIs('zoho.*') ? 'aria-current="page"' : '' }}>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-nav-zoho"/></svg></span>
                    <span class="nav-label">Zoho Books</span>
                </a>
            </div>
            @endcan

            {{-- Reports --}}
            @can('reports.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}" title="Reports" {{ request()->routeIs('reports.*') ? 'aria-current="page"' : '' }}>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chart"/></svg></span>
                    <span class="nav-label">Reports</span>
                </a>
            </div>
            @endcan

            {{-- Users & Roles --}}
            @can('users.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('users.*') ? 'active' : '' }}" href="{{ route('users.index') }}" title="Users & Roles" @if(request()->routeIs('users.*')) aria-current="page" @endif>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-nav-users"/></svg></span>
                    <span class="nav-label">Users & Roles</span>
                </a>
            </div>
            @endcan

            {{-- Branches --}}
            @can('branches.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('branches.*') ? 'active' : '' }}" href="{{ route('branches.index') }}" title="Branches" {{ request()->routeIs('branches.*') ? 'aria-current="page"' : '' }}>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-nav-branches"/></svg></span>
                    <span class="nav-label">Branches</span>
                </a>
            </div>
            @endcan

            {{-- Settings --}}
            @can('settings.view')
            <div class="nav-group">
                <a class="nav-item {{ request()->routeIs('settings.*') ? 'active' : '' }}" href="{{ route('settings.index') }}" title="Settings" {{ request()->routeIs('settings.*') ? 'aria-current="page"' : '' }}>
                    <span class="nav-ic"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-settings"/></svg></span>
                    <span class="nav-label">Settings</span>
                </a>
            </div>
            @endcan
        </nav>
    </div>
</aside>

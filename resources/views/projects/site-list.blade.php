{{-- Projects page for site in charge users: the Active Projects figure and one list of projects
     (number, client and description), with no amounts, quotation details or links --}}
@extends('layouts.app')

@section('title', 'Projects')
@section('page_id', 'projects')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Projects</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Projects</h1>
    </div>
</section>

<div class="dash-scroll">
    <section class="kpi-grid three value-colored" id="kpis" aria-label="Key figures">
        <a class="kpi" href="{{ route('projects.index', ['tab' => 'active']) }}" title="Show active projects">
            <span class="kpi-value">{{ number_format($activeCount) }}</span>
            <span class="kpi-label">Active Projects</span>
        </a>
    </section>

    <section class="card fill" id="projectsTable">
        <header class="card-head recent-head">
            <h2>{{ $tab === 'active' ? 'Active Projects' : 'All Projects' }}</h2>

            <div class="head-actions">
                <form method="GET" action="{{ route('projects.index') }}" class="recent-filters">
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="search" placeholder="Search projects..." value="{{ request('search') }}" aria-label="Search projects" onchange="this.form.submit()">
                    </label>

                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="tab" aria-label="Filter projects" onchange="this.form.submit()">
                            <option value="active" @selected($tab === 'active')>Active Projects</option>
                            <option value="all" @selected($tab !== 'active')>All Projects</option>
                        </select>
                    </span>
                </form>
            </div>
        </header>

        @include('projects.partials.site-table', ['withNumber' => true])
    </section>
</div>
@endsection

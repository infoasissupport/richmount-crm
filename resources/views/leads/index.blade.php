@extends('layouts.app')

@section('title', 'Lead Management')
@section('page_id', 'leads')

@section('breadcrumbs')
    <svg class="ic sep" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-chevron-right"/></svg>
    <span class="crumb current">Lead Management</span>
@endsection

@section('content')
<section class="page-head" id="pageHead">
    <div>
        @include('partials.page-back')
        <h1>Lead Management</h1>
    </div>
    <div class="page-actions">
        @can('leads.create')
        <button class="btn btn-primary btn-lg" type="button" onclick="openNewLeadModal()">
            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-plus"/></svg>
            New Lead
        </button>
        @endcan
    </div>
</section>

<div class="dash-scroll">
    {{-- KPIs --}}
    @include('partials.kpi-cards', ['kpis' => $kpiCards, 'gridClass' => 'four'])

    {{-- Leads Table Card --}}
    <section class="card fill" id="leadsTable">
        <header class="card-head recent-head">
            <h2>Leads Directory</h2>
            <div class="head-actions">
                {{-- same filter bar design as the dashboard's Recent Leads --}}
                <form method="GET" action="{{ route('leads.index') }}" class="recent-filters">
                    <label class="search-input recent-search">
                        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search leads by name, company, subject..." aria-label="Search leads" data-live-search autocomplete="off">
                    </label>

                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-filter"/></svg>
                        <select name="status" aria-label="Filter by status" onchange="this.form.submit()">
                            <option value="">All Status</option>
                            <option value="New" {{ strcasecmp((string) request('status'), 'New') === 0 ? 'selected' : '' }}>New</option>
                            <option value="Opened" {{ strcasecmp((string) request('status'), 'Opened') === 0 ? 'selected' : '' }}>Opened</option>
                            <option value="Contacted" {{ strcasecmp((string) request('status'), 'Contacted') === 0 ? 'selected' : '' }}>Contacted</option>
                            <option value="Proposal" {{ strcasecmp((string) request('status'), 'Proposal') === 0 ? 'selected' : '' }}>Proposal</option>
                            <option value="Pending Approval" {{ strcasecmp((string) request('status'), 'Pending Approval') === 0 ? 'selected' : '' }}>Pending Approval</option>
                            <option value="Approved" {{ strcasecmp((string) request('status'), 'Approved') === 0 ? 'selected' : '' }}>Approved</option>
                            <option value="Revision Req." {{ in_array(strtolower((string) request('status')), ['revision req.', 'revision req', 'revision required', 'rejected'], true) ? 'selected' : '' }}>Revision Req.</option>
                            <option value="Negotiation" {{ strcasecmp((string) request('status'), 'Negotiation') === 0 ? 'selected' : '' }}>Negotiation</option>
                            <option value="Won" {{ strcasecmp((string) request('status'), 'Won') === 0 ? 'selected' : '' }}>Won</option>
                            <option value="Lost" {{ strcasecmp((string) request('status'), 'Lost') === 0 ? 'selected' : '' }}>Lost</option>
                            <option value="Closed" {{ strcasecmp((string) request('status'), 'Closed') === 0 ? 'selected' : '' }}>Closed</option>
                        </select>
                    </span>

                    {{-- Estimation User filter (not shown to engineers) --}}
                    @if($estimators->isNotEmpty())
                        <span class="select-wrap mini with-icon">
                            <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-user"/></svg>
                            <select name="estimator_id" aria-label="Filter by estimation user" onchange="this.form.submit()">
                                <option value="">All Estimation Users</option>
                                @foreach($estimators as $estimator)
                                    <option value="{{ $estimator->id }}" @selected((string) request('estimator_id') === (string) $estimator->id)>{{ $estimator->name }}</option>
                                @endforeach
                            </select>
                        </span>
                    @endif

                    <span class="select-wrap mini with-icon">
                        <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-calendar"/></svg>
                        <select name="period" aria-label="Date period" onchange="this.form.submit()">
                            @php $leadPeriod = request('period', 'all'); @endphp
                            <option value="month" {{ $leadPeriod === 'month' ? 'selected' : '' }}>This Month</option>
                            <option value="7" {{ $leadPeriod === '7' ? 'selected' : '' }}>Last 7 Days</option>
                            <option value="30" {{ $leadPeriod === '30' ? 'selected' : '' }}>Last 30 Days</option>
                            <option value="year" {{ $leadPeriod === 'year' ? 'selected' : '' }}>This Year</option>
                            <option value="all" {{ $leadPeriod === 'all' ? 'selected' : '' }}>All Time</option>
                        </select>
                    </span>
                </form>
            </div>
        </header>

        @include('leads.partials.table', ['leads' => $leads, 'emptyText' => 'No leads found in this view.', 'nameHeader' => 'Client Name'])

        @if($leads->total() > 0)
            {{ $leads->withQueryString()->links() }}
        @endif
    </section>
</div>

@include('leads.partials.form-modal')
@include('leads.partials.row-tools')

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var params = new URLSearchParams(window.location.search);
        if (params.get('new') === '1') {
            openNewLeadModal();
        }
    });
</script>
@endpush
@endsection

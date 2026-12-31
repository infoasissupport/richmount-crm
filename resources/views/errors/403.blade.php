{{-- shown whenever a signed-in user opens a page their user type has no permission for; the menu stays available --}}
@extends(auth()->check() && ! request()->boolean('embed') ? 'layouts.app' : 'layouts.embed')

@section('title', 'No Access')
@section('page_id', 'no-access')

@section('content')
@php
    // reasons given in the code are shown as they are; Laravel's own wording is replaced
    $reason = trim($exception->getMessage());
    $isDefaultReason = in_array($reason, ['', 'Forbidden', 'This action is unauthorized.', 'User does not have the right permissions.', 'User does not have the right roles.'], true);
@endphp
<section class="card no-access">
    <span class="confirm-icon" aria-hidden="true"><svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><use href="#i-alert"/></svg></span>
    <h1>You don't have access to this page</h1>
    <p>{{ $isDefaultReason ? 'Your user type does not include this page. If you need it, please ask your administrator.' : $reason }}</p>
    @if(auth()->user()?->can('dashboard.view') && ! request()->boolean('embed') && ! request()->routeIs('dashboard'))
        <a class="btn btn-primary btn-lg" href="{{ route('dashboard') }}">Go to Dashboard</a>
    @endif
</section>
@endsection

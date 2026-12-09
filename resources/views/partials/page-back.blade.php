{{--
    Back button at the left of the page title: goes to the page's parent breadcrumb
    (the last link in @section('breadcrumbs')), or to the Dashboard for top-level pages.
--}}
@php
    preg_match_all('/<a class="crumb" href="([^"]+)"[^>]*>([^<]+)<\/a>/', $__env->yieldContent('breadcrumbs'), $parentCrumbs);
    $backUrl = html_entity_decode(last($parentCrumbs[1]) ?: route('dashboard'));
    $backLabel = trim(html_entity_decode(last($parentCrumbs[2]) ?: 'Dashboard'));
@endphp
<a class="page-back" href="{{ $backUrl }}" data-tip="Back to {{ $backLabel }}" aria-label="Back to {{ $backLabel }}">
    <svg class="ic" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-arrow-left"/></svg>
</a>

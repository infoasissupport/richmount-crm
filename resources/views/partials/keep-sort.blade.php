{{-- Keeps the date order chosen in the tables (partials.date-sort) when a filter form is submitted. --}}
@foreach(request()->query() as $queryKey => $queryValue)
    @if(str_ends_with((string) $queryKey, '_sort') && is_string($queryValue))
        <input type="hidden" name="{{ $queryKey }}" value="{{ $queryValue }}">
    @endif
@endforeach

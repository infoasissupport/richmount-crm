{{-- Carries the page's other filters through a table's filter form. Needs $except: query keys this form sets or resets. --}}
@foreach(request()->except($except) as $queryKey => $queryValue)
    @if(is_scalar($queryValue))
        <input type="hidden" name="{{ $queryKey }}" value="{{ $queryValue }}">
    @endif
@endforeach

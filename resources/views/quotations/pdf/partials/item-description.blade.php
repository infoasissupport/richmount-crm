{{-- Description of one item in quotations.pdf.standard: its text, sub-descriptions and (when $photosInCell) photos. --}}
{!! \App\Support\RichText::toHtml($line->description) !!}
@foreach($row['subdescs'] as $subdesc)
    <div class="subdesc">{!! \App\Support\RichText::toHtml($subdesc->description) !!}</div>
@endforeach
@if($photosInCell)
    @foreach($photos as $photo)
        <span class="photo"><img src="{{ $photo['src'] }}" width="{{ $photo['w'] }}" height="{{ $photo['h'] }}" alt="">@if($photo['caption'])<small>{{ $photo['caption'] }}</small>@endif</span>
    @endforeach
@endif

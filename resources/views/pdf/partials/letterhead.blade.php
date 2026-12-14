{{-- Company letterhead (public/images/letterhead.png, rule included) for dompdf documents: quotations, tax invoice, purchase order, work completion report --}}
@php $letterheadImage = public_path('images/letterhead.png'); @endphp
@if(is_file($letterheadImage))
    <img src="{{ $letterheadImage }}" alt="Rich Mount Contracting &amp; Interiors L.L.C" style="display: block; width: 100%;">
@else
    <div style="border-bottom: 1.5px solid #111; padding-bottom: 6px; text-align: right;">
        <div style="color: #9b1b3a; font-size: 17px; font-weight: bold;">Rich Mount Contracting &amp; Interiors L.L.C</div>
        <div style="font-size: 11px;">Tel: 042950285 | PO Box 97921 | Dubai, UAE</div>
        <div style="font-size: 11px;">www.rich-mounts.com | info@rich-mounts.com</div>
    </div>
@endif

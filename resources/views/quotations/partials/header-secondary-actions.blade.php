{{--
    Builder header's secondary actions: Preview PDF, Clone and Save Draft.
    Shown inline in the header on wide screens and inside the right-hand actions drawer (#qActionsDrawer) at 1200px and below.
    Needs: $quote (Quotation or null for a new quotation).
--}}
@include('quotations.partials.pdf-buttons')
@if($quote)
    @can('quotes.create')
    <button class="btn btn-ghost" type="button" onclick="openCloneModal()">
        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-clipboard"/></svg>
        Clone
    </button>
    @endcan
@endif
@if(! $quote || in_array($quote->status, ['draft', 'rejected'], true))
    {{-- a new quotation: Save Draft creates it --}}
    <button class="btn btn-ghost" type="button" onclick="submitQuoteForm()">
        <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-bookmark"/></svg>
        Save Draft
    </button>
@endif

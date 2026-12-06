{{--
    Builder header: Preview PDF (opens the preview), Download PDF and Print PDF, all rendered from the form as it is now.
    Behaviour: openQuotePreviewModal(), downloadPdf(), printPdf() in the builder script.
--}}
<button class="btn btn-ghost" type="button" onclick="openQuotePreviewModal()">
    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
    Preview PDF
</button>
<button class="btn btn-ghost icon-only" type="button" onclick="downloadPdf()" title="Download PDF" aria-label="Download PDF">
    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-download"/></svg>
</button>
<button class="btn btn-ghost icon-only" type="button" onclick="printPdf()" title="Print PDF" aria-label="Print PDF">
    <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-printer"/></svg>
</button>

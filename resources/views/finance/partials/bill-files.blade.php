{{-- Submitter's receipt, the physical bill scanned by Accounts, and the compact upload control for the physical bill.
     Images and PDFs open in the preview popup (public/js/file-preview.js); other files open in a new tab. --}}
@php
    $previewType = function (?string $path): ?string {
        $ext = strtolower(pathinfo((string) $path, PATHINFO_EXTENSION));

        return in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg'], true) ? 'image' : ($ext === 'pdf' ? 'pdf' : null);
    };
    $receiptPreview = $previewType($exp->receipt_file);
    $billPreview = $previewType($exp->physical_bill_file);
@endphp
<div class="bill-files">
    @if($exp->receipt_file)
        <a href="{{ asset('storage/' . $exp->receipt_file) }}" target="_blank" @if($receiptPreview) data-preview="{{ $receiptPreview }}" data-preview-title="Receipt · {{ $exp->expense_number ?? 'Expense #' . $exp->id }}" @endif class="btn btn-ghost btn-sm" title="View receipt uploaded by {{ $exp->user?->name ?? 'submitter' }}">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
            Receipt
        </a>
    @else
        <span class="btn btn-ghost btn-sm" title="{{ $exp->user?->name ?? 'The submitter' }} did not upload a receipt with this expense" style="opacity: .55; cursor: default; pointer-events: none;">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-eye"/></svg>
            No Receipt
        </span>
    @endif

    @if($exp->physical_bill_file)
        <a href="{{ asset('storage/' . $exp->physical_bill_file) }}" target="_blank" @if($billPreview) data-preview="{{ $billPreview }}" data-preview-title="Physical bill · {{ $exp->expense_number ?? 'Expense #' . $exp->id }}" @endif class="btn btn-ghost btn-sm" title="View attached physical bill" style="color: var(--green); border-color: var(--green);">
            <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-paperclip"/></svg>
            View Bill
        </a>
    @endif

    @if(auth()->user()->can('attachPhysicalBill', $exp) && ! ($isTransferLocked ?? false))
        <form action="{{ route('finance.expenses.physical-bill', $exp) }}" method="POST" enctype="multipart/form-data" style="display: inline;">
            @csrf
            <label class="btn btn-ghost btn-sm" title="{{ $exp->physical_bill_file ? 'Replace the attached physical bill' : 'Attach physical bill (PDF or image)' }}" style="cursor: pointer;">
                <svg class="ic sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true"><use href="#i-upload"/></svg>
                {{ $exp->physical_bill_file ? 'Replace' : 'Attach Bill' }}
                <input type="file" name="physical_bill" accept=".pdf,.png,.jpg,.jpeg,.webp" hidden data-plain onchange="if (this.files.length) this.form.submit()">
            </label>
        </form>
    @endif
</div>

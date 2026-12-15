<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\WorkCompletionCertificate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PdfService
{
    /**
     * Generate quotation PDF according to branch format and output type.
     * $inline shows it in the browser (e.g. a preview popup) instead of downloading it.
     */
    public function generateQuotationPdf(Quotation $quotation, ?string $outputType = null, bool $inline = false): Response
    {
        $quotation->load(['lead.assignedEngineer', 'branch', 'preparedBy', 'lineItems']);
        $outputMode = $outputType ?? $quotation->output_type ?? 'tax';

        $pdf = $this->quotationPdf($quotation, $outputMode);
        $fileName = "Quotation_{$quotation->quote_number}_{$outputMode}.pdf";

        return $inline ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * The quotation as a rendered A4 PDF. Quotations with a type (Simple / Multiple Items / Section-Based) use the
     * company layout in quotations.pdf.standard, with "Page Continues..." on every page but the last; older
     * quotations saved before types existed keep their branch's format. Needs lead, branch and lineItems loaded
     * (or set, for the builder's preview of an unsaved quotation).
     */
    public function quotationPdf(Quotation $quotation, string $outputMode): \Barryvdh\DomPDF\PDF
    {
        $data = [
            'quote' => $quotation,
            'lead' => $quotation->lead,
            'branch' => $quotation->branch,
            'items' => $quotation->lineItems,
            'outputMode' => $outputMode,
        ];

        if (array_key_exists((string) $quotation->quote_type, Quotation::TYPES)) {
            $pdf = Pdf::loadView('quotations.pdf.standard', $data + ['quoteType' => $quotation->quote_type]);
            $pdf->setPaper('a4', 'portrait');
            $pdf->render();
            $pdf->getDomPDF()->getCanvas()->page_script(function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) {
                if ($pageNumber < $pageCount) {
                    $font = $fontMetrics->getFont('Helvetica', 'italic');
                    $canvas->text($canvas->get_width() - 125, $canvas->get_height() - 34, 'Page Continues...', $font, 8, [0.1, 0.1, 0.1]);
                }
            });

            return $pdf;
        }

        $view = 'quotations.pdf.'.($quotation->branch->quote_format ?? 'format_1');
        $pdf = Pdf::loadView(view()->exists($view) ? $view : 'quotations.pdf.format_1', $data);
        $pdf->setPaper('a4', 'portrait');

        return $pdf;
    }

    /**
     * Generate Vendor Purchase Order PDF.
     */
    public function generatePurchaseOrderPdf(PurchaseOrder $po): Response
    {
        $po->load(['project', 'branch', 'preparedBy', 'approvedBy', 'lineItems']);

        $pdf = Pdf::loadView('pdf.purchase_order', [
            'po' => $po,
            'project' => $po->project,
            'branch' => $po->branch,
            'items' => $po->lineItems,
        ]);

        $pdf->setPaper('a4', 'portrait');

        return $pdf->download("PO_{$po->po_number}.pdf");
    }

    /**
     * Generate Work Completion Certificate PDF.
     */
    public function generateWorkCompletionCertificatePdf(WorkCompletionCertificate $wcc): Response
    {
        $wcc->load(['project.branch', 'project.lead', 'project.quotation', 'engineer', 'photos']);

        return $this->workCompletionPdf($wcc)->download("Work_Completion_Report_{$wcc->certificate_number}.pdf");
    }

    /**
     * The same report shown inline, for viewing in the browser.
     */
    public function streamWorkCompletionCertificatePdf(WorkCompletionCertificate $wcc): Response
    {
        $wcc->load(['project.branch', 'project.lead', 'project.quotation', 'engineer', 'photos']);

        return $this->workCompletionPdf($wcc)->stream("Work_Completion_Report_{$wcc->certificate_number}.pdf");
    }

    /**
     * Render a Work Completion Report, saved or not; its project, engineer and photos relations must be set.
     */
    public function workCompletionPdf(WorkCompletionCertificate $wcc): \Barryvdh\DomPDF\PDF
    {
        $pdf = Pdf::loadView('pdf.work_completion_certificate', [
            'wcc' => $wcc,
            'project' => $wcc->project,
            'branch' => $wcc->project->branch,
            'engineer' => $wcc->engineer,
        ]);

        $pdf->setPaper('a4', 'portrait');

        // "Page X of Y" bottom-right on every page (dompdf can't count total pages from CSS).
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text(
            $canvas->get_width() - 92,
            $canvas->get_height() - 34,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('Helvetica'),
            8.5,
            [0.27, 0.27, 0.27]
        );

        return $pdf;
    }

    /**
     * Generate Official UAE FTA Compliant Tax Invoice PDF: downloaded, or shown in the browser when $inline.
     */
    public function generateTaxInvoicePdf(Invoice $invoice, bool $inline = false): Response
    {
        // loadMissing: the edit preview passes an unsaved invoice whose line items are already set
        $invoice->loadMissing(['project.branch', 'project.lead', 'project.quotation', 'quotation', 'lineItems', 'payments', 'createdBy']);

        $pdf = Pdf::loadView('pdf.tax_invoice', [
            'invoice' => $invoice,
            'project' => $invoice->project,
            'branch' => $invoice->branch,
            'items' => $invoice->lineItems,
            'payments' => $invoice->payments,
        ]);

        $pdf->setPaper('a4', 'portrait');

        // "Page N" bottom-right on every page (dompdf can't number pages from CSS).
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text(
            $canvas->get_width() - 66,
            $canvas->get_height() - 28,
            'Page {PAGE_NUM}',
            $dompdf->getFontMetrics()->getFont('Helvetica'),
            8.5,
            [0.47, 0.47, 0.47]
        );

        $fileName = "Tax_Invoice_{$invoice->invoice_number}.pdf";

        return $inline ? $pdf->stream($fileName) : $pdf->download($fileName);
    }
}

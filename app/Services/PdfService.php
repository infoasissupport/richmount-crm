<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\User;
use App\Models\WorkCompletionCertificate;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Dompdf\FontMetrics;
use Illuminate\Contracts\View\View;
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
        $quoteRef = $quotation->quote_number ?: 'DRAFT';
        $fileName = "Quotation_{$quoteRef}_{$outputMode}.pdf";

        return $inline ? $pdf->stream($fileName) : $pdf->download($fileName);
    }

    /**
     * The burgundy company address band (in place of pdf.partials.address-band), at the bottom of the last page only,
     * so a quotation has one footer; drawn rather than laid out, so when that page is full it squeezes into the bottom margin instead of being
     * pushed onto a page of its own.
     *
     * @param  Canvas  $canvas
     * @param  FontMetrics  $fontMetrics
     */
    protected function drawAddressBand($canvas, $fontMetrics, float $contentEnd): void
    {
        $side = 33.0;          // the page's 44px side margin, in points
        $pageHeight = $canvas->get_height();
        $height = 19.5;        // 26px, as in pdf.partials.address-band
        $size = 9.0;
        $top = $pageHeight - 10.0 - $height; // the bottom of the page
        if ($contentEnd + 4.0 > $top) {
            // the last page is (nearly) full: a slimmer band in the narrow bottom margin, just clear of the content
            $height = 13.0;
            $size = 7.5;
            $top = min(max($contentEnd + 2.0, $pageHeight - 15.0), $pageHeight - 1.0 - $height);
        }
        $radius = $height / 2;
        $width = $canvas->get_width() - 2 * $side;
        $burgundy = [155 / 255, 27 / 255, 58 / 255];

        // a pill: a rectangle with a filled half circle at each end
        $canvas->filled_rectangle($side + $radius, $top, $width - 2 * $radius, $height, $burgundy);
        $canvas->circle($side + $radius, $top + $radius, $radius, $burgundy, null, [], true);
        $canvas->circle($side + $width - $radius, $top + $radius, $radius, $burgundy, null, [], true);

        $text = 'Office No. 05, Al Wasl Building, Street 47, Ras Al Khor 2. Dubai UAE';
        $font = $fontMetrics->getFont('Helvetica');
        $x = $side + ($width - $fontMetrics->getTextWidth($text, $font, $size)) / 2;
        $y = $top + ($height - $fontMetrics->getFontHeight($font, $size)) / 2;
        $canvas->text($x, $y, $text, $font, $size, [1, 1, 1]);
    }

    /** A last page whose content ends above this point (in points from the top) is worth trying to avoid. */
    private const SHORT_LAST_PAGE = 260.0;

    /**
     * Renders quotations.pdf.standard (compact: tighter spacing) with the address band at the bottom of the
     * last page, drawn when the #pdf-end marker (the end of the content) is drawn, on that same page.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: \Barryvdh\DomPDF\PDF, 1: int, 2: float|null} the PDF, its page count and where the content of the last page ends
     */
    protected function renderStandardQuotation(array $data, bool $compact): array
    {
        $contentEnd = null;
        $pdf = Pdf::loadView('quotations.pdf.standard', $data + ['compact' => $compact]);
        $pdf->setPaper('a4', 'portrait');
        $pdf->getDomPDF()->setCallbacks([[
            'event' => 'end_frame',
            'f' => function ($frame, $canvas, $fontMetrics) use (&$contentEnd): void {
                $node = $frame->get_node();
                if ($node instanceof \DOMElement && $node->getAttribute('id') === 'pdf-end') {
                    $contentEnd = (float) $frame->get_position('y');
                    $this->drawAddressBand($canvas, $fontMetrics, $contentEnd);
                }
            },
        ]]);
        $pdf->render();

        return [$pdf, $pdf->getDomPDF()->getCanvas()->get_page_count(), $contentEnd];
    }

    /**
     * The quotation as a rendered A4 PDF. Quotations with a type (Simple / Multiple Items / Section-Based) use the
     * company layout in quotations.pdf.standard (tightened when that saves a nearly empty last page); older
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
            $data += ['quoteType' => $quotation->quote_type];
            [$pdf, $pages, $lastPageEnd] = $this->renderStandardQuotation($data, false);

            // only a little spilled onto the last page (e.g. the last rows of Point of Contact): lay it out again
            // with tighter spacing, and keep that version when it saves the page
            if ($pages > 1 && $lastPageEnd !== null && $lastPageEnd < self::SHORT_LAST_PAGE) {
                [$compactPdf, $compactPages] = $this->renderStandardQuotation($data, true);
                if ($compactPages < $pages) {
                    return $compactPdf;
                }
            }

            return $pdf;
        }

        $view = 'quotations.pdf.'.($quotation->branch->quote_format ?? 'format_1');
        $pdf = Pdf::loadView(view()->exists($view) ? $view : 'quotations.pdf.format_1', $data);
        $pdf->setPaper('a4', 'portrait');

        return $pdf;
    }

    /**
     * The quotation as a web page a phone can show in the builder's preview popup: same content as quotationPdf(),
     * laid out for a narrow screen. Needs the same relations loaded (or set).
     */
    public function quotationScreenView(Quotation $quotation, string $outputMode): View
    {
        if (! array_key_exists((string) $quotation->quote_type, Quotation::TYPES)) {
            return view('quotations.document', ['quote' => $quotation, 'mode' => $outputMode]);
        }

        return view('quotations.pdf.standard', [
            'quote' => $quotation,
            'lead' => $quotation->lead,
            'branch' => $quotation->branch,
            'items' => $quotation->lineItems,
            'outputMode' => $outputMode,
            'quoteType' => $quotation->quote_type,
            'onScreen' => true,
        ]);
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
     * The whole form is kept on one page: it is laid out tighter until it fits, with up to eight site photos on it.
     * More photos than fit follow on pages of their own.
     */
    public function workCompletionPdf(WorkCompletionCertificate $wcc): \Barryvdh\DomPDF\PDF
    {
        $photoCount = $wcc->photos->count();
        $photoRows = $wcc->photo_layout === 'before_after' ? count($wcc->photoPairs()) : (int) ceil($photoCount / 2);

        $layouts = $photoCount <= 8 ? [[0, true], [1, true], [2, true]] : [];
        if ($photoCount > 0) {
            array_push($layouts, [0, false], [1, false], [2, false]);
        }

        foreach ($layouts as [$density, $photosInline]) {
            $pdf = Pdf::loadView('pdf.work_completion_certificate', [
                'wcc' => $wcc,
                'project' => $wcc->project,
                'branch' => $wcc->project->branch,
                'engineer' => $wcc->engineer,
                'density' => $density,
                'photosInline' => $photosInline,
            ])->setPaper('a4', 'portrait');
            $pdf->render();

            $photoPages = $photosInline ? 0 : (int) ceil($photoRows / 3);
            if ($pdf->getDomPDF()->getCanvas()->get_page_count() <= 1 + $photoPages) {
                break;
            }
        }

        return $pdf;
    }

    /**
     * Generate a user's own report PDF (estimation users and project engineers) from a report built by ReportService.
     *
     * @param  array{title: string, filters: list<string>, summary: array<string, string>, tables: list<array{title: string, columns: list<array{label: string, type: string}>, rows: list<list<mixed>>}>}  $report
     */
    public function generateReportPdf(array $report, User $user, string $fileName): Response
    {
        $pdf = Pdf::loadView('pdf.report', ['report' => $report, 'user' => $user]);

        $pdf->setPaper('a4', 'landscape');

        return $pdf->download($fileName);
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

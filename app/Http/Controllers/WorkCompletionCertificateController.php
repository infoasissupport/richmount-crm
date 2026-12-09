<?php

namespace App\Http\Controllers;

use App\Http\Requests\Project\CompleteWorkRequest;
use App\Http\Requests\Project\PreviewWorkCompletionRequest;
use App\Models\Project;
use App\Models\WorkCompletionCertificate;
use App\Services\PdfService;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class WorkCompletionCertificateController extends Controller
{
    public function __construct(protected PdfService $pdfService, protected ProjectService $projectService) {}

    /**
     * Download Work Completion Certificate PDF.
     */
    public function downloadPdf(WorkCompletionCertificate $wcc): Response
    {
        $this->authorize('view', $wcc->project);

        return $this->pdfService->generateWorkCompletionCertificatePdf($wcc);
    }

    /**
     * Show the Work Completion Report PDF in the browser (opened in the preview popup) instead of downloading it.
     */
    public function viewPdf(WorkCompletionCertificate $wcc): Response
    {
        $this->authorize('view', $wcc->project);

        return $this->pdfService->streamWorkCompletionCertificatePdf($wcc);
    }

    /**
     * Show the report form as a PDF, as it is filled in now, without saving it.
     */
    public function preview(PreviewWorkCompletionRequest $request, Project $project): Response
    {
        $this->authorize('update', $project);

        $data = $request->validated();
        $existing = isset($data['wcc_id']) ? $project->workCompletionCertificates()->findOrFail($data['wcc_id']) : null;

        $wcc = $this->projectService->previewWorkCompletion($project, $data, $request->user(), $existing);

        return $this->pdfService->workCompletionPdf($wcc)->stream("Work_Completion_Report_{$wcc->certificate_number}.pdf");
    }

    /**
     * Edit an issued Work Completion Report. New photos and documents are added to the existing ones.
     */
    public function update(CompleteWorkRequest $request, WorkCompletionCertificate $wcc): RedirectResponse|JsonResponse
    {
        $project = $wcc->project;
        $this->authorize('update', $project);

        $data = $request->validated();
        $projectDocuments = $data['project_documents'] ?? [];
        unset($data['project_documents']);

        $this->projectService->updateWorkCompletion($wcc, $data, $request->user());

        foreach ($projectDocuments as $document) {
            $project->documents()->create([
                'file_name' => $document->getClientOriginalName(),
                'file_path' => $document->store('project_documents', 'public'),
                'file_size' => $document->getSize(),
                'file_type' => $document->getClientMimeType(),
                'kind' => 'completion',
                'uploaded_by_id' => $request->user()->id,
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Work completion report updated.']);
        }

        return redirect()->route('projects.show', $project)->with('toast_success', "Work Completion Report {$wcc->certificate_number} updated.");
    }
}

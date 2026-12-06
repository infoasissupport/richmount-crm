<?php

namespace App\Http\Controllers;

use App\Http\Requests\Quotation\StoreQuotationTemplateRequest;
use App\Models\QuotationTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Company-wide saved Terms & Conditions / Payment Terms for the quotation builder ("Templates" menus).
 */
class QuotationTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('quotes.view'), 403);

        $templates = QuotationTemplate::query()
            ->when(in_array($request->query('kind'), QuotationTemplate::KINDS, true), fn ($q) => $q->where('kind', $request->query('kind')))
            ->orderBy('name')
            ->get(['id', 'kind', 'name', 'body', 'created_by_id']);

        return response()->json(['templates' => $templates]);
    }

    /**
     * Save a template; saving again under the same name and kind replaces its text.
     */
    public function store(StoreQuotationTemplateRequest $request): JsonResponse
    {
        $data = $request->validated();

        $template = QuotationTemplate::updateOrCreate(
            ['kind' => $data['kind'], 'name' => trim($data['name'])],
            ['body' => trim($data['body']), 'created_by_id' => $request->user()->id],
        );

        return response()->json(['template' => $template], $template->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Delete a template: its author or anyone who can approve quotations.
     */
    public function destroy(Request $request, QuotationTemplate $template): JsonResponse
    {
        abort_unless($template->created_by_id === $request->user()->id || $request->user()->can('quotes.approve'), 403);

        $template->delete();

        return response()->json(['success' => true]);
    }
}

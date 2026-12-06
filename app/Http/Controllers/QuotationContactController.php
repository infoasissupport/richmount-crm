<?php

namespace App\Http\Controllers;

use App\Http\Requests\Quotation\StoreQuotationContactRequest;
use App\Models\QuotationContact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Company-wide saved "Point of Contact" details for the quotation builder.
 */
class QuotationContactController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('quotes.view'), 403);

        return response()->json([
            'contacts' => QuotationContact::orderBy('name')->get(['id', 'name', 'position', 'phone', 'created_by_id']),
        ]);
    }

    /**
     * Save a contact; saving again under the same name updates its position and phone.
     */
    public function store(StoreQuotationContactRequest $request): JsonResponse
    {
        $data = $request->validated();

        $contact = QuotationContact::updateOrCreate(
            ['name' => trim($data['name'])],
            ['position' => $data['position'] ?? null, 'phone' => $data['phone'] ?? null, 'created_by_id' => $request->user()->id],
        );

        return response()->json(['contact' => $contact], $contact->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Delete a saved contact: its author or anyone who can approve quotations.
     */
    public function destroy(Request $request, QuotationContact $contact): JsonResponse
    {
        abort_unless($contact->created_by_id === $request->user()->id || $request->user()->can('quotes.approve'), 403);

        $contact->delete();

        return response()->json(['success' => true]);
    }
}

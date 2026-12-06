<?php

namespace App\Http\Requests\Quotation;

use App\Models\Quotation;
use App\Models\QuotationLineItem;
use Illuminate\Validation\Rule;

/**
 * Validation shared by the builder's save (StoreQuotationRequest), autosave (AutosaveQuotationRequest)
 * and live PDF preview: quotation type, client / quote details, payment terms, point of contact
 * and the line item rows.
 */
class QuotationBuilderRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'quote_type' => ['nullable', Rule::in(array_keys(Quotation::TYPES))],
            'client_company' => ['nullable', 'string', 'max:150'],
            'client_address' => ['nullable', 'string', 'max:255'],
            'pr_number' => ['nullable', 'string', 'max:100'],
            'site_visited_by' => ['nullable', 'string', 'max:120'],
            'project_title' => ['nullable', 'string', 'max:255'],
            'payment_terms' => ['nullable', 'string', 'max:5000'],
            'poc_name' => ['nullable', 'string', 'max:120'],
            'poc_position' => ['nullable', 'string', 'max:120'],
            'poc_phone' => ['nullable', 'string', 'max:40'],
            'items' => ['nullable', 'array'],
            'items.*.type' => ['nullable', 'in:item,section,subdesc,note'],
            'items.*.pricing' => ['nullable', Rule::in(QuotationLineItem::PRICING)],
            'items.*.hide_pricing' => ['nullable', 'boolean'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            // a typed amount instead of qty × rate (kept only for approvers, see QuotationService::lineItemRows)
            'items.*.manual_amount' => ['nullable', 'boolean'],
            'items.*.amount' => ['nullable', 'numeric', 'min:0'],
            // paths returned by the line photo upload (checked again in QuotationService), with optional captions
            'items.*.photos' => ['nullable', 'array', 'max:3'],
            'items.*.photos.*' => ['string', 'max:255'],
            'items.*.photo_captions' => ['nullable', 'array', 'max:3'],
            'items.*.photo_captions.*' => ['nullable', 'string', 'max:150'],
        ];
    }
}

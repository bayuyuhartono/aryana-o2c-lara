<?php

namespace App\Domains\Invoice\Http\Requests;

use App\Domains\Invoice\Models\Invoice;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Types and limits only. Which delivery notes can be billed is decided by the actions. Quantities,
 * prices, totals, status and number are never read from the request.
 */
class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Invoice::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'document_date' => ['bail', 'required', 'date_format:Y-m-d'],
            'billing_address' => ['required', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'delivery_note_ids' => ['required', 'array', 'max:50'],
            'delivery_note_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'document_date' => __('document date'),
            'billing_address' => __('billing address'),
            'delivery_note_ids' => __('delivery notes'),
            'delivery_note_ids.*' => __('delivery note'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function invoiceData(): array
    {
        return $this->validated();
    }
}

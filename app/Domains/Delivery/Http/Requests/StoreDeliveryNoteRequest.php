<?php

namespace App\Domains\Delivery\Http\Requests;

use App\Domains\Delivery\Models\DeliveryNote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Types and limits only; the remaining-quantity and ownership rules live in the actions. Status,
 * number and invoice status are never read from the request.
 */
class StoreDeliveryNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', DeliveryNote::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'document_date' => ['bail', 'required', 'date_format:Y-m-d'],
            'shipping_address' => ['required', 'string', 'max:2000'],
            'vehicle_number' => ['nullable', 'string', 'max:50'],
            'driver_name' => ['nullable', 'string', 'max:100'],
            'recipient_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'max:100'],
            'items.*' => ['array'],
            'items.*.purchase_order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'document_date' => __('document date'),
            'shipping_address' => __('shipping address'),
            'vehicle_number' => __('vehicle number'),
            'driver_name' => __('driver name'),
            'recipient_name' => __('recipient name'),
            'items' => __('items'),
            'items.*.quantity' => __('quantity'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function noteData(): array
    {
        return $this->validated();
    }
}

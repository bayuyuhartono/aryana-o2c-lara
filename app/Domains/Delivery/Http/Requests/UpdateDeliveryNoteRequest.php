<?php

namespace App\Domains\Delivery\Http\Requests;

class UpdateDeliveryNoteRequest extends StoreDeliveryNoteRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('deliveryNote'));
    }
}

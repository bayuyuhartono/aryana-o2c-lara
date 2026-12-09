<?php

namespace App\Domains\Payment\Http\Requests;

class UpdatePaymentRequest extends StorePaymentRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('payment'));
    }
}

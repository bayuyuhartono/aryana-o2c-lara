<?php

namespace App\Domains\PurchaseOrder\Http\Requests;

class RevisePurchaseOrderRequest extends StorePurchaseOrderRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('purchaseOrder'));
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:2000'],
            ...$this->commonRules(),
        ];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'reason' => __('Reason')];
    }
}

<?php

namespace App\Domains\Customer\Http\Requests;

use App\Domains\Customer\Models\Customer;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class UpdateCustomerRequest extends StoreCustomerRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('customer'));
    }

    protected function uniqueCodeRule(): Unique
    {
        return Rule::unique(Customer::class, 'code')->ignore($this->route('customer'));
    }
}

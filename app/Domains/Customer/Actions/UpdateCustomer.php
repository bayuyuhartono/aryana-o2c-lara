<?php

namespace App\Domains\Customer\Actions;

use App\Domains\Customer\Models\Customer;
use App\Domains\Customer\Support\Npwp;
use App\Domains\Shared\Support\UniqueCode;
use Illuminate\Validation\ValidationException;

class UpdateCustomer
{
    /**
     * @param  array{code?: string, company_name?: string, npwp?: string|null, pic_name?: string, pic_phone?: string|null, pic_email?: string|null, shipping_address?: string, billing_address?: string, is_active?: bool}  $attributes
     *
     * @throws ValidationException when the code is taken by another customer or the NPWP is not 15/16 digits.
     */
    public function handle(Customer $customer, array $attributes): Customer
    {
        if (array_key_exists('code', $attributes)) {
            UniqueCode::ensure(Customer::class, $attributes['code'], $customer);
        }

        if (array_key_exists('npwp', $attributes)) {
            Npwp::ensureValid($attributes['npwp']);
        }

        $customer->update($attributes);

        return $customer;
    }
}

<?php

namespace App\Domains\Customer\Http\Requests;

use App\Domains\Customer\Models\Customer;
use App\Domains\Customer\Support\Npwp;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Customer::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30', $this->uniqueCodeRule()],
            'company_name' => ['required', 'string', 'max:255'],
            'npwp' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! preg_match('/^[\d.\-\s]+$/', $value) || ! in_array(strlen((string) Npwp::digits($value)), [15, 16], true)) {
                    $fail(__('The NPWP must contain 15 or 16 digits.'));
                }
            }],
            'pic_name' => ['required', 'string', 'max:255'],
            'pic_phone' => ['nullable', 'string', 'max:30'],
            'pic_email' => ['nullable', 'string', 'email', 'max:255'],
            'shipping_address' => ['required', 'string', 'max:2000'],
            'billing_address' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => __('code'),
            'company_name' => __('company name'),
            'pic_name' => __('PIC name'),
            'pic_phone' => __('PIC phone'),
            'pic_email' => __('PIC email'),
            'shipping_address' => __('shipping address'),
            'billing_address' => __('billing address'),
        ];
    }

    /**
     * Codes are stored in upper case. "Billing same as shipping" only exists in the UI.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => mb_strtoupper(trim($this->input('code')))]);
        }

        if ($this->boolean('billing_same_as_shipping')) {
            $this->merge(['billing_address' => $this->input('shipping_address')]);
        }
    }

    protected function uniqueCodeRule(): Unique
    {
        return Rule::unique(Customer::class, 'code');
    }
}

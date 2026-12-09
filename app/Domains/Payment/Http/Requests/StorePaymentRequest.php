<?php

namespace App\Domains\Payment\Http\Requests;

use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Models\Payment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Types and limits only; what may still be recorded is decided by the actions. Status, receipt
 * number and the verification fields are never read from the request.
 */
class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Payment::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'payment_date' => ['bail', 'required', 'date_format:Y-m-d'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999999'],
            'method' => ['required', 'string', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'payment_date' => __('payment date'),
            'amount' => __('amount'),
            'method' => __('payment method'),
            'reference' => __('reference'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function paymentData(): array
    {
        return $this->validated();
    }
}

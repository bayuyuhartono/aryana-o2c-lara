<?php

namespace Database\Factories\Payment;

use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A pending payment of 100,000 against an issued invoice. Verified and voided states only set the
 * status and number; they do NOT update the invoice's paid_amount. To test the real flow use the
 * actions.
 *
 * @extends Factory<Payment>
 */
#[UseModel(Payment::class)]
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory()->issued(),
            'payment_date' => today()->toDateString(),
            'amount' => 100_000,
            'method' => PaymentMethod::Transfer,
            'status' => PaymentStatus::Pending,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Payment $payment): void {
            $payment->customer_id ??= Invoice::query()->findOrFail($payment->invoice_id)->customer_id;
        });
    }

    public function verified(): static
    {
        return $this->state(fn (): array => [
            'status' => PaymentStatus::Verified,
            'receipt_number' => 'KW-ACM/2000/01/'.fake()->unique()->numerify('####'),
            'verified_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(['status' => PaymentStatus::Rejected, 'rejected_at' => now(), 'rejection_reason' => 'Test']);
    }

    public function voided(): static
    {
        return $this->verified()->state(['status' => PaymentStatus::Voided, 'voided_at' => now(), 'void_reason' => 'Test']);
    }
}

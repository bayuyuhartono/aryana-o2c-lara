<?php

namespace Database\Factories\Quotation;

use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Models\Quotation;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds a quotation with one line of 1,000,000. Non-draft states set number and status directly;
 * to test issuing behaviour use the actions.
 *
 * @extends Factory<Quotation>
 */
#[UseModel(Quotation::class)]
class QuotationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => QuotationStatus::Draft,
            'customer_id' => Customer::factory(),
            'document_date' => today()->toDateString(),
            'valid_until' => today()->addDays(30)->toDateString(),
            'apply_vat' => false,
            'apply_income_tax23' => false,
            'subtotal' => 1_000_000,
            'tax_base' => 1_000_000,
            'grand_total' => 1_000_000,
            'amount_due' => 1_000_000,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Quotation $quotation): void {
            $product = Product::factory()->create();

            $quotation->items()->create([
                'product_id' => $product->id,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'quantity' => 1,
                'unit_price' => 1_000_000,
                'line_subtotal' => 1_000_000,
                'position' => 1,
            ]);
        });
    }

    public function sent(): static
    {
        return $this->withStatus(QuotationStatus::Sent);
    }

    public function approved(): static
    {
        return $this->withStatus(QuotationStatus::Approved)->state(['approved_at' => now()]);
    }

    public function rejected(): static
    {
        return $this->withStatus(QuotationStatus::Rejected)->state(['rejected_at' => now()]);
    }

    public function expired(): static
    {
        return $this->withStatus(QuotationStatus::Expired)->state(['valid_until' => today()->subDay()->toDateString()]);
    }

    public function voided(): static
    {
        return $this->withStatus(QuotationStatus::Voided)->state(['voided_at' => now(), 'void_reason' => 'Test']);
    }

    private function withStatus(QuotationStatus $status): static
    {
        return $this->state(fn (): array => [
            'status' => $status,
            'number' => 'QT-ACM/2000/01/'.fake()->unique()->numerify('####'),
            'issued_at' => now(),
        ]);
    }
}

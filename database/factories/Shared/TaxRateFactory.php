<?php

namespace Database\Factories\Shared;

use App\Domains\Shared\Enums\TaxType;
use App\Domains\Shared\Models\TaxRate;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxRate>
 */
#[UseModel(TaxRate::class)]
class TaxRateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tax_type' => TaxType::Vat,
            'rate' => '11.00',
            'effective_from' => fake()->unique()->dateTimeBetween('-5 years', '-1 day')->format('Y-m-d'),
        ];
    }

    public function vat(string $rate = '11.00'): static
    {
        return $this->state(['tax_type' => TaxType::Vat, 'rate' => $rate]);
    }

    public function incomeTax23(string $rate = '2.00'): static
    {
        return $this->state(['tax_type' => TaxType::IncomeTax23, 'rate' => $rate]);
    }
}

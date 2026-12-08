<?php

namespace Database\Factories\Customer;

use App\Domains\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
#[UseModel(Customer::class)]
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $address = fake()->address();

        return [
            'code' => 'CUST-'.fake()->unique()->numerify('####'),
            'company_name' => 'PT '.fake()->company(),
            'npwp' => fake()->numerify('###############'),
            'pic_name' => fake()->name(),
            'pic_phone' => fake()->numerify('08##########'),
            'pic_email' => fake()->safeEmail(),
            'shipping_address' => $address,
            'billing_address' => $address,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

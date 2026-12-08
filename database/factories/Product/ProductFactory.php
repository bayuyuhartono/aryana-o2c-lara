<?php

namespace Database\Factories\Product;

use App\Domains\Material\Models\Material;
use App\Domains\Product\Models\Product;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
#[UseModel(Product::class)]
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'TRL-'.fake()->unique()->numerify('####'),
            'name' => 'Trolley '.fake()->word(),
            'specification' => fake()->sentence(),
            'standard_price' => fake()->numberBetween(1000, 5000) * 1000,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * Write BOM rows directly (without audit) for tests.
     *
     * @param  array<int, string>  $quantitiesByMaterialId  [material_id => quantity]
     */
    public function withBom(array $quantitiesByMaterialId = []): static
    {
        return $this->afterCreating(function (Product $product) use ($quantitiesByMaterialId): void {
            if ($quantitiesByMaterialId === []) {
                $quantitiesByMaterialId = Material::factory()->count(2)->create()
                    ->mapWithKeys(fn (Material $material): array => [$material->id => '1.5000'])
                    ->all();
            }

            foreach ($quantitiesByMaterialId as $materialId => $quantity) {
                $product->bomItems()->create(['material_id' => $materialId, 'quantity' => $quantity]);
            }
        });
    }
}

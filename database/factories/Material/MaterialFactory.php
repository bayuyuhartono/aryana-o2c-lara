<?php

namespace Database\Factories\Material;

use App\Domains\Material\Enums\MaterialUnit;
use App\Domains\Material\Models\Material;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Note: the factory writes latest_price directly without price history. To test history,
 * create the material through CreateMaterial.
 *
 * @extends Factory<Material>
 */
#[UseModel(Material::class)]
class MaterialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'MAT-'.fake()->unique()->numerify('####'),
            'name' => fake()->words(2, true),
            'unit' => fake()->randomElement(MaterialUnit::cases()),
            'stock' => null,
            'latest_price' => fake()->numberBetween(1, 500) * 1000,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

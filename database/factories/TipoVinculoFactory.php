<?php

namespace Database\Factories;

use App\Models\TipoVinculo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TipoVinculo>
 */
class TipoVinculoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->words(2, true),
            'orden' => fake()->numberBetween(1, 100),
            'activo' => true,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(['activo' => false]);
    }
}

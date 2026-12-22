<?php

namespace Database\Factories;

use App\Models\ReunaCarga;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReunaCarga>
 */
class ReunaCargaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tipo' => 'legajo',
            'cargable_id' => fake()->numberBetween(1, 100000),
            'cargado_en' => now(),
        ];
    }
}

<?php

namespace Database\Factories;

use App\Models\ZonaBarrio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ZonaBarrio>
 */
class ZonaBarrioFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Zona '.fake()->unique()->word(),
        ];
    }
}

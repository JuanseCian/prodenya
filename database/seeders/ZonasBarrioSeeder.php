<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ZonasBarrioSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Zonas de San Nicolás con ids fijos, los mismos que usa `barrios.zona_barrio_id`.
     * insertOrIgnore para poder correr el seeder de nuevo después de la migración.
     */
    public function run(): void
    {
        DB::table('zonas_barrio')->insertOrIgnore([
            ['id' => 1, 'nombre' => 'Norte', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'nombre' => 'Sur', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 3, 'nombre' => 'Oeste', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 4, 'nombre' => 'Centro', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 5, 'nombre' => 'Delegaciones', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}

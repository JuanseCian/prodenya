<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * El orden importa por las claves foráneas:
     *  roles -> users (users.rol_id)
     *  provincias -> localidades -> barrios
     *  zonas_barrio -> barrios (barrios.zona_barrio_id)
     */
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,
            UserSeeder::class,
            ProvinciasSeeder::class,
            LocalidadesSeeder::class,
            ZonasBarrioSeeder::class,
            BarriosSeeder::class,
            BarriosCoordenadasSeeder::class,
            TiposDocumentoSeeder::class,
            ProblematicaSeeder::class,
            SubProblematicaSeeder::class,
            TiposIntervencionSeeder::class,
            EscuelaSeeder::class,
        ]);
    }
}

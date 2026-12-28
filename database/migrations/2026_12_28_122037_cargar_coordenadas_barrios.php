<?php

use Database\Seeders\BarriosCoordenadasSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Carga el punto central de cada barrio para el mapa de estadísticas. Así el despliegue
 * con `migrate --path` deja los datos listos sin correr seeders en el servidor.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new BarriosCoordenadasSeeder)->run();
    }

    public function down(): void
    {
        DB::table('barrios')
            ->whereIn('id', array_keys(BarriosCoordenadasSeeder::COORDENADAS))
            ->where('geocodificacion_precision', 'centro_barrio_osm')
            ->update([
                'latitud' => null,
                'longitud' => null,
                'geocodificacion_precision' => null,
                'geocodificado_en' => null,
            ]);
    }
};

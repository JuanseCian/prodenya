<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Suma la problemática «Lazos comunitarios» al catálogo, para cargarla en los legajos
 * y verla en el detalle de Estadísticas. Se puede correr más de una vez: si ya existe
 * una problemática con ese nombre, no hace nada.
 */
return new class extends Migration
{
    private const NOMBRE = 'Lazos comunitarios';

    /** Id que usa ProblematicaSeeder; se respeta si está libre para que una base nueva quede igual. */
    private const ID_PREFERIDO = 17;

    public function up(): void
    {
        if (DB::table('problematicas')->where('nombre', self::NOMBRE)->exists()) {
            return;
        }

        $fila = [
            'nombre' => self::NOMBRE,
            'created_at' => now(),
            'updated_at' => null,
            'updated_by' => null,
            'deleted_by' => null,
            'deleted_at' => null,
        ];

        if (! DB::table('problematicas')->where('id', self::ID_PREFERIDO)->exists()) {
            $fila['id'] = self::ID_PREFERIDO;
        }

        DB::table('problematicas')->insert($fila);
    }

    public function down(): void
    {
        $id = DB::table('problematicas')->where('nombre', self::NOMBRE)->value('id');

        if ($id === null || DB::table('legajo_problematica')->where('problematica_id', $id)->exists()) {
            return;
        }

        DB::table('sub_problematicas')->where('problematica_id', $id)->delete();
        DB::table('problematicas')->where('id', $id)->delete();
    }
};

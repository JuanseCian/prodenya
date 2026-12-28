<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de vínculos del compareciente con el niño/a en las actas. Con una lista cerrada
 * las estadísticas cuentan vínculos exactos; solo "Otro" admite texto libre en el acta.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private const VINCULOS = [
        'Padre', 'Madre', 'Padrastro', 'Madrastra', 'Tío', 'Tía',
        'Abuela materna', 'Abuelo materno', 'Abuela paterna', 'Abuelo paterno',
        'Hermano', 'Hermana', 'Cuñado', 'Cuñada', 'Sobrino', 'Sobrina', 'Otro',
    ];

    public function up(): void
    {
        Schema::create('tipos_vinculo', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        DB::table('tipos_vinculo')->insert(array_map(
            fn (string $nombre, int $indice): array => [
                'nombre' => $nombre,
                'orden' => $indice + 1,
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            self::VINCULOS,
            array_keys(self::VINCULOS),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('tipos_vinculo');
    }
};

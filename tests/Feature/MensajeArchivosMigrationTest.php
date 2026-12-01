<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function migracionMensajeArchivos(): object
{
    return require database_path('migrations/2026_11_27_134552_create_mensaje_archivos_table.php');
}

function crearTablaMensajeArchivosManual(): void
{
    Schema::dropIfExists('mensaje_archivos');
    Schema::create('mensaje_archivos', function (Blueprint $table) {
        $table->id();
        $table->unsignedBigInteger('mensaje_id');
        $table->string('nombre_archivo');
    });
}

test('the migration recreates an empty mensaje_archivos table created by hand', function () {
    crearTablaMensajeArchivosManual();

    migracionMensajeArchivos()->up();

    expect(Schema::hasColumns('mensaje_archivos', ['ruta_archivo', 'mime_type', 'tamanio_bytes', 'created_at']))->toBeTrue();
});

test('the migration keeps existing rows and adds the missing columns', function () {
    crearTablaMensajeArchivosManual();
    DB::table('mensaje_archivos')->insert(['mensaje_id' => 1, 'nombre_archivo' => 'acta.pdf']);

    migracionMensajeArchivos()->up();

    expect(Schema::hasColumns('mensaje_archivos', ['ruta_archivo', 'mime_type', 'tamanio_bytes', 'created_at']))->toBeTrue()
        ->and(DB::table('mensaje_archivos')->value('nombre_archivo'))->toBe('acta.pdf');
});

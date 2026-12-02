<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * En algunos servidores la tabla se creó a mano con otra estructura (sin
     * `ruta_archivo`) y sin registrar esta migración, lo que frenaba todo
     * `migrate`. Si existe vacía se recrea; si ya tiene filas, sólo se le
     * agregan las columnas que faltan para no perder datos.
     */
    public function up(): void
    {
        if (Schema::hasTable('mensaje_archivos')) {
            if (DB::table('mensaje_archivos')->exists()) {
                $this->completarColumnasFaltantes();

                return;
            }

            Schema::drop('mensaje_archivos');
        }

        Schema::create('mensaje_archivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mensaje_id')->constrained('mensajes')->cascadeOnDelete();
            $table->string('nombre_archivo', 255);
            $table->string('ruta_archivo', 500);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('tamanio_bytes')->default(0);
            $table->timestamps();

            $table->index('mensaje_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mensaje_archivos');
    }

    private function completarColumnasFaltantes(): void
    {
        $columnas = [
            'nombre_archivo' => fn (Blueprint $table) => $table->string('nombre_archivo', 255)->default(''),
            'ruta_archivo' => fn (Blueprint $table) => $table->string('ruta_archivo', 500)->default(''),
            'mime_type' => fn (Blueprint $table) => $table->string('mime_type', 120)->default(''),
            'tamanio_bytes' => fn (Blueprint $table) => $table->unsignedBigInteger('tamanio_bytes')->default(0),
            'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
            'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
        ];

        foreach ($columnas as $nombre => $definir) {
            if (! Schema::hasColumn('mensaje_archivos', $nombre)) {
                Schema::table('mensaje_archivos', $definir);
            }
        }
    }
};

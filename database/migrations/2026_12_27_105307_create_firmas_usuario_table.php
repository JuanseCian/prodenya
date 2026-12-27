<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Firmas electrónicas guardadas de cada usuario (hasta 2, dibujadas o subidas como foto).
 * Las imágenes viven en el disco privado, carpeta "firmas". Copia acá la firma única que
 * hubiera en users.firma_path; esas columnas quedan sin uso y no se borran.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('firmas_usuario')) {
            Schema::create('firmas_usuario', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('path');
                $table->string('origen', 10);
                $table->timestamp('creado_en')->nullable();

                $table->index('user_id');
            });
        }

        if (! Schema::hasColumn('users', 'firma_path')) {
            return;
        }

        DB::table('users')
            ->whereNotNull('firma_path')
            ->whereNotIn('id', DB::table('firmas_usuario')->select('user_id'))
            ->orderBy('id')
            ->get(['id', 'firma_path', 'firma_actualizada_en'])
            ->each(fn (object $usuario) => DB::table('firmas_usuario')->insert([
                'user_id' => $usuario->id,
                'path' => $usuario->firma_path,
                'origen' => 'imagen',
                'creado_en' => $usuario->firma_actualizada_en ?? now(),
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('firmas_usuario');
    }
};

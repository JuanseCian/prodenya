<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motivo de rechazo de una derivación elegido de una lista y su valoración
 * (válido, no válido o pendiente de revisión por coordinación).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('derivaciones_caso', function (Blueprint $table): void {
            if (! Schema::hasColumn('derivaciones_caso', 'motivo_rechazo_codigo')) {
                $table->string('motivo_rechazo_codigo', 40)->nullable()->after('motivo_rechazo');
            }

            if (! Schema::hasColumn('derivaciones_caso', 'rechazo_valoracion')) {
                $table->string('rechazo_valoracion', 20)->nullable()->after('motivo_rechazo_codigo');
            }

            if (! Schema::hasColumn('derivaciones_caso', 'rechazo_revisado_por')) {
                $table->foreignId('rechazo_revisado_por')->nullable()->after('rechazo_valoracion')
                    ->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('derivaciones_caso', 'rechazo_revisado_en')) {
                $table->timestamp('rechazo_revisado_en')->nullable()->after('rechazo_revisado_por');
            }
        });
    }

    public function down(): void
    {
        Schema::table('derivaciones_caso', function (Blueprint $table): void {
            if (Schema::hasColumn('derivaciones_caso', 'rechazo_revisado_por')) {
                $table->dropConstrainedForeignId('rechazo_revisado_por');
            }

            foreach (['rechazo_revisado_en', 'rechazo_valoracion', 'motivo_rechazo_codigo'] as $columna) {
                if (Schema::hasColumn('derivaciones_caso', $columna)) {
                    $table->dropColumn($columna);
                }
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada legajo tiene una sola problemática vigente (con su subproblemática) y
 * cada cambio de problemática queda registrado con fecha, motivo y usuario.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('legajo_problematica_cambios')) {
            Schema::create('legajo_problematica_cambios', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('legajo_id');
                $table->unsignedInteger('problematica_anterior_id')->nullable();
                $table->unsignedInteger('sub_problematica_anterior_id')->nullable();
                $table->string('detalle_anterior', 255)->nullable();
                $table->unsignedInteger('problematica_nueva_id');
                $table->unsignedInteger('sub_problematica_nueva_id')->nullable();
                $table->string('detalle_nuevo', 255)->nullable();
                $table->date('fecha_cambio');
                $table->text('motivo');
                $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->foreign('legajo_id')->references('id')->on('legajos')->cascadeOnDelete();
                $table->foreign('problematica_anterior_id')->references('id')->on('problematicas')->nullOnDelete();
                $table->foreign('sub_problematica_anterior_id')->references('id')->on('sub_problematicas')->nullOnDelete();
                $table->foreign('problematica_nueva_id')->references('id')->on('problematicas')->restrictOnDelete();
                $table->foreign('sub_problematica_nueva_id')->references('id')->on('sub_problematicas')->nullOnDelete();
                $table->index(['legajo_id', 'fecha_cambio']);
            });
        }

        if (! Schema::hasColumn('legajo_problematica', 'sub_problematica_id')) {
            Schema::table('legajo_problematica', function (Blueprint $table) {
                $table->unsignedInteger('sub_problematica_id')->nullable()->after('problematica_id');
                $table->foreign('sub_problematica_id')->references('id')->on('sub_problematicas')->nullOnDelete();
            });
        }

        $this->dejarUnaProblematicaPorLegajo();

        Schema::table('legajo_problematica', function (Blueprint $table) {
            $table->unique('legajo_id', 'legajo_problematica_vigente_unique');
        });
    }

    /**
     * Si algún legajo tiene más de una problemática, queda vigente la de menor id y
     * las demás pasan al historial como problemáticas anteriores (no se pierde nada).
     */
    private function dejarUnaProblematicaPorLegajo(): void
    {
        $repetidos = DB::table('legajo_problematica')
            ->select('legajo_id')
            ->groupBy('legajo_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('legajo_id');

        foreach ($repetidos as $legajoId) {
            $filas = DB::table('legajo_problematica')->where('legajo_id', $legajoId)->orderBy('problematica_id')->get();
            $vigente = $filas->first();

            foreach ($filas->skip(1) as $anterior) {
                DB::table('legajo_problematica_cambios')->insert([
                    'legajo_id' => $legajoId,
                    'problematica_anterior_id' => $anterior->problematica_id,
                    'detalle_anterior' => $anterior->detalle,
                    'problematica_nueva_id' => $vigente->problematica_id,
                    'detalle_nuevo' => $vigente->detalle,
                    'fecha_cambio' => now()->toDateString(),
                    'motivo' => 'Unificación: el legajo pasa a tener una sola problemática vigente.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('legajo_problematica')
                    ->where('legajo_id', $legajoId)
                    ->where('problematica_id', $anterior->problematica_id)
                    ->delete();
            }
        }
    }

    public function down(): void
    {
        Schema::table('legajo_problematica', function (Blueprint $table) {
            $table->dropUnique('legajo_problematica_vigente_unique');
            $table->dropForeign(['sub_problematica_id']);
            $table->dropColumn('sub_problematica_id');
        });

        Schema::dropIfExists('legajo_problematica_cambios');
    }
};

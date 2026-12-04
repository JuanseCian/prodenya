<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Los avisos se publican en la agenda general en la fecha elegida.
     * Los avisos existentes toman su fecha de publicación y los activos se agregan a la agenda.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('avisos', 'fecha_agenda')) {
            Schema::table('avisos', function (Blueprint $table) {
                $table->dateTime('fecha_agenda')->nullable()->after('url');
            });
        }

        if (! Schema::hasColumn('agenda_eventos', 'aviso_id')) {
            Schema::table('agenda_eventos', function (Blueprint $table) {
                $table->foreignId('aviso_id')->nullable()->unique()->after('creado_por')->constrained('avisos')->cascadeOnDelete();
            });
        }

        DB::table('avisos')->whereNull('fecha_agenda')->update(['fecha_agenda' => DB::raw('created_at')]);

        DB::table('avisos')
            ->where('activo', true)
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('agenda_eventos')->whereColumn('agenda_eventos.aviso_id', 'avisos.id'))
            ->orderBy('id')
            ->get()
            ->each(fn (object $aviso) => DB::table('agenda_eventos')->insert([
                'titulo' => $aviso->titulo,
                'tipo' => 'aviso',
                'visibilidad' => 'general',
                'fecha_inicio' => $aviso->fecha_agenda ?? $aviso->created_at,
                'enlace' => $aviso->url,
                'notas' => $aviso->mensaje,
                'estado' => 'programado',
                'creado_por' => $aviso->creado_por,
                'aviso_id' => $aviso->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('agenda_eventos')->whereNotNull('aviso_id')->delete();

        Schema::table('agenda_eventos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('aviso_id');
        });

        Schema::table('avisos', function (Blueprint $table) {
            $table->dropColumn('fecha_agenda');
        });
    }
};

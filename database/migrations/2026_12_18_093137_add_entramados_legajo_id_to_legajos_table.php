<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vínculo guardado con el legajo de Entramados (responsabilidad penal juvenil).
     * Se completa solo al encontrarlo por DNI, o a mano con su número de legajo.
     */
    public function up(): void
    {
        Schema::table('legajos', function (Blueprint $table) {
            $table->unsignedBigInteger('entramados_legajo_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('legajos', function (Blueprint $table) {
            $table->dropIndex(['entramados_legajo_id']);
            $table->dropColumn('entramados_legajo_id');
        });
    }
};

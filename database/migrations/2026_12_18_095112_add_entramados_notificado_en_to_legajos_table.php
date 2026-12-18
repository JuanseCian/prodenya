<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuándo se le informó a Entramados el vínculo con este legajo. Si quedó vacío
     * (Entramados no respondió), se reintenta en la próxima consulta.
     */
    public function up(): void
    {
        Schema::table('legajos', function (Blueprint $table) {
            $table->timestamp('entramados_notificado_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('legajos', function (Blueprint $table) {
            $table->dropColumn('entramados_notificado_en');
        });
    }
};

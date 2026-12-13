<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Niñas y niños que todavía no tienen DNI (recién nacidos, en trámite, documento extranjero):
     * se registra el motivo para poder completarlo después.
     */
    public function up(): void
    {
        Schema::table('personas', function (Blueprint $table) {
            $table->string('motivo_sin_dni', 40)->nullable()->after('dni');
        });
    }

    public function down(): void
    {
        Schema::table('personas', function (Blueprint $table) {
            $table->dropColumn('motivo_sin_dni');
        });
    }
};

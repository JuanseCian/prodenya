<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legajos', function (Blueprint $table) {
            $table->text('motivo_cierre')->nullable()->after('fecha_cierre');
            $table->foreignId('cerrado_por')->nullable()->after('motivo_cierre')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('legajos', function (Blueprint $table) {
            $table->dropForeign(['cerrado_por']);
            $table->dropColumn(['motivo_cierre', 'cerrado_por']);
        });
    }
};

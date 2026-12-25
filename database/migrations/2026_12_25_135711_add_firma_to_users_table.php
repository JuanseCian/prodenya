<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Firma electrónica guardada de cada usuario (imagen PNG en el disco privado, carpeta "firmas").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('firma_path')->nullable()->after('avatar_path');
            $table->timestamp('firma_actualizada_en')->nullable()->after('firma_path');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['firma_path', 'firma_actualizada_en']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de lo que ya se cargó en REUNA (el registro provincial de niñez), para que
 * administración vea qué queda pendiente. Solo agrega una tabla nueva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reuna_cargas')) {
            return;
        }

        Schema::create('reuna_cargas', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 30);
            $table->unsignedBigInteger('cargable_id');
            $table->unsignedInteger('legajo_id');
            $table->foreignId('cargado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cargado_en');

            $table->unique(['tipo', 'cargable_id']);
            $table->foreign('legajo_id')->references('id')->on('legajos')->cascadeOnDelete();
            $table->index(['legajo_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reuna_cargas');
    }
};

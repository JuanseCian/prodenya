<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('acta_legajos', function (Blueprint $table) {
            $table->id();
            // El acta rápida que ya tenía su primer legajo y se vincula a otro más.
            $table->unsignedInteger('acta_id');
            $table->unsignedInteger('legajo_id');
            // Intervención asentada en ese legajo (null en las actas de AUH, que no generan intervención).
            $table->unsignedInteger('intervencion_id')->nullable();
            // Copia del Word generada para este legajo, con su propio número de legajo (null en las de AUH).
            $table->unsignedInteger('acta_copia_id')->nullable();
            $table->foreignId('vinculado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('vinculado_en')->nullable();

            $table->foreign('acta_id')->references('id')->on('actas')->cascadeOnDelete();
            $table->foreign('legajo_id')->references('id')->on('legajos')->cascadeOnDelete();
            $table->foreign('intervencion_id')->references('id')->on('intervenciones')->nullOnDelete();
            $table->foreign('acta_copia_id')->references('id')->on('actas')->nullOnDelete();
            $table->unique(['acta_id', 'legajo_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('acta_legajos');
    }
};

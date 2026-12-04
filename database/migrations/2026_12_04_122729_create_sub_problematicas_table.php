<?php

use Database\Seeders\SubProblematicaSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Subproblemáticas de Entramados vinculadas a las problemáticas existentes.
     * Se cargan en la misma migración para que producción las reciba con `migrate`.
     */
    public function up(): void
    {
        if (! Schema::hasTable('sub_problematicas')) {
            Schema::create('sub_problematicas', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('problematica_id');
                $table->string('nombre', 255);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('deleted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('problematica_id')->references('id')->on('problematicas')->cascadeOnUpdate()->restrictOnDelete();
                $table->index('problematica_id');
            });
        }

        (new SubProblematicaSeeder)->run();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sub_problematicas');
    }
};

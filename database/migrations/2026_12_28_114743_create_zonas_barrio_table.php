<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de zonas de San Nicolás a las que pertenece cada barrio. La columna
 * `barrios.zona_barrio_id` ya existía con los ids 1 a 5, pero sin tabla que la nombre.
 */
return new class extends Migration
{
    /** @var array<int, string> */
    private const ZONAS = [
        1 => 'Norte',
        2 => 'Sur',
        3 => 'Oeste',
        4 => 'Centro',
        5 => 'Delegaciones',
    ];

    public function up(): void
    {
        Schema::create('zonas_barrio', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60)->unique();
            $table->timestamps();
        });

        DB::table('zonas_barrio')->insertOrIgnore(array_map(
            fn (int $id, string $nombre): array => [
                'id' => $id,
                'nombre' => $nombre,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            array_keys(self::ZONAS),
            self::ZONAS,
        ));

        DB::table('barrios')
            ->whereNotNull('zona_barrio_id')
            ->whereNotIn('zona_barrio_id', array_keys(self::ZONAS))
            ->update(['zona_barrio_id' => null]);

        $this->sinVistaEnSqlite(fn () => Schema::table('barrios', function (Blueprint $table) {
            $table->foreign('zona_barrio_id')->references('id')->on('zonas_barrio')->nullOnDelete();
        }));
    }

    public function down(): void
    {
        $this->sinVistaEnSqlite(fn () => Schema::table('barrios', function (Blueprint $table) {
            $table->dropForeign(['zona_barrio_id']);
        }));

        Schema::dropIfExists('zonas_barrio');
    }

    /**
     * SQLite reconstruye la tabla al cambiar una clave foránea, lo que rompe
     * `vista_personas_completa`: se quita y se recrea igual que estaba.
     */
    private function sinVistaEnSqlite(callable $cambio): void
    {
        $vista = DB::getDriverName() === 'sqlite'
            ? DB::scalar("SELECT sql FROM sqlite_master WHERE type = 'view' AND name = 'vista_personas_completa'")
            : null;

        if ($vista) {
            DB::statement('DROP VIEW vista_personas_completa');
        }

        $cambio();

        if ($vista) {
            DB::statement($vista);
        }
    }
};

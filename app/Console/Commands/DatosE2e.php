<?php

namespace App\Console\Commands;

use App\Models\Legajo;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Datos ficticios para las pruebas E2E de legajos contra el entorno local.
 *
 * Crea usuarios @e2e.prodenya.test y un legajo con DNI 99…; con --limpiar borra solo eso y
 * todo lo que cuelga de ellos, siguiendo las claves foráneas reales de la base. Se niega a
 * correr fuera de un entorno local o contra una base que no esté en esta máquina.
 */
#[Signature('qa:datos-e2e {--limpiar : Borra los datos E2E en lugar de crearlos}')]
#[Description('Crea o borra los datos ficticios de las pruebas E2E de legajos (solo entorno local)')]
class DatosE2e extends Command
{
    public const DOMINIO = 'e2e.prodenya.test';

    public const PREFIJO_DNI = '99';

    /** @var array<string, string> */
    private const ROLES = [
        'admin' => 'admin',
        'profesional' => 'profesional',
        'profesional2' => 'profesional',
        'administrativo' => 'administrativo',
    ];

    /** @var array<string, array<int, int|string>> */
    private array $borrados = [];

    public function handle(): int
    {
        if (! $this->entornoSeguro()) {
            $this->components->error('qa:datos-e2e solo corre en un entorno local y contra una base de esta máquina.');

            return self::FAILURE;
        }

        if ($this->option('limpiar')) {
            $cantidad = $this->limpiar();
            $this->components->info("Datos E2E borrados ({$cantidad} filas).");

            return self::SUCCESS;
        }

        $this->limpiar();
        $this->line((string) json_encode($this->crear(), JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }

    private function entornoSeguro(): bool
    {
        $host = (string) config('database.connections.'.config('database.default').'.host');

        return app()->environment('local', 'testing')
            && ! app()->isProduction()
            && in_array($host, ['127.0.0.1', 'localhost', '::1', ''], true);
    }

    /**
     * @return array{password: string, usuarios: array<string, array{id: int, email: string, nombre: string}>, legajo: array{id: int, numero: string}}
     */
    private function crear(): array
    {
        $password = Str::password(20, symbols: false);
        $usuarios = [];

        foreach (self::ROLES as $clave => $rol) {
            $usuario = User::factory()->create([
                'name' => 'E2E '.Str::headline($clave),
                'email' => "{$clave}@".self::DOMINIO,
                'password' => $password,
                'rol_id' => DB::table('roles')->where('nombre', $rol)->value('id'),
                'activo' => true,
            ]);
            $usuarios[$clave] = ['id' => $usuario->id, 'email' => $usuario->email, 'nombre' => $usuario->name];
        }

        $persona = Persona::create([
            'nombre' => 'Prueba',
            'apellido' => 'E2E',
            'dni' => self::PREFIJO_DNI.'000001',
            'fecha_nacimiento' => now()->subYears(12)->toDateString(),
            'genero' => 'X',
            'localidad_id' => DB::table('localidades')->orderBy('id')->value('id'),
            'activo' => true,
        ]);
        $legajo = Legajo::create([
            'persona_id' => $persona->id,
            'numero_legajo' => 'E2E-'.Str::upper(Str::random(6)),
            'fecha_apertura' => today(),
            'nivel_riesgo' => 'Bajo',
            'origen_derivacion' => 'Prueba E2E',
            'estado' => Legajo::ESTADO_ABIERTO,
            'profesional_id' => $usuarios['profesional']['id'],
            'creado_por' => $usuarios['admin']['id'],
        ]);

        return [
            'password' => $password,
            'usuarios' => $usuarios,
            'legajo' => ['id' => $legajo->id, 'numero' => $legajo->numero_legajo],
        ];
    }

    private function limpiar(): int
    {
        $this->borrados = [];
        $usuarios = User::query()->where('email', 'like', '%@'.self::DOMINIO)->pluck('id')->all();
        $personas = Persona::query()->where('dni', 'like', self::PREFIJO_DNI.'%')->pluck('id')->all();
        $legajos = Legajo::query()
            ->whereIn('persona_id', $personas)
            ->orWhereIn('creado_por', $usuarios)
            ->pluck('id')
            ->all();
        $referencias = $this->referenciasEntrantes();

        DB::transaction(function () use ($legajos, $personas, $usuarios, $referencias): void {
            $this->borrar('legajos', $legajos, $referencias);
            $this->borrar('personas', $personas, $referencias);
            $this->borrar('users', $usuarios, $referencias);
            $this->borrarPolimorficos();
        });

        return array_sum(array_map('count', $this->borrados));
    }

    /**
     * Borra las filas y, antes, todo lo que las referencia (en cascada, aunque la FK sea restrict o set null).
     *
     * @param  array<int, int|string>  $ids
     * @param  array<string, list<array{tabla: string, columna: string}>>  $referencias
     */
    private function borrar(string $tabla, array $ids, array $referencias): void
    {
        $ids = array_values(array_diff($ids, $this->borrados[$tabla] ?? []));

        if ($ids === []) {
            return;
        }

        $this->borrados[$tabla] = [...($this->borrados[$tabla] ?? []), ...$ids];

        foreach ($referencias[$tabla] ?? [] as $referencia) {
            $consulta = DB::table($referencia['tabla'])->whereIn($referencia['columna'], $ids);

            if (Schema::hasColumn($referencia['tabla'], 'id')) {
                $this->borrar($referencia['tabla'], (clone $consulta)->pluck('id')->all(), $referencias);
            }

            $consulta->delete();
        }

        DB::table($tabla)->whereIn('id', $ids)->delete();
    }

    /**
     * Auditoría, notificaciones y puntaje apuntan a sus modelos por tipo e id, sin clave foránea.
     */
    private function borrarPolimorficos(): void
    {
        $columnas = [
            'auditoria_eventos' => 'auditable',
            'notifications' => 'notifiable',
            'puntaje_movimientos' => 'origen',
        ];

        foreach ($this->modelosPorTabla() as $tabla => $clases) {
            $ids = $this->borrados[$tabla] ?? [];

            if ($ids === []) {
                continue;
            }

            foreach ($columnas as $tablaPolimorfica => $prefijo) {
                if (! Schema::hasTable($tablaPolimorfica)) {
                    continue;
                }

                DB::table($tablaPolimorfica)
                    ->whereIn("{$prefijo}_type", $clases)
                    ->whereIn("{$prefijo}_id", $ids)
                    ->delete();
            }
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private function modelosPorTabla(): array
    {
        $mapa = [];

        foreach (glob(app_path('Models/*.php')) ?: [] as $archivo) {
            $clase = 'App\\Models\\'.basename($archivo, '.php');

            if (! is_subclass_of($clase, Model::class)) {
                continue;
            }

            $modelo = new $clase;
            $mapa[$modelo->getTable()][] = $clase;
            $mapa[$modelo->getTable()][] = $modelo->getMorphClass();
        }

        return array_map(fn (array $clases): array => array_values(array_unique($clases)), $mapa);
    }

    /**
     * Para cada tabla, las columnas de otras tablas que la referencian con una clave foránea.
     *
     * @return array<string, list<array{tabla: string, columna: string}>>
     */
    private function referenciasEntrantes(): array
    {
        $referencias = [];

        // En MySQL el listado sin esquema incluye otras bases del servidor: se limita a la propia.
        $esquema = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            ? DB::connection()->getDatabaseName()
            : null;

        foreach (Schema::getTableListing($esquema, false) as $tabla) {
            foreach (Schema::getForeignKeys($tabla) as $clave) {
                if (count($clave['columns']) !== 1) {
                    continue;
                }

                $referencias[$clave['foreign_table']][] = ['tabla' => $tabla, 'columna' => $clave['columns'][0]];
            }
        }

        return $referencias;
    }
}

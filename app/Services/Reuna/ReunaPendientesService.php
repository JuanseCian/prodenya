<?php

namespace App\Services\Reuna;

use App\Models\Auh;
use App\Models\Legajo;
use App\Models\MedidaAbrigo;
use App\Models\ReunaCarga;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Bandeja de lo que falta cargar en REUNA: todo lo creado desde la fecha de corte
 * (services.reuna.pendientes_desde) que todavía no tiene la marca "Cargado en REUNA".
 */
class ReunaPendientesService
{
    private const FECHA_CORTE_POR_DEFECTO = '2026-12-22';

    private const POR_PAGINA = 50;

    public function __construct(private readonly ReunaDocumentosService $documentos) {}

    public function fechaCorte(): CarbonInterface
    {
        $configurada = config('services.reuna.pendientes_desde');

        return Carbon::parse(filled($configurada) ? (string) $configurada : self::FECHA_CORTE_POR_DEFECTO)->startOfDay();
    }

    /**
     * @param  array{estado?: string, tipo?: string|null, buscar?: string|null, desde?: string|null, hasta?: string|null}  $filtros
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function listar(User $usuario, array $filtros): LengthAwarePaginator
    {
        $cargados = ($filtros['estado'] ?? 'pendientes') === 'cargados';

        return $this->consulta($usuario, $cargados, $filtros)
            ->orderByDesc('p.fecha')
            ->orderByDesc('p.id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString()
            ->through(fn (object $fila) => $this->presentar($fila));
    }

    /**
     * Cantidad de pendientes del usuario, cacheada unos minutos para el menú.
     */
    public function contar(User $usuario): int
    {
        return Cache::remember(
            $this->claveContador($usuario),
            now()->addMinutes(5),
            fn () => $this->consulta($usuario, false, [])->count(),
        );
    }

    /**
     * Claves ("tipo-id") de los elementos de un legajo pendientes de cargar en REUNA
     * que el usuario puede ver: creados desde la fecha de corte y sin marca de carga.
     *
     * @return array<int, string>
     */
    public function pendientesDeLegajo(User $usuario, Legajo $legajo): array
    {
        return $this->consulta($usuario, false, ['legajo_id' => $legajo->id])
            ->get()
            ->map(fn (object $fila): string => "{$fila->tipo}-{$fila->id}")
            ->all();
    }

    public function olvidarContador(User $usuario): void
    {
        Cache::forget($this->claveContador($usuario));
    }

    /**
     * Legajo de cada elemento pedido que existe y el usuario puede ver, por "tipo-id".
     *
     * @param  list<array{tipo: string, id: int}>  $items
     * @return array<string, int>
     */
    public function legajosDe(User $usuario, array $items): array
    {
        $visibles = $this->documentos->tiposVisibles($usuario, incluirLegajo: true);

        return collect($items)
            ->filter(fn (array $item) => in_array($item['tipo'], $visibles, true))
            ->groupBy('tipo')
            ->flatMap(fn (Collection $grupo, string $tipo) => DB::query()
                ->fromSub($this->consultaTipo($tipo, null), 'p')
                ->join('legajos as l', 'l.id', '=', 'p.legajo_id')
                ->whereNull('l.eliminacion_autorizada_en')
                ->whereIn('p.id', $grupo->pluck('id')->map(fn ($id) => (int) $id)->all())
                ->pluck('p.legajo_id', 'p.id')
                ->mapWithKeys(fn ($legajoId, $id) => ["{$tipo}-{$id}" => (int) $legajoId]))
            ->all();
    }

    /**
     * Marcas de carga de una lista de elementos, por "tipo-id".
     *
     * @param  iterable<array{tipo: string, id: int}>  $items
     * @return array<string, array{cargado_en: string|null, cargado_por: string|null}>
     */
    public function marcas(iterable $items): array
    {
        $porTipo = collect($items)->groupBy('tipo');

        if ($porTipo->isEmpty()) {
            return [];
        }

        return ReunaCarga::query()
            ->with('cargadoPor:id,name')
            ->where(function ($query) use ($porTipo) {
                foreach ($porTipo as $tipo => $grupo) {
                    $query->orWhere(fn ($subconsulta) => $subconsulta
                        ->where('tipo', $tipo)
                        ->whereIn('cargable_id', $grupo->pluck('id')->all()));
                }
            })
            ->get()
            ->mapWithKeys(fn (ReunaCarga $carga) => ["{$carga->tipo}-{$carga->cargable_id}" => [
                'cargado_en' => $carga->cargado_en?->toIso8601String(),
                'cargado_por' => $carga->cargadoPor?->name,
            ]])
            ->all();
    }

    /**
     * @param  array{tipo?: string|null, buscar?: string|null, desde?: string|null, hasta?: string|null, legajo_id?: int|null}  $filtros
     */
    private function consulta(User $usuario, bool $cargados, array $filtros): Builder
    {
        $tipos = $this->documentos->tiposVisibles($usuario, incluirLegajo: true);

        if (filled($filtros['tipo'] ?? null)) {
            $tipos = array_values(array_intersect($tipos, [$filtros['tipo']]));
        }

        $corte = $cargados ? null : $this->fechaCorte();
        $union = null;

        foreach ($tipos as $tipo) {
            $parte = $this->consultaTipo($tipo, $corte);
            $union = $union === null ? $parte : $union->unionAll($parte);
        }

        if ($union === null) {
            return DB::query()->fromRaw('(select 1 as id) as p')->whereRaw('1 = 0');
        }

        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        $desde = filled($filtros['desde'] ?? null) ? Carbon::parse((string) $filtros['desde'])->startOfDay() : null;
        $hasta = filled($filtros['hasta'] ?? null) ? Carbon::parse((string) $filtros['hasta'])->endOfDay() : null;

        return DB::query()
            ->fromSub($union, 'p')
            ->join('legajos as l', 'l.id', '=', 'p.legajo_id')
            ->leftJoin('personas as pe', 'pe.id', '=', 'l.persona_id')
            ->leftJoin('reuna_cargas as rc', function (JoinClause $join) {
                $join->on('rc.tipo', '=', 'p.tipo')->on('rc.cargable_id', '=', 'p.id');
            })
            ->leftJoin('users as u', 'u.id', '=', 'rc.cargado_por')
            ->whereNull('l.eliminacion_autorizada_en')
            ->when(filled($filtros['legajo_id'] ?? null), fn (Builder $query) => $query->where('l.id', (int) $filtros['legajo_id']))
            ->when($cargados, fn (Builder $query) => $query->whereNotNull('rc.id'), fn (Builder $query) => $query->whereNull('rc.id'))
            ->when($buscar !== '', fn (Builder $query) => $query->where(fn (Builder $subconsulta) => $subconsulta
                ->where('l.numero_legajo', 'like', "%{$buscar}%")
                ->orWhere('pe.apellido', 'like', "%{$buscar}%")
                ->orWhere('pe.nombre', 'like', "%{$buscar}%")
                ->orWhere('pe.dni', 'like', "%{$buscar}%")))
            ->when($desde !== null, fn (Builder $query) => $query->where('p.fecha', '>=', $desde))
            ->when($hasta !== null, fn (Builder $query) => $query->where('p.fecha', '<=', $hasta))
            ->select([
                'p.tipo',
                'p.id',
                'p.legajo_id',
                'p.fecha',
                'p.descripcion',
                'l.numero_legajo',
                'pe.apellido',
                'pe.nombre',
                'rc.cargado_en',
                'u.name as cargado_por',
            ]);
    }

    /**
     * Elementos de un tipo con columnas comunes: tipo, id, legajo_id, fecha y descripción.
     * Con fecha de corte, solo los creados desde ese día.
     */
    private function consultaTipo(string $tipo, ?CarbonInterface $corte): Builder
    {
        $consulta = match ($tipo) {
            'legajo' => DB::table('legajos as x')
                ->selectRaw("'legajo' as tipo, x.id as id, x.id as legajo_id, x.creado_en as fecha, 'Alta del legajo' as descripcion")
                ->when($corte, fn (Builder $query) => $query->where('x.creado_en', '>=', $corte)),
            'intervencion' => DB::table('intervenciones as x')
                ->leftJoin('tipos_intervencion as t', 't.id', '=', 'x.tipo_intervencion_id')
                ->selectRaw("'intervencion' as tipo, x.id as id, x.legajo_id as legajo_id, x.fecha_intervencion as fecha, coalesce(t.nombre, 'Intervención') as descripcion")
                ->when($corte, fn (Builder $query) => $query->where('x.creado_en', '>=', $corte)),
            'adjunto_intervencion' => DB::table('documentos as x')
                ->join('intervenciones as i', 'i.id', '=', 'x.intervencion_id')
                ->where('x.activo', true)
                ->selectRaw("'adjunto_intervencion' as tipo, x.id as id, i.legajo_id as legajo_id, x.fecha_subida as fecha, x.nombre_archivo as descripcion")
                ->when($corte, fn (Builder $query) => $query->where('x.fecha_subida', '>=', $corte)),
            'acta' => DB::table('actas as x')
                ->whereNotNull('x.legajo_id')
                ->whereNull('x.intervencion_id')
                ->selectRaw("'acta' as tipo, x.id as id, x.legajo_id as legajo_id, coalesce(x.fecha, x.creado_en) as fecha, coalesce(x.titulo, x.tipo) as descripcion")
                ->when($corte, fn (Builder $query) => $query->where('x.creado_en', '>=', $corte)),
            'medida_acta' => DB::table('medida_abrigo_actas as x')
                ->join('medida_abrigos as m', 'm.id', '=', 'x.medida_abrigo_id')
                ->selectRaw("'medida_acta' as tipo, x.id as id, m.legajo_id as legajo_id, x.creado_en as fecha, x.tipo as descripcion")
                ->when($corte, fn (Builder $query) => $query->where('x.creado_en', '>=', $corte)),
            'auh_archivo' => DB::table('auh_archivos as x')
                ->join('auh as a', 'a.id', '=', 'x.auh_id')
                ->where('x.activo', true)
                ->selectRaw("'auh_archivo' as tipo, x.id as id, a.legajo_id as legajo_id, x.creado_en as fecha, coalesce(x.descripcion, x.tipo) as descripcion")
                ->when($corte, fn (Builder $query) => $query->where('x.creado_en', '>=', $corte)),
            'cud_archivo' => DB::table('cud_archivos as x')
                ->join('cud_certificados as c', 'c.id', '=', 'x.cud_certificado_id')
                ->where('x.activo', true)
                ->selectRaw("'cud_archivo' as tipo, x.id as id, c.legajo_id as legajo_id, x.creado_en as fecha, x.nombre_archivo as descripcion")
                ->when($corte, fn (Builder $query) => $query->where('x.creado_en', '>=', $corte)),
            // La cobertura es de la persona: se toma su legajo más reciente.
            'salud_archivo' => DB::table('cobertura_salud_archivos as x')
                ->join('cobertura_saluds as s', 's.id', '=', 'x.cobertura_salud_id')
                ->where('x.activo', true)
                ->whereExists(fn (Builder $query) => $query->selectRaw('1')->from('legajos as lx')->whereColumn('lx.persona_id', 's.persona_id'))
                ->selectRaw("'salud_archivo' as tipo, x.id as id, (select max(lx.id) from legajos as lx where lx.persona_id = s.persona_id) as legajo_id, x.creado_en as fecha, x.nombre_archivo as descripcion")
                ->when($corte, fn (Builder $query) => $query->where('x.creado_en', '>=', $corte)),
            default => DB::query()->fromRaw('(select 1 as id) as x')->whereRaw('1 = 0')
                ->selectRaw("'' as tipo, 0 as id, 0 as legajo_id, null as fecha, '' as descripcion"),
        };

        return $consulta;
    }

    /**
     * @return array{tipo: string, tipo_etiqueta: string, id: int, clave: string, legajo_id: int, numero_legajo: string, persona: string, fecha: string|null, descripcion: string, cargado_en: string|null, cargado_por: string|null}
     */
    private function presentar(object $fila): array
    {
        $descripcion = (string) $fila->descripcion;

        $descripcion = match ($fila->tipo) {
            'medida_acta' => MedidaAbrigo::ACTA_LABELS[$descripcion] ?? $descripcion,
            'auh_archivo' => Auh::PLANILLAS[$descripcion] ?? Auh::DOCUMENTACION[$descripcion] ?? $descripcion,
            default => $descripcion,
        };

        return [
            'tipo' => (string) $fila->tipo,
            'tipo_etiqueta' => ReunaDocumentosService::TIPOS[$fila->tipo]['etiqueta'] ?? (string) $fila->tipo,
            'id' => (int) $fila->id,
            'clave' => "{$fila->tipo}-{$fila->id}",
            'legajo_id' => (int) $fila->legajo_id,
            'numero_legajo' => (string) $fila->numero_legajo,
            'persona' => trim(implode(', ', array_filter([$fila->apellido, $fila->nombre]))),
            'fecha' => $fila->fecha ? Carbon::parse($fila->fecha)->toDateString() : null,
            'descripcion' => $descripcion,
            'cargado_en' => $fila->cargado_en ? Carbon::parse($fila->cargado_en)->toIso8601String() : null,
            'cargado_por' => $fila->cargado_por,
        ];
    }

    private function claveContador(User $usuario): string
    {
        return "reuna-pendientes:{$usuario->id}";
    }
}

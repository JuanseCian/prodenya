<?php

namespace App\Http\Controllers;

use App\Models\Acta;
use App\Models\DerivacionCaso;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\PuntajeMovimiento;
use App\Models\Tarea;
use App\Models\User;
use App\Services\PuntajeService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PuntajeController extends Controller
{
    /** @var list<string> */
    private const MODULOS = ['resumen', 'legajos', 'problematicas', 'intervenciones', 'tareas', 'agenda', 'ranking'];

    private const MESES_EVOLUCION = 12;

    private const ULTIMOS_MOVIMIENTOS = 15;

    /** @var list<string> */
    private const PERIODOS = ['mes', 'trimestre', 'anio'];

    private const RECHAZOS_PENDIENTES = 20;

    public function index(Request $request): Response
    {
        abort_unless($request->user()->tieneRol('admin', 'coordinador'), 403);

        $periodo = $this->periodo($request);
        $consulta = ['periodo' => $periodo['periodo'], 'fecha' => $periodo['fecha']];

        $ranking = $this->ranking($periodo)
            ->map(fn (User $usuario, int $indice): array => [
                'id' => $usuario->id,
                'posicion' => $indice + 1,
                'nombre' => $usuario->name,
                'avatar' => $usuario->avatar,
                'rol' => $usuario->rol?->nombre,
                'puntos' => (int) $usuario->getAttribute('puntos_periodo'),
                'sumados' => (int) $usuario->getAttribute('puntos_sumados'),
                'restados' => (int) $usuario->getAttribute('puntos_restados'),
                'anterior' => (int) $usuario->getAttribute('puntos_anterior'),
                'url' => route('estadisticas.ranking.integrante', ['usuario' => $usuario, ...$consulta]),
            ])
            ->all();

        return Inertia::render('estadisticas/ranking', [
            'ranking' => $ranking,
            'periodo' => $this->periodoParaVista($periodo),
            'rechazosPendientes' => $this->rechazosPendientes(),
            'reglas' => PuntajeService::reglas(),
            'modulosDisponibles' => self::MODULOS,
        ]);
    }

    /**
     * Análisis del puntaje de un integrante del ranking.
     */
    public function show(Request $request, User $usuario): Response
    {
        abort_unless($request->user()->tieneRol('admin', 'coordinador'), 403);

        $periodo = $this->periodo($request);
        $ranking = $this->ranking($periodo);
        $indice = $ranking->search(fn (User $integrante) => $integrante->is($usuario));
        abort_if($indice === false, 404);

        /** @var User $integrante */
        $integrante = $ranking[$indice];
        $movimientos = $usuario->puntajeMovimientos()->orderByDesc('creado_en')->orderByDesc('id')->get();
        $delPeriodo = $movimientos->filter(fn (PuntajeMovimiento $movimiento) => $movimiento->creado_en->between($periodo['desde'], $periodo['hasta']))->values();
        $total = (int) $integrante->getAttribute('puntos_periodo');
        $totalEquipo = (int) $ranking->sum(fn (User $miembro) => (int) $miembro->getAttribute('puntos_periodo'));
        $promedioEquipo = $ranking->isEmpty() ? 0 : (int) round($totalEquipo / $ranking->count());

        return Inertia::render('estadisticas/puntaje-integrante', [
            'integrante' => [
                'nombre' => $usuario->name,
                'avatar' => $usuario->avatar,
                'profesion' => $usuario->profesion,
                'rol' => $usuario->rol?->nombre,
                'posicion' => $indice + 1,
                'participantes' => $ranking->count(),
            ],
            'periodo' => $this->periodoParaVista($periodo),
            'resumen' => [
                'total' => $total,
                'sumados' => (int) $integrante->getAttribute('puntos_sumados'),
                'restados' => (int) $integrante->getAttribute('puntos_restados'),
                'anterior' => (int) $integrante->getAttribute('puntos_anterior'),
                'movimientos' => $delPeriodo->count(),
                'historico' => (int) $movimientos->sum('puntos'),
                'promedioEquipo' => $promedioEquipo,
            ],
            'conceptos' => $this->conceptos($delPeriodo),
            'evolucion' => $this->evolucion($movimientos),
            'ultimos' => $this->ultimos($delPeriodo->take(self::ULTIMOS_MOVIMIENTOS)),
            'reglas' => PuntajeService::reglas(),
            'urlVolver' => route('estadisticas.ranking', ['periodo' => $periodo['periodo'], 'fecha' => $periodo['fecha']]),
            'modulosDisponibles' => self::MODULOS,
        ]);
    }

    /**
     * Integrantes del ranking con sus puntos del período (sumados, restados y del
     * período anterior), ordenados por puntaje.
     *
     * @param  array{desde: CarbonImmutable, hasta: CarbonImmutable, anteriorDesde: CarbonImmutable, anteriorHasta: CarbonImmutable}  $periodo
     * @return Collection<int, User>
     */
    private function ranking(array $periodo): Collection
    {
        $enPeriodo = fn (Builder $query) => $query->whereBetween('creado_en', [$periodo['desde'], $periodo['hasta']]);

        return User::query()
            ->with('rol:id,nombre')
            ->withSum(['puntajeMovimientos as puntos_periodo' => $enPeriodo], 'puntos')
            ->withSum(['puntajeMovimientos as puntos_sumados' => fn (Builder $query) => $enPeriodo($query)->where('puntos', '>', 0)], 'puntos')
            ->withSum(['puntajeMovimientos as puntos_restados' => fn (Builder $query) => $enPeriodo($query)->where('puntos', '<', 0)], 'puntos')
            ->withSum(['puntajeMovimientos as puntos_anterior' => fn (Builder $query) => $query->whereBetween('creado_en', [$periodo['anteriorDesde'], $periodo['anteriorHasta']])], 'puntos')
            ->where('activo', true)
            ->where('estado_cuenta', User::ESTADO_APROBADO)
            ->whereHas('rol', fn (Builder $query) => $query->whereIn('nombre', PuntajeService::ROLES_RANKING))
            ->get()
            ->sortBy([
                fn (User $a, User $b) => (int) $b->getAttribute('puntos_periodo') <=> (int) $a->getAttribute('puntos_periodo'),
                fn (User $a, User $b) => strcasecmp($a->name, $b->name),
            ])
            ->values();
    }

    /**
     * Mes, trimestre o año que contiene la fecha pedida (por defecto, hoy), y el anterior.
     *
     * @return array{periodo: string, fecha: string, desde: CarbonImmutable, hasta: CarbonImmutable, anteriorDesde: CarbonImmutable, anteriorHasta: CarbonImmutable}
     */
    private function periodo(Request $request): array
    {
        $periodo = in_array($request->query('periodo'), self::PERIODOS, true) ? (string) $request->query('periodo') : 'mes';
        $hoy = CarbonImmutable::today();

        $fecha = $hoy;

        if ($request->filled('fecha')) {
            try {
                $fecha = CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->query('fecha')) ?? $hoy;
            } catch (\Throwable) {
                $fecha = $hoy;
            }
        }

        $fecha = $fecha->gt($hoy) ? $hoy : $fecha;

        [$desde, $anteriorDesde] = match ($periodo) {
            'trimestre' => [$fecha->startOfQuarter(), $fecha->startOfQuarter()->subMonthsNoOverflow(3)],
            'anio' => [$fecha->startOfYear(), $fecha->startOfYear()->subYear()],
            default => [$fecha->startOfMonth(), $fecha->startOfMonth()->subMonthNoOverflow()],
        };

        return [
            'periodo' => $periodo,
            'fecha' => $desde->toDateString(),
            'desde' => $desde,
            'hasta' => $this->finDe($periodo, $desde),
            'anteriorDesde' => $anteriorDesde,
            'anteriorHasta' => $this->finDe($periodo, $anteriorDesde),
        ];
    }

    private function finDe(string $periodo, CarbonImmutable $desde): CarbonImmutable
    {
        return match ($periodo) {
            'trimestre' => $desde->endOfQuarter(),
            'anio' => $desde->endOfYear(),
            default => $desde->endOfMonth(),
        };
    }

    /**
     * @param  array{periodo: string, fecha: string, desde: CarbonImmutable, hasta: CarbonImmutable, anteriorDesde: CarbonImmutable, anteriorHasta: CarbonImmutable}  $periodo
     * @return array{periodo: string, fecha: string, etiqueta: string, anterior: string, siguiente: string|null}
     */
    private function periodoParaVista(array $periodo): array
    {
        $desde = $periodo['desde'];
        $siguiente = $periodo['hasta']->addDay()->startOfDay();

        return [
            'periodo' => $periodo['periodo'],
            'fecha' => $periodo['fecha'],
            'etiqueta' => match ($periodo['periodo']) {
                'trimestre' => $desde->quarter.'.º trimestre '.$desde->year,
                'anio' => (string) $desde->year,
                default => ucfirst($desde->translatedFormat('F Y')),
            },
            'anterior' => $periodo['anteriorDesde']->toDateString(),
            'siguiente' => $siguiente->lte(CarbonImmutable::today()) ? $siguiente->toDateString() : null,
        ];
    }

    /**
     * Rechazos con motivo «Otro» que esperan la revisión de coordinación.
     *
     * @return list<array{id: int, legajo: string|null, url: string|null, destinatario: string|null, motivo: string|null, fecha: string|null, urlValorar: string}>
     */
    private function rechazosPendientes(): array
    {
        return array_values(DerivacionCaso::query()
            ->with(['legajo:id,numero_legajo', 'destinatario:id,name'])
            ->where('estado', DerivacionCaso::ESTADO_RECHAZADA)
            ->where('rechazo_valoracion', DerivacionCaso::VALORACION_PENDIENTE)
            ->latest('rechazada_en')
            ->limit(self::RECHAZOS_PENDIENTES)
            ->get()
            ->map(fn (DerivacionCaso $derivacion): array => [
                'id' => $derivacion->id,
                'legajo' => $derivacion->legajo?->numero_legajo,
                'url' => $derivacion->legajo ? route('legajos.show', $derivacion->legajo) : null,
                'destinatario' => $derivacion->destinatario?->name,
                'motivo' => $derivacion->textoRechazo(),
                'fecha' => $derivacion->rechazada_en?->toIso8601String(),
                'urlValorar' => route('derivaciones.valorar', $derivacion),
            ])
            ->all());
    }

    /**
     * De dónde salen los puntos: cantidad y puntos por concepto, en el orden de las reglas.
     *
     * @param  Collection<int, PuntajeMovimiento>  $movimientos
     * @return list<array{evento: string, concepto: string, cantidad: int, puntos: int}>
     */
    private function conceptos(Collection $movimientos): array
    {
        $porEvento = $movimientos->groupBy('evento');

        return array_values(collect(PuntajeService::CONCEPTOS)
            ->map(fn (string $concepto, string $evento) => [
                'evento' => $evento,
                'concepto' => $concepto,
                'cantidad' => $porEvento->get($evento)?->count() ?? 0,
                'puntos' => (int) ($porEvento->get($evento)?->sum('puntos') ?? 0),
            ])
            ->filter(fn (array $fila) => $fila['cantidad'] > 0)
            ->all());
    }

    /**
     * Puntos por mes en los últimos doce meses, incluido el actual.
     *
     * @param  Collection<int, PuntajeMovimiento>  $movimientos
     * @return array{intervalos: list<array{key: string, label: string}>, puntos: list<int>}
     */
    private function evolucion(Collection $movimientos): array
    {
        $meses = collect(range(self::MESES_EVOLUCION - 1, 0))
            ->map(fn (int $atras): CarbonInterface => now()->startOfMonth()->subMonthsNoOverflow($atras));
        $porMes = $movimientos->groupBy(fn (PuntajeMovimiento $movimiento) => $movimiento->creado_en->format('Y-m'));

        return [
            'intervalos' => array_values($meses->map(fn (CarbonInterface $mes) => [
                'key' => $mes->format('Y-m'),
                'label' => ucfirst($mes->translatedFormat('M y')),
            ])->all()),
            'puntos' => array_values($meses->map(fn (CarbonInterface $mes) => (int) ($porMes->get($mes->format('Y-m'))?->sum('puntos') ?? 0))->all()),
        ];
    }

    /**
     * Últimos movimientos, con el legajo de origen cuando lo tiene.
     *
     * @param  Collection<int, PuntajeMovimiento>  $movimientos
     * @return list<array{id: int, fecha: string|null, concepto: string, descripcion: string, puntos: int, legajo: array{numero: string, url: string}|null}>
     */
    private function ultimos(Collection $movimientos): array
    {
        $movimientos->loadMorph('origen', [
            Acta::class => ['legajo:id,numero_legajo'],
            Intervencion::class => ['legajo:id,numero_legajo'],
            Tarea::class => ['legajo:id,numero_legajo'],
            DerivacionCaso::class => ['legajo:id,numero_legajo'],
        ]);

        return array_values($movimientos
            ->map(function (PuntajeMovimiento $movimiento): array {
                $origen = $movimiento->origen;
                $legajo = $origen instanceof Legajo ? $origen : $origen?->getRelationValue('legajo');
                $legajo = $legajo instanceof Legajo ? $legajo : null;

                return [
                    'id' => $movimiento->id,
                    'fecha' => $movimiento->creado_en->toIso8601String(),
                    'concepto' => PuntajeService::CONCEPTOS[$movimiento->evento] ?? $movimiento->evento,
                    'descripcion' => $movimiento->descripcion,
                    'puntos' => $movimiento->puntos,
                    'legajo' => $legajo ? [
                        'numero' => $legajo->numero_legajo,
                        'url' => route('legajos.show', $legajo),
                    ] : null,
                ];
            })
            ->all());
    }
}

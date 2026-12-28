<?php

namespace App\Http\Controllers;

use App\Models\AgendaEvento;
use App\Models\AuditoriaEvento;
use App\Models\Barrio;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\MedidaAbrigo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\SubProblematica;
use App\Models\Tarea;
use App\Models\TipoIntervencion;
use App\Models\User;
use App\Services\ConversorPdfService;
use App\Services\EstadisticasExportService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EstadisticasController extends Controller
{
    /**
     * Temas del «Ver en detalle». Se resuelven por nombre en las tablas de problemáticas y
     * subproblemáticas, así no dependen de ids fijos que cambian entre bases.
     *
     * @var array<string, array{titulo: string, problematica?: string, sub?: string}>
     */
    public const TEMAS_DETALLE = [
        'medidas_abrigo' => ['titulo' => 'Medidas de abrigo', 'problematica' => 'Medidas de abrigo'],
        'abuso_sexual' => ['titulo' => 'Abuso sexual infantil', 'problematica' => 'Abuso sexual'],
        'intento_suicidio' => ['titulo' => 'Intento de suicidio', 'sub' => 'Autolesión - intento de suicidio'],
        'lazos_comunitarios' => ['titulo' => 'Lazos comunitarios', 'problematica' => 'Lazos comunitarios'],
    ];

    /** Rangos de edad del detalle, los mismos del filtro «Edad». */
    private const RANGOS_EDAD = [
        '0-5' => '0 a 5',
        '6-12' => '6 a 12',
        '13-17' => '13 a 17',
        '18-21' => '18 a 21',
        '22+' => '22 o más',
    ];

    public function __invoke(Request $request): Response
    {
        return Inertia::render('estadisticas/index', $this->datos($request));
    }

    public function legajos(Request $request): Response
    {
        return Inertia::render('estadisticas/legajos', $this->datos($request));
    }

    public function problematicas(Request $request): Response
    {
        return Inertia::render('estadisticas/problematicas', $this->datos($request));
    }

    public function intervenciones(Request $request): Response
    {
        return Inertia::render('estadisticas/intervenciones', $this->datos($request));
    }

    public function tareas(Request $request): Response
    {
        return Inertia::render('estadisticas/tareas', $this->datos($request));
    }

    public function agenda(Request $request): Response
    {
        return Inertia::render('estadisticas/agenda', $this->datos($request));
    }

    /**
     * Exporta las estadísticas filtradas: todas las secciones, algunas o una sola tabla,
     * en Excel (por defecto), Word o PDF. El PDF se convierte desde el Word con LibreOffice;
     * si no está disponible se entrega el Word. ?formato=csv conserva el CSV resumido.
     */
    public function exportar(Request $request, EstadisticasExportService $exportador, ConversorPdfService $conversor): StreamedResponse|BinaryFileResponse
    {
        $secciones = array_keys(EstadisticasExportService::CATALOGO);
        $tablas = collect(EstadisticasExportService::CATALOGO)
            ->flatMap(fn (array $seccion, string $id): array => array_map(fn (string $tabla): string => "{$id}.{$tabla}", array_keys($seccion['tablas'])))
            ->all();
        $opciones = $request->validate([
            'formato' => ['nullable', Rule::in(['xlsx', 'csv', 'docx', 'pdf'])],
            'alcance' => ['nullable', Rule::in(['todo', 'secciones', 'puntual'])],
            'secciones' => ['required_if:alcance,secciones', 'array'],
            'secciones.*' => [Rule::in($secciones)],
            'tabla' => ['required_if:alcance,puntual', 'nullable', Rule::in($tablas)],
        ]);
        $formato = $opciones['formato'] ?? 'xlsx';
        $alcance = $opciones['alcance'] ?? 'todo';
        $datos = $this->datos($request);

        if ($formato === 'csv') {
            return $this->exportarCsv($datos);
        }

        $contenido = $exportador->secciones(
            $datos,
            $alcance === 'secciones' ? $opciones['secciones'] : null,
            $alcance === 'puntual' ? $opciones['tabla'] : null,
        );

        abort_if($contenido === [], 404, 'No hay datos para la selección elegida.');

        $nombre = 'estadisticas-'.today()->toDateString().match ($alcance) {
            'puntual' => '-'.Str::slug(str_replace('.', ' ', $opciones['tabla'])),
            'secciones' => count($contenido) === 1 ? '-'.array_key_first($contenido) : '-secciones',
            default => '',
        };

        if ($formato === 'xlsx') {
            return response()
                ->download($exportador->excel($contenido), "{$nombre}.xlsx", [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])
                ->deleteFileAfterSend();
        }

        $disco = Storage::disk('local');
        $rutaWord = 'exportaciones-estadisticas/'.Str::uuid().'.docx';
        $disco->makeDirectory('exportaciones-estadisticas');
        $exportador->word($datos, $contenido, $disco->path($rutaWord));

        if ($formato === 'pdf' && $conversor->disponible()) {
            try {
                $rutaPdf = $conversor->pdfDe($rutaWord);
                $disco->delete($rutaWord);

                return response()
                    ->download($disco->path($rutaPdf), "{$nombre}.pdf", ['Content-Type' => 'application/pdf'])
                    ->deleteFileAfterSend();
            } catch (RuntimeException $error) {
                Log::warning('No se pudo convertir la exportación de estadísticas a PDF; se entrega el Word.', ['error' => $error->getMessage()]);
            }
        }

        return response()
            ->download($disco->path($rutaWord), "{$nombre}.docx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                // Avisa al cliente cuando pidió PDF y recibió Word.
                ...($formato === 'pdf' ? ['X-Prodenya-Formato' => 'docx'] : []),
            ])
            ->deleteFileAfterSend();
    }

    /**
     * CSV resumido con indicadores, problemáticas y barrios.
     *
     * @param  array<string, mixed>  $datos
     */
    private function exportarCsv(array $datos): StreamedResponse
    {
        $filas = [
            ['Indicador', 'Valor'],
            ['Personas dadas de alta', $datos['kpis']['personasAltas']],
            ['Legajos en seguimiento (actual)', $datos['kpis']['enSeguimiento']],
            ['Aperturas de legajos en el período', $datos['kpis']['aperturas']],
            ['Cierres de legajos en el período', $datos['kpis']['cierres']],
            ['Casos de riesgo crítico en seguimiento', $datos['kpis']['casosRiesgoCritico']],
            ['Casos en seguimiento sin asignación', $datos['kpis']['casosSinAsignar']],
            ['Intervenciones', $datos['kpis']['intervenciones']],
            ['Tareas', $datos['kpis']['tareas']],
            ['Tareas completadas', $datos['kpis']['tareasCompletadas']],
            ['Eventos de agenda', $datos['kpis']['agenda']],
            ['Modificaciones y auditoría', $datos['kpis']['modificaciones']],
            [],
            ['Problemática', 'Casos'],
        ];

        foreach ($datos['problematicas'] as $problematica) {
            $filas[] = [$problematica['nombre'], $problematica['total']];
        }

        foreach ($datos['barrios'] as $barrio) {
            $filas[] = ["Barrio: {$barrio['nombre']}", $barrio['total']];
        }

        return response()->streamDownload(function () use ($filas): void {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");

            foreach ($filas as $fila) {
                fputcsv($salida, $fila, ';');
            }

            fclose($salida);
        }, 'estadisticas-'.today()->toDateString().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function datos(Request $request): array
    {
        abort_unless(
            $request->user()->puedeVerSeccionLegajo('estadisticas'),
            403,
            'No tenés permiso para ver estas estadísticas.',
        );

        $rango = $this->resolverRango($request);
        $filtros = $this->resolverFiltros($request);
        $intervalos = $this->intervalos($rango['desde'], $rango['hasta']);
        $modulosDisponibles = $this->modulosDisponibles($request);
        $principal = $this->resumen(
            $rango['desde'],
            $rango['hasta'],
            $filtros,
            $request,
            $intervalos,
            $modulosDisponibles,
        );
        $comparacion = null;

        if ($filtros['comparar'] !== 'ninguno') {
            $rangoComparacion = $this->rangoComparacion($rango['desde'], $rango['hasta'], $filtros['comparar']);
            $comparacion = [
                'rango' => [
                    'desde' => $rangoComparacion['desde']->toDateString(),
                    'hasta' => $rangoComparacion['hasta']->toDateString(),
                ],
                'kpis' => $this->resumen(
                    $rangoComparacion['desde'],
                    $rangoComparacion['hasta'],
                    $filtros,
                    $request,
                    $intervalos,
                    $modulosDisponibles,
                )['kpis'],
            ];
        }

        return $principal + [
            'modulosDisponibles' => $modulosDisponibles,
            'filtros' => $filtros,
            'rango' => [
                'desde' => $rango['desde']->toDateString(),
                'hasta' => $rango['hasta']->toDateString(),
                'descripcion' => $this->descripcionRango($rango['desde'], $rango['hasta']),
            ],
            'intervalos' => $intervalos,
            'comparacion' => $comparacion,
            'temasDetalle' => $this->temasDetalle($request),
            'detalle' => $this->detalle($request, $rango['desde'], $rango['hasta'], $filtros, $intervalos),
            'exportacion' => [
                'secciones' => app(EstadisticasExportService::class)->catalogo($modulosDisponibles),
                'pdfDisponible' => app(ConversorPdfService::class)->disponible(),
            ],
            'catalogos' => [
                'profesionales' => User::query()
                    ->where('activo', true)
                    ->where('estado_cuenta', User::ESTADO_APROBADO)
                    ->whereHas('rol', fn ($query) => $query->where('nombre', 'profesional'))
                    ->orderBy('name')
                    ->get(['id', 'name', 'profesion']),
                'responsables' => User::query()
                    ->where('activo', true)
                    ->where('estado_cuenta', User::ESTADO_APROBADO)
                    ->orderBy('name')
                    ->get(['id', 'name', 'profesion']),
                // También los tipos ocultos que tienen intervenciones, para poder filtrar el historial.
                'tiposIntervencion' => TipoIntervencion::query()
                    ->where(fn ($query) => $query
                        ->where('activo', true)
                        ->orWhereIn('id', Intervencion::query()->select('tipo_intervencion_id')->distinct()))
                    ->orderBy('nombre')
                    ->get(['id', 'nombre']),
                'barrios' => Barrio::query()->orderBy('nombre')->get(['id', 'nombre']),
                'subProblematicas' => SubProblematica::query()->orderBy('nombre')->get(['id', 'nombre', 'problematica_id']),
                'generos' => [
                    ['value' => 'M', 'label' => 'Masculino'],
                    ['value' => 'F', 'label' => 'Femenino'],
                    ['value' => 'X', 'label' => 'X'],
                    ['value' => 'NO_ESPECIFICA', 'label' => 'No especifica'],
                ],
                'edades' => [
                    ['value' => '0-5', 'label' => '0 a 5 años'],
                    ['value' => '6-12', 'label' => '6 a 12 años'],
                    ['value' => '13-17', 'label' => '13 a 17 años'],
                    ['value' => '18-21', 'label' => '18 a 21 años'],
                    ['value' => '22+', 'label' => '22 años o más'],
                ],
            ],
        ];
    }

    private function modulosDisponibles(Request $request): array
    {
        $usuario = $request->user();
        $lectura = $usuario?->tieneRol(
            'admin',
            'operador',
            'consulta',
            'oficios',
            'coordinador',
            'profesional',
            'administrativo',
        ) ?? false;

        return array_values(array_filter([
            $lectura ? 'resumen' : null,
            $lectura ? 'legajos' : null,
            $lectura ? 'problematicas' : null,
            $lectura ? 'intervenciones' : null,
            $usuario?->tieneRol('admin', 'operador', 'oficios', 'coordinador', 'profesional', 'administrativo')
                ? 'tareas'
                : null,
            $usuario?->tieneRol('admin', 'coordinador', 'profesional', 'administrativo')
                ? 'agenda'
                : null,
            $usuario?->tieneRol('admin', 'coordinador')
                ? 'ranking'
                : null,
        ]));
    }

    private function resumen(
        CarbonInterface $desde,
        CarbonInterface $hasta,
        array $filtros,
        Request $request,
        array $intervalos,
        array $modulosDisponibles,
    ): array {
        $personas = $this->personasQuery($desde, $hasta, $filtros);
        $legajos = $this->legajosQuery($desde, $hasta, $filtros);
        $intervenciones = $this->intervencionesQuery($desde, $hasta, $filtros);
        $tareas = in_array('tareas', $modulosDisponibles, true)
            ? $this->tareasQuery($desde, $hasta, $filtros)
            : Tarea::query()->whereRaw('1 = 0');
        $agenda = in_array('agenda', $modulosDisponibles, true)
            ? $this->agendaQuery($desde, $hasta, $filtros, $request)
            : AgendaEvento::query()->whereRaw('1 = 0');

        // Problemáticas: legajos activos en el período (abiertos o cerrados) e intervenciones del período,
        // separados por el estado actual del legajo. En la página de problemáticas la selección no altera el ranking.
        $filtrosRanking = $request->routeIs('estadisticas.problematicas')
            ? ['problematica' => null, 'sub_problematica' => null] + $filtros
            : $filtros;
        $legajosActivos = $this->legajosActivosQuery($desde, $hasta, $filtrosRanking);
        $intervencionesRanking = $this->intervencionesQuery($desde, $hasta, $filtrosRanking);

        $legajosPorProblematica = $this->desglosePorEstado($legajosActivos, 'legajos', 'problematica_id');
        $intervencionesPorProblematica = $this->desglosePorEstado($intervencionesRanking, 'intervenciones', 'problematica_id');
        $legajosPorSub = $this->desglosePorEstado($legajosActivos, 'legajos', 'sub_problematica_id');
        $intervencionesPorSub = $this->desglosePorEstado($intervencionesRanking, 'intervenciones', 'sub_problematica_id');

        $problematicas = Problematica::query()
            ->whereNull('deleted_at')
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(fn (Problematica $problematica): array => [
                'id' => $problematica->id,
                'nombre' => $problematica->nombre,
                ...$this->filaDesglose($legajosPorProblematica->get($problematica->id), $intervencionesPorProblematica->get($problematica->id)),
            ])
            ->sortByDesc('total')
            ->values();

        $subProblematicas = SubProblematica::query()
            ->whereKey($legajosPorSub->keys()->merge($intervencionesPorSub->keys())->unique()->values())
            ->with('problematica:id,nombre')
            ->get(['id', 'nombre', 'problematica_id'])
            ->map(fn (SubProblematica $sub): array => [
                'id' => $sub->id,
                'nombre' => $sub->nombre,
                'problematica_id' => $sub->problematica_id,
                'problematica' => $sub->problematica?->nombre,
                ...$this->filaDesglose($legajosPorSub->get($sub->id), $intervencionesPorSub->get($sub->id)),
            ])
            ->sortByDesc('total')
            ->values();

        $legajosPorPoblacion = collect(['menores', 'mayores18'])
            ->mapWithKeys(function (string $poblacion) use ($desde, $hasta, $filtros): array {
                $activos = $this->legajosActivosQuery($desde, $hasta, ['poblacion' => $poblacion] + $filtros);
                $total = (clone $activos)->count();
                $abiertos = (clone $activos)->where('estado', 'Abierto')->count();

                return [$poblacion => ['total' => $total, 'abiertos' => $abiertos, 'cerrados' => $total - $abiertos]];
            })
            ->all();

        $totalLegajos = (clone $legajosActivos)->count();
        $legajosAbiertos = (clone $legajosActivos)->where('estado', 'Abierto')->count();
        $totalIntervenciones = (clone $intervencionesRanking)->count();
        $intervencionesAbiertos = (clone $intervencionesRanking)->whereHas('legajo', fn ($legajo) => $legajo->where('estado', 'Abierto'))->count();
        $totalesProblematicas = [
            'legajos' => $totalLegajos,
            'abiertos' => $legajosAbiertos,
            'cerrados' => $totalLegajos - $legajosAbiertos,
            'intervenciones' => $totalIntervenciones,
            'intervencionesAbiertos' => $intervencionesAbiertos,
            'intervencionesCerrados' => $totalIntervenciones - $intervencionesAbiertos,
        ];

        $personasAltas = (clone $personas)->count();
        $aperturas = (clone $legajos)->count();
        $cierres = (clone $this->legajosBaseQuery($filtros))
            ->whereDate('fecha_cierre', '>=', $desde->toDateString())
            ->whereDate('fecha_cierre', '<=', $hasta->toDateString())
            ->count();
        $enSeguimiento = $this->legajosBaseQuery($filtros)->where('estado', 'Abierto');
        $estadosActuales = $this->legajosBaseQuery($filtros)
            ->selectRaw('estado, COUNT(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');
        $modificacionDates = $this->modificacionDates(
            $desde,
            $hasta,
            $filtros,
            $modulosDisponibles,
        );

        return [
            'kpis' => [
                'personasAltas' => $personasAltas,
                'aperturas' => $aperturas,
                'cierres' => $cierres,
                'enSeguimiento' => (clone $enSeguimiento)->count(),
                'casosRiesgoCritico' => (clone $enSeguimiento)->where('nivel_riesgo', 'Critico')->count(),
                'casosSinAsignar' => (clone $enSeguimiento)->whereNull('profesional_id')->count(),
                'problematicasConCasos' => $problematicas->where('total', '>', 0)->count(),
                'intervenciones' => (clone $intervenciones)->count(),
                'tareas' => (clone $tareas)->count(),
                'tareasCompletadas' => (clone $tareas)->where('estado', 'completada')->count(),
                'agenda' => (clone $agenda)->count(),
                'modificaciones' => $modificacionDates->count(),
            ],
            'legajosPorEstado' => [
                'abiertos' => (int) ($estadosActuales->get('Abierto') ?? 0),
                'cerrados' => (int) ($estadosActuales->get('Cerrado') ?? 0),
                'archivados' => (int) ($estadosActuales->get('Archivado') ?? 0),
            ],
            'personasPorPeriodo' => $this->agruparFechas((clone $personas)->pluck('creado_en'), $intervalos),
            'legajosPorPeriodo' => $this->agruparFechas((clone $legajos)->pluck('fecha_apertura'), $intervalos),
            'bajasPorPeriodo' => $this->agruparFechas(
                (clone $this->legajosBaseQuery($filtros))
                    ->whereDate('fecha_cierre', '>=', $desde->toDateString())
                    ->whereDate('fecha_cierre', '<=', $hasta->toDateString())
                    ->pluck('fecha_cierre'),
                $intervalos,
            ),
            'modificacionesPorPeriodo' => $this->agruparFechas($modificacionDates, $intervalos),
            'intervencionesPorPeriodo' => $this->agruparFechas((clone $intervenciones)->pluck('fecha_intervencion'), $intervalos),
            'tareasPorPeriodo' => $this->agruparFechas((clone $tareas)->pluck('created_at'), $intervalos),
            'agendaPorPeriodo' => $this->agruparFechas((clone $agenda)->pluck('fecha_inicio'), $intervalos),
            'problematicas' => $problematicas->all(),
            'problematicaSeleccionada' => $this->problematicaSeleccionada($filtros['problematica']),
            'subProblematicas' => $subProblematicas->all(),
            'totalesProblematicas' => $totalesProblematicas,
            'legajosPorPoblacion' => $legajosPorPoblacion,
            'medidasAbrigo' => $this->medidasAbrigo($desde, $hasta, $filtros, $intervalos),
            'intervencionesPorTipo' => $this->agrupacionIntervenciones(clone $intervenciones),
            'intervencionesPorProfesional' => $this->agrupacionIntervencionesPorProfesional(clone $intervenciones),
            'tareasPorEstado' => $this->agrupacion($tareas, 'estado'),
            'agendaPorTipo' => $this->agrupacion(clone $agenda, 'tipo'),
            'agendaPorEstado' => $this->agrupacion(clone $agenda, 'estado'),
            'barrios' => $this->barrios($legajos),
            'zonasBarrio' => $this->zonas($legajos),
            'mapaBarrios' => $request->routeIs('estadisticas')
                ? $this->mapaBarrios($legajos, $intervenciones)
                : [
                    'disponible' => false,
                    'mensaje' => 'El mapa está disponible en el resumen de estadísticas.',
                    'barrios' => [],
                ],
            'modificacionesTimeline' => $this->modificacionesTimeline($desde, $hasta),
            'agendaTimeline' => (clone $agenda)->with('creador')->latest('fecha_inicio')->limit(12)->get()->map(fn (AgendaEvento $evento) => [
                'id' => $evento->id,
                'titulo' => $evento->titulo,
                'tipo' => $evento->tipo,
                'estado' => $evento->estado,
                'fecha' => $evento->fecha_inicio?->toIso8601String(),
                'creador' => null,
            ])->values()->all(),
        ];
    }

    /**
     * Legajos activos en algún momento del período: abiertos antes de que termine y
     * no cerrados antes de que empiece. Incluye los que hoy están cerrados o archivados.
     */
    private function legajosActivosQuery(CarbonInterface $desde, CarbonInterface $hasta, array $filtros): Builder
    {
        return $this->legajosBaseQuery($filtros)
            ->whereDate('legajos.fecha_apertura', '<=', $hasta->toDateString())
            ->where(fn (Builder $query) => $query
                ->whereNull('legajos.fecha_cierre')
                ->orWhereDate('legajos.fecha_cierre', '>=', $desde->toDateString()));
    }

    /**
     * Cuenta legajos o intervenciones por problemática (o subproblemática) vigente del legajo,
     * separando los de legajos abiertos del resto (cerrados y archivados).
     *
     * @param  'legajos'|'intervenciones'  $tipo
     * @return Collection<int|string, object{clave: int, total: int, abiertos: int}>
     */
    private function desglosePorEstado(Builder $consulta, string $tipo, string $agrupar): Collection
    {
        $query = DB::table('legajo_problematica as lp')->join('legajos as l', 'l.id', '=', 'lp.legajo_id');

        if ($tipo === 'intervenciones') {
            $query->join('intervenciones as i', 'i.legajo_id', '=', 'lp.legajo_id')
                ->whereIn('i.id', (clone $consulta)->select('intervenciones.id'));
            $contar = 'i.id';
        } else {
            $query->whereIn('lp.legajo_id', (clone $consulta)->select('legajos.id'));
            $contar = 'lp.legajo_id';
        }

        return $query
            ->whereNotNull("lp.{$agrupar}")
            ->selectRaw("lp.{$agrupar} as clave, COUNT(DISTINCT {$contar}) as total, COUNT(DISTINCT CASE WHEN l.estado = 'Abierto' THEN {$contar} END) as abiertos")
            ->groupBy("lp.{$agrupar}")
            ->get()
            ->keyBy('clave');
    }

    /**
     * @return array{total: int, abiertos: int, cerrados: int, intervenciones: int, intervencionesAbiertos: int, intervencionesCerrados: int}
     */
    private function filaDesglose(?object $legajos, ?object $intervenciones): array
    {
        $total = (int) ($legajos->total ?? 0);
        $abiertos = (int) ($legajos->abiertos ?? 0);
        $totalIntervenciones = (int) ($intervenciones->total ?? 0);
        $intervencionesAbiertos = (int) ($intervenciones->abiertos ?? 0);

        return [
            'total' => $total,
            'abiertos' => $abiertos,
            'cerrados' => $total - $abiertos,
            'intervenciones' => $totalIntervenciones,
            'intervencionesAbiertos' => $intervencionesAbiertos,
            'intervencionesCerrados' => $totalIntervenciones - $intervencionesAbiertos,
        ];
    }

    /**
     * Medidas de abrigo de los legajos filtrados: vigentes hoy e iniciadas en el período,
     * por ubicación (institución o familia ampliada) y por duración.
     *
     * @return array{vigentes: array<string, int>, iniciadas: array<string, int>, porDuracion: array<int, array{nombre: string, total: int}>, porPeriodo: array<string, array<int, int>>}
     */
    private function medidasAbrigo(CarbonInterface $desde, CarbonInterface $hasta, array $filtros, array $intervalos): array
    {
        $base = MedidaAbrigo::query()->whereIn('legajo_id', $this->legajosBaseQuery($filtros)->select('legajos.id'));
        $hoy = today()->toDateString();
        $porUbicacion = fn (Builder $query): array => collect(MedidaAbrigo::UBICACIONES)
            ->mapWithKeys(fn (string $ubicacion): array => [$ubicacion => (int) ((clone $query)->where('ubicacion', $ubicacion)->count())])
            ->all();
        $iniciadas = (clone $base)
            ->whereDate('fecha_inicio', '>=', $desde->toDateString())
            ->whereDate('fecha_inicio', '<=', $hasta->toDateString());

        return [
            'vigentes' => $porUbicacion((clone $base)->whereDate('fecha_inicio', '<=', $hoy)->whereDate('fecha_fin', '>=', $hoy)),
            'iniciadas' => $porUbicacion($iniciadas),
            'porDuracion' => (clone $iniciadas)
                ->selectRaw('duracion_dias, COUNT(*) as total')
                ->groupBy('duracion_dias')
                ->orderBy('duracion_dias')
                ->get()
                ->map(fn ($fila): array => ['nombre' => "{$fila->duracion_dias} días", 'total' => (int) $fila->total])
                ->all(),
            'porPeriodo' => collect(MedidaAbrigo::UBICACIONES)
                ->mapWithKeys(fn (string $ubicacion): array => [
                    $ubicacion => $this->agruparFechas((clone $iniciadas)->where('ubicacion', $ubicacion)->pluck('fecha_inicio'), $intervalos),
                ])
                ->all(),
        ];
    }

    private function personasQuery(CarbonInterface $desde, CarbonInterface $hasta, array $filtros): Builder
    {
        return $this->personasBaseQuery($filtros)
            ->whereBetween('creado_en', [$desde->startOfDay(), $hasta->endOfDay()]);
    }

    private function legajosQuery(CarbonInterface $desde, CarbonInterface $hasta, array $filtros): Builder
    {
        return $this->legajosBaseQuery($filtros)
            ->whereDate('legajos.fecha_apertura', '>=', $desde->toDateString())
            ->whereDate('legajos.fecha_apertura', '<=', $hasta->toDateString());
    }

    private function personasBaseQuery(array $filtros): Builder
    {
        return Persona::query()
            ->when($filtros['estado'], fn (Builder $query, string $estado) => $query->whereHas('legajos', fn ($legajo) => $legajo->where('estado', $estado)))
            ->when($filtros['problematica'], fn (Builder $query, int $id) => $query->whereHas('legajos.problematicas', fn ($relation) => $relation->whereKey($id)))
            ->when($filtros['sub_problematica'], fn (Builder $query, int $id) => $query->whereHas('legajos.problematicas', fn ($relation) => $relation->where('legajo_problematica.sub_problematica_id', $id)))
            ->when($filtros['profesional'], fn (Builder $query, int $id) => $query->whereHas('legajos', fn ($legajo) => $legajo->where('profesional_id', $id)))
            ->when($filtros['genero'], fn (Builder $query, string $genero) => $query->where('genero', $genero))
            ->when($filtros['edad'], fn (Builder $query, string $edad) => $this->aplicarEdad($query, $edad))
            ->when($filtros['barrio'], fn (Builder $query, int $id) => $query->where('barrio_id', $id))
            ->when($filtros['poblacion'], fn (Builder $query, string $poblacion) => $this->aplicarPoblacion($query, $poblacion));
    }

    private function legajosBaseQuery(array $filtros): Builder
    {
        return Legajo::query()
            ->when($filtros['estado'], fn (Builder $query, string $estado) => $query->where('estado', $estado))
            ->when($filtros['problematica'], fn (Builder $query, int $id) => $query->whereHas('problematicas', fn ($relation) => $relation->whereKey($id)))
            ->when($filtros['sub_problematica'], fn (Builder $query, int $id) => $query->whereHas('problematicas', fn ($relation) => $relation->where('legajo_problematica.sub_problematica_id', $id)))
            ->when($filtros['profesional'], fn (Builder $query, int $id) => $query->where('profesional_id', $id))
            ->when($filtros['genero'] || $filtros['edad'] || $filtros['barrio'] || $filtros['poblacion'], fn (Builder $query) => $query->whereHas('persona', function ($persona) use ($filtros) {
                $this->aplicarAtributosPersona($persona, $filtros);
            }));
    }

    private function intervencionesQuery(CarbonInterface $desde, CarbonInterface $hasta, array $filtros): Builder
    {
        return Intervencion::query()
            ->whereDate('fecha_intervencion', '>=', $desde->toDateString())
            ->whereDate('fecha_intervencion', '<=', $hasta->toDateString())
            ->when($filtros['tipo_intervencion'], fn (Builder $query, int $id) => $query->where('tipo_intervencion_id', $id))
            ->when($filtros['profesional'], fn (Builder $query, int $id) => $query->where('profesional_id', $id))
            ->when($filtros['problematica'], fn (Builder $query, int $id) => $query->whereHas('legajo.problematicas', fn ($relation) => $relation->whereKey($id)))
            ->when($filtros['sub_problematica'], fn (Builder $query, int $id) => $query->whereHas('legajo.problematicas', fn ($relation) => $relation->where('legajo_problematica.sub_problematica_id', $id)))
            ->when($filtros['estado'], fn (Builder $query, string $estado) => $query->whereHas('legajo', fn ($legajo) => $legajo->where('estado', $estado)))
            ->when($filtros['genero'] || $filtros['edad'] || $filtros['barrio'] || $filtros['poblacion'], fn (Builder $query) => $query->whereHas('legajo.persona', function ($persona) use ($filtros) {
                $this->aplicarAtributosPersona($persona, $filtros);
            }));
    }

    private function tareasQuery(CarbonInterface $desde, CarbonInterface $hasta, array $filtros): Builder
    {
        return Tarea::query()
            ->whereBetween('created_at', [$desde->startOfDay(), $hasta->endOfDay()])
            ->when($filtros['tarea_estado'], fn (Builder $query, string $estado) => $query->where('estado', $estado))
            ->when($filtros['responsable'], fn (Builder $query, int $id) => $query->where('asignado_a', $id))
            ->when($filtros['problematica'], fn (Builder $query, int $id) => $query->whereHas('legajo.problematicas', fn ($relation) => $relation->whereKey($id)))
            ->when($filtros['sub_problematica'], fn (Builder $query, int $id) => $query->whereHas('legajo.problematicas', fn ($relation) => $relation->where('legajo_problematica.sub_problematica_id', $id)))
            ->when($filtros['profesional'], fn (Builder $query, int $id) => $query->whereHas('legajo', fn ($legajo) => $legajo->where('profesional_id', $id)))
            ->when($filtros['barrio'], fn (Builder $query, int $id) => $query->whereHas('legajo.persona', fn ($persona) => $persona->where('barrio_id', $id)))
            ->when($filtros['poblacion'], fn (Builder $query, string $poblacion) => $query->whereHas('legajo.persona', fn ($persona) => $this->aplicarPoblacion($persona, $poblacion)));
    }

    private function agendaQuery(CarbonInterface $desde, CarbonInterface $hasta, array $filtros, Request $request): Builder
    {
        return AgendaEvento::query()
            ->whereNull('aviso_id')
            ->whereBetween('fecha_inicio', [$desde->startOfDay(), $hasta->endOfDay()])
            ->where(function (Builder $query) use ($request) {
                $query->where('visibilidad', 'general')
                    ->orWhere(fn (Builder $personal) => $personal->where('visibilidad', 'personal')->where('creado_por', $request->user()->id));
            })
            ->when($filtros['agenda_estado'], fn (Builder $query, string $estado) => $query->where('estado', $estado))
            ->when($filtros['responsable'], fn (Builder $query, int $id) => $query->where('creado_por', $id));
    }

    private function aplicarAtributosPersona($query, array $filtros): void
    {
        $query->when($filtros['genero'], fn ($relation, string $genero) => $relation->where('genero', $genero));
        $query->when($filtros['edad'], fn ($relation, string $edad) => $this->aplicarEdad($relation, $edad));
        $query->when($filtros['barrio'], fn ($relation, int $id) => $relation->where('barrio_id', $id));
        $query->when($filtros['poblacion'], fn ($relation, string $poblacion) => $this->aplicarPoblacion($relation, $poblacion));
    }

    /**
     * Menores de 18 o mayores de 18 (como el listado «+18»), según la fecha de nacimiento.
     */
    private function aplicarPoblacion($query, string $poblacion)
    {
        $limite = today()->subYears(18)->toDateString();

        return $query->whereNotNull('fecha_nacimiento')
            ->whereDate('fecha_nacimiento', $poblacion === 'mayores18' ? '<=' : '>', $limite);
    }

    private function aplicarEdad($query, string $edad)
    {
        $rangos = [
            '0-5' => [0, 5],
            '6-12' => [6, 12],
            '13-17' => [13, 17],
            '18-21' => [18, 21],
            '22+' => [22, null],
        ];
        [$min, $max] = $rangos[$edad];
        $hoy = today();
        $query->whereDate('fecha_nacimiento', '<=', $hoy->copy()->subYears($min));

        if ($max !== null) {
            $query->whereDate('fecha_nacimiento', '>', $hoy->copy()->subYears($max + 1));
        }

        return $query;
    }

    private function agrupacion(Builder $query, string $campo): array
    {
        return $query->select($campo)->selectRaw('COUNT(*) as total')->groupBy($campo)->orderByDesc('total')->get()->map(fn ($fila) => [
            'nombre' => $fila->{$campo} ?: 'Sin especificar',
            'total' => (int) $fila->total,
        ])->values()->all();
    }

    private function agrupacionIntervenciones(Builder $query): array
    {
        return $query->with('tipo')->get()->groupBy('tipo_intervencion_id')->map(function (Collection $items) {
            return [
                'id' => $items->first()->tipo_intervencion_id,
                'nombre' => $items->first()->tipo?->nombre ?? 'Sin tipo',
                'total' => $items->count(),
            ];
        })->sortByDesc('total')->values()->all();
    }

    private function agrupacionIntervencionesPorProfesional(Builder $query): array
    {
        return $query->with('profesional')->get()
            ->groupBy('profesional_id')
            ->map(fn (Collection $items) => [
                'id' => $items->first()->profesional_id,
                'nombre' => $items->first()->profesional?->name ?? 'Sin profesional',
                'total' => $items->count(),
            ])
            ->sortByDesc('total')
            ->values()
            ->all();
    }

    private function barrios(Builder $legajos): array
    {
        return (clone $legajos)
            ->join('personas', 'personas.id', '=', 'legajos.persona_id')
            ->join('barrios', 'barrios.id', '=', 'personas.barrio_id')
            ->join('localidades', 'localidades.id', '=', 'personas.localidad_id')
            ->where('localidades.nombre', 'like', 'San Nicol%')
            ->select('barrios.id', 'barrios.nombre')
            ->selectRaw('COUNT(DISTINCT legajos.id) as total')
            ->groupBy('barrios.id', 'barrios.nombre')
            ->orderByDesc('total')
            ->orderBy('barrios.nombre')
            ->get()
            ->map(fn ($barrio) => ['id' => $barrio->id, 'nombre' => $barrio->nombre, 'total' => (int) $barrio->total])
            ->values()
            ->all();
    }

    /**
     * Legajos por zona de San Nicolás (Norte, Sur, Oeste, Centro, Delegaciones).
     *
     * @return array<int, array{id: int, nombre: string, total: int}>
     */
    private function zonas(Builder $legajos): array
    {
        return (clone $legajos)
            ->join('personas', 'personas.id', '=', 'legajos.persona_id')
            ->join('barrios', 'barrios.id', '=', 'personas.barrio_id')
            ->join('zonas_barrio', 'zonas_barrio.id', '=', 'barrios.zona_barrio_id')
            ->join('localidades', 'localidades.id', '=', 'personas.localidad_id')
            ->where('localidades.nombre', 'like', 'San Nicol%')
            ->select('zonas_barrio.id', 'zonas_barrio.nombre')
            ->selectRaw('COUNT(DISTINCT legajos.id) as total')
            ->groupBy('zonas_barrio.id', 'zonas_barrio.nombre')
            ->orderByDesc('total')
            ->orderBy('zonas_barrio.nombre')
            ->get()
            ->map(fn ($zona) => ['id' => (int) $zona->id, 'nombre' => $zona->nombre, 'total' => (int) $zona->total])
            ->values()
            ->all();
    }

    /**
     * Datos del mapa por barrio: cada barrio con coordenadas se ubica en su punto central y
     * suma los legajos abiertos en el período y las intervenciones del período de las personas
     * que viven en él. No usa domicilios ni servicios externos.
     *
     * @return array{disponible: bool, mensaje: string, barrios: array<int, array<string, mixed>>}
     */
    private function mapaBarrios(Builder $legajos, Builder $intervenciones): array
    {
        if (! Barrio::query()->whereNotNull('latitud')->whereNotNull('longitud')->exists()) {
            return [
                'disponible' => false,
                'mensaje' => 'Los barrios todavía no tienen coordenadas cargadas.',
                'barrios' => [],
            ];
        }

        $legajosPorBarrio = $this->conteoPorBarrio('legajos', $legajos);
        $intervencionesPorBarrio = $this->conteoPorBarrio('intervenciones', $intervenciones);
        $legajosPorProblematica = $this->conteoPorBarrio('legajos', $legajos, porProblematica: true);
        $intervencionesPorProblematica = $this->conteoPorBarrio('intervenciones', $intervenciones, porProblematica: true);

        $barrios = Barrio::query()
            ->with('zona:id,nombre')
            ->whereNotNull('latitud')
            ->whereNotNull('longitud')
            ->whereIn('id', $legajosPorBarrio->keys()->merge($intervencionesPorBarrio->keys())->unique()->values())
            ->get(['id', 'nombre', 'zona_barrio_id', 'latitud', 'longitud'])
            ->map(function (Barrio $barrio) use ($legajosPorBarrio, $intervencionesPorBarrio, $legajosPorProblematica, $intervencionesPorProblematica): array {
                $problematicas = [];

                foreach ([
                    'legajos' => $legajosPorProblematica->get($barrio->id, collect()),
                    'intervenciones' => $intervencionesPorProblematica->get($barrio->id, collect()),
                ] as $tipo => $filas) {
                    foreach ($filas as $fila) {
                        $problematicas[$fila->problematica_id] ??= [
                            'id' => (int) $fila->problematica_id,
                            'nombre' => $fila->problematica,
                            'legajos' => 0,
                            'intervenciones' => 0,
                        ];
                        $problematicas[$fila->problematica_id][$tipo] = (int) $fila->total;
                    }
                }

                return [
                    'id' => $barrio->id,
                    'nombre' => $barrio->nombre,
                    'zonaId' => $barrio->zona?->id,
                    'zona' => $barrio->zona?->nombre,
                    'latitud' => $barrio->latitud,
                    'longitud' => $barrio->longitud,
                    'legajos' => (int) ($legajosPorBarrio->get($barrio->id)?->first()->total ?? 0),
                    'intervenciones' => (int) ($intervencionesPorBarrio->get($barrio->id)?->first()->total ?? 0),
                    'problematicas' => collect($problematicas)->sortByDesc('legajos')->values()->all(),
                ];
            })
            ->sortByDesc('legajos')
            ->values()
            ->all();

        return [
            'disponible' => true,
            'mensaje' => $barrios === []
                ? 'No hay casos con barrio cargado en el período seleccionado.'
                : 'Cada círculo es un barrio: se ubica en su centro, no en los domicilios.',
            'barrios' => $barrios,
        ];
    }

    /**
     * Cuenta legajos o intervenciones por barrio de San Nicolás con coordenadas, y opcionalmente
     * por problemática vigente del legajo. Agrupado por id de barrio.
     *
     * @param  'legajos'|'intervenciones'  $tipo
     * @return Collection<int|string, Collection<int, object{barrio_id: int, total: int, problematica_id?: int, problematica?: string}>>
     */
    private function conteoPorBarrio(string $tipo, Builder $consulta, bool $porProblematica = false): Collection
    {
        $query = DB::table('legajos as l')
            ->join('personas as p', 'p.id', '=', 'l.persona_id')
            ->join('barrios as b', 'b.id', '=', 'p.barrio_id')
            ->join('localidades as loc', 'loc.id', '=', 'p.localidad_id')
            ->where('loc.nombre', 'like', 'San Nicol%')
            ->whereNotNull('b.latitud')
            ->whereNotNull('b.longitud');

        if ($tipo === 'intervenciones') {
            $query->join('intervenciones as i', 'i.legajo_id', '=', 'l.id')
                ->whereIn('i.id', (clone $consulta)->select('intervenciones.id'));
            $contar = 'i.id';
        } else {
            $query->whereIn('l.id', (clone $consulta)->select('legajos.id'));
            $contar = 'l.id';
        }

        if ($porProblematica) {
            $query->join('legajo_problematica as lp', 'lp.legajo_id', '=', 'l.id')
                ->join('problematicas as pr', 'pr.id', '=', 'lp.problematica_id')
                ->select('b.id as barrio_id', 'pr.id as problematica_id', 'pr.nombre as problematica')
                ->groupBy('b.id', 'pr.id', 'pr.nombre');
        } else {
            $query->select('b.id as barrio_id')->groupBy('b.id');
        }

        return $query
            ->selectRaw("COUNT(DISTINCT {$contar}) as total")
            ->get()
            ->groupBy('barrio_id');
    }

    private function modificacionDates(
        CarbonInterface $desde,
        CarbonInterface $hasta,
        array $filtros,
        array $modulosDisponibles,
    ): Collection {
        $dates = collect()
            ->merge((clone $this->personasBaseQuery($filtros))->whereBetween('actualizado_en', [$desde->startOfDay(), $hasta->endOfDay()])->pluck('actualizado_en'))
            ->merge((clone $this->legajosBaseQuery($filtros))->whereBetween('actualizado_en', [$desde->startOfDay(), $hasta->endOfDay()])->pluck('actualizado_en'))
            ->merge(Intervencion::query()->whereBetween('actualizado_en', [$desde->startOfDay(), $hasta->endOfDay()])->pluck('actualizado_en'))
            ->merge(AuditoriaEvento::query()->where('evento', 'editado')->whereBetween('creado_en', [$desde->startOfDay(), $hasta->endOfDay()])->pluck('creado_en'));

        if (in_array('tareas', $modulosDisponibles, true)) {
            $dates = $dates->merge(
                Tarea::query()
                    ->whereBetween('updated_at', [$desde->startOfDay(), $hasta->endOfDay()])
                    ->pluck('updated_at'),
            );
        }

        if (in_array('agenda', $modulosDisponibles, true)) {
            $dates = $dates->merge(
                AgendaEvento::query()
                    ->whereBetween('updated_at', [$desde->startOfDay(), $hasta->endOfDay()])
                    ->pluck('updated_at'),
            );
        }

        return $dates->filter()->values();
    }

    private function modificacionesTimeline(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        return AuditoriaEvento::query()
            ->where('evento', 'editado')
            ->whereBetween('creado_en', [$desde->startOfDay(), $hasta->endOfDay()])
            ->latest('creado_en')
            ->limit(12)
            ->get()
            ->map(fn (AuditoriaEvento $evento) => [
                'id' => $evento->id,
                'evento' => $evento->evento,
                'fecha' => $evento->creado_en?->toIso8601String(),
                'usuario' => null,
                'tipo' => class_basename((string) $evento->auditable_type),
            ])
            ->values()
            ->all();
    }

    private function resolverFiltros(Request $request): array
    {
        $entero = static fn (string $key): ?int => $request->integer($key) > 0 ? $request->integer($key) : null;
        $edad = (string) $request->query('edad', '');

        return [
            'preset' => in_array($request->query('preset'), ['hoy', 'mes_actual', 'anio_actual', 'personalizado'], true) ? $request->query('preset') : 'mes_actual',
            'comparar' => in_array($request->query('comparar'), ['anterior', 'anio_anterior'], true) ? $request->query('comparar') : 'ninguno',
            'desde' => $request->query('desde'),
            'hasta' => $request->query('hasta'),
            'periodo' => in_array($request->query('periodo'), ['dia', 'mes', 'anio'], true) ? $request->query('periodo') : 'mes',
            'anio' => (int) $request->query('anio', today()->year),
            'mes' => (int) $request->query('mes', today()->month),
            'estado' => in_array($request->query('estado'), ['Abierto', 'Cerrado', 'Archivado'], true) ? $request->query('estado') : null,
            'problematica' => $entero('problematica'),
            'sub_problematica' => $entero('sub_problematica'),
            'profesional' => $entero('profesional'),
            'responsable' => $entero('responsable'),
            'edad' => array_key_exists($edad, ['0-5' => true, '6-12' => true, '13-17' => true, '18-21' => true, '22+' => true]) ? $edad : null,
            'genero' => in_array($request->query('genero'), ['M', 'F', 'X', 'NO_ESPECIFICA'], true) ? $request->query('genero') : null,
            'tipo_intervencion' => $entero('tipo_intervencion'),
            'barrio' => $entero('barrio'),
            'poblacion' => in_array($request->query('poblacion'), ['menores', 'mayores18'], true) ? $request->query('poblacion') : null,
            'tarea_estado' => in_array($request->query('tarea_estado'), ['pendiente', 'en_progreso', 'completada', 'cancelada'], true) ? $request->query('tarea_estado') : null,
            'agenda_estado' => in_array($request->query('agenda_estado'), ['programado', 'realizado', 'cancelado'], true) ? $request->query('agenda_estado') : null,
        ];
    }

    private function resolverRango(Request $request): array
    {
        $hoy = today();
        $preset = $request->query('preset');

        if ($preset === 'hoy') {
            return ['desde' => $hoy->copy()->startOfDay(), 'hasta' => $hoy->copy()->endOfDay()];
        }
        if ($preset === 'anio_actual') {
            return ['desde' => $hoy->copy()->startOfYear(), 'hasta' => $hoy->copy()->endOfDay()];
        }
        if ($preset === 'personalizado' && $request->filled('desde') && $request->filled('hasta')) {
            $desde = Carbon::parse($request->query('desde'))->startOfDay();
            $hasta = Carbon::parse($request->query('hasta'))->endOfDay();

            if ($desde->lessThanOrEqualTo($hasta)) {
                return ['desde' => $desde, 'hasta' => $hasta];
            }
        }

        // Keep the previous periodo/anio/mes links valid for bookmarked views.
        if (! $preset && in_array($request->query('periodo'), ['dia', 'mes', 'anio'], true)) {
            $periodo = $request->query('periodo');
            $anio = max(2020, min((int) $request->query('anio', $hoy->year), $hoy->year));
            $mes = max(1, min((int) $request->query('mes', $hoy->month), 12));

            if ($periodo === 'dia') {
                $desde = Carbon::create($anio, $mes, 1)->startOfDay();
                $hasta = $desde->copy()->endOfMonth()->min($hoy->copy()->endOfDay());

                return ['desde' => $desde, 'hasta' => $hasta];
            }

            if ($periodo === 'anio') {
                return ['desde' => $hoy->copy()->subYears(4)->startOfYear(), 'hasta' => $hoy->copy()->endOfDay()];
            }

            $desde = Carbon::create($anio, 1, 1)->startOfYear();
            $hasta = $desde->copy()->endOfYear()->min($hoy->copy()->endOfDay());

            return ['desde' => $desde, 'hasta' => $hasta];
        }

        return ['desde' => $hoy->copy()->startOfMonth(), 'hasta' => $hoy->copy()->endOfDay()];
    }

    private function rangoComparacion(CarbonInterface $desde, CarbonInterface $hasta, string $tipo): array
    {
        if ($tipo === 'anio_anterior') {
            return ['desde' => $desde->copy()->subYear(), 'hasta' => $hasta->copy()->subYear()];
        }

        $dias = $desde->diffInDays($hasta) + 1;
        $fin = $desde->copy()->subDay()->endOfDay();

        return ['desde' => $fin->copy()->subDays($dias - 1)->startOfDay(), 'hasta' => $fin];
    }

    private function intervalos(CarbonInterface $desde, CarbonInterface $hasta): array
    {
        $dias = $desde->diffInDays($hasta) + 1;
        $intervalos = [];

        if ($dias <= 62) {
            for ($fecha = $desde->copy()->startOfDay(); $fecha->lessThanOrEqualTo($hasta); $fecha = $fecha->addDay()) {
                $intervalos[] = ['key' => $fecha->toDateString(), 'label' => $fecha->format('d/m')];
            }

            return $intervalos;
        }

        if ($dias <= 800) {
            for ($fecha = $desde->copy()->startOfMonth(); $fecha->lessThanOrEqualTo($hasta); $fecha = $fecha->addMonth()) {
                $intervalos[] = ['key' => $fecha->format('Y-m'), 'label' => $fecha->format('M Y')];
            }

            return $intervalos;
        }

        for ($fecha = $desde->copy()->startOfYear(); $fecha->lessThanOrEqualTo($hasta); $fecha = $fecha->addYear()) {
            $intervalos[] = ['key' => $fecha->format('Y'), 'label' => $fecha->format('Y')];
        }

        return $intervalos;
    }

    private function agruparFechas(iterable $fechas, array $intervalos): array
    {
        $totales = collect($intervalos)->mapWithKeys(fn (array $intervalo) => [$intervalo['key'] => 0]);
        $longitud = strlen((string) ($intervalos[0]['key'] ?? ''));

        foreach ($fechas as $fecha) {
            if (! $fecha) {
                continue;
            }

            $fecha = Carbon::parse($fecha);
            $clave = $longitud === 4 ? $fecha->format('Y') : ($longitud === 7 ? $fecha->format('Y-m') : $fecha->toDateString());

            if ($totales->has($clave)) {
                $totales->put($clave, $totales->get($clave) + 1);
            }
        }

        return $totales->values()->all();
    }

    /**
     * Temas que ofrece el selector de la página. «Tipo de intervención» solo en Intervenciones.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function temasDetalle(Request $request): array
    {
        if (! $request->routeIs('estadisticas.legajos', 'estadisticas.intervenciones')) {
            return [];
        }

        $temas = collect(self::TEMAS_DETALLE)
            ->map(fn (array $tema, string $clave): array => ['value' => $clave, 'label' => $tema['titulo']])
            ->values();

        if ($request->routeIs('estadisticas.intervenciones')) {
            $temas->push(['value' => 'tipo_intervencion', 'label' => 'Tipo de intervención']);
        }

        return $temas->all();
    }

    /**
     * Detalle del tema elegido en «Ver en detalle». Solo se calcula en las páginas de Legajos
     * e Intervenciones y cuando viene `detalle` en la URL. El tema reemplaza al filtro general
     * de problemática o subproblemática; el resto de los filtros y el período se mantienen.
     *
     * @return array<string, mixed>|null
     */
    private function detalle(Request $request, CarbonInterface $desde, CarbonInterface $hasta, array $filtros, array $intervalos): ?array
    {
        $pagina = match (true) {
            $request->routeIs('estadisticas.legajos') => 'legajos',
            $request->routeIs('estadisticas.intervenciones') => 'intervenciones',
            default => null,
        };
        $tema = (string) $request->query('detalle', '');

        if ($pagina === null || ! in_array($tema, array_column($this->temasDetalle($request), 'value'), true)) {
            return null;
        }

        $veProfesionales = (bool) $request->user()?->tieneRol('admin', 'coordinador');

        if ($tema === 'tipo_intervencion') {
            $tipo = $request->integer('detalle_tipo') > 0 ? TipoIntervencion::query()->find($request->integer('detalle_tipo')) : null;
            $base = ['tema' => $tema, 'titulo' => $tipo?->nombre ?? 'Tipo de intervención', 'tipo' => $tipo?->id];

            if (! $tipo) {
                return $base + ['disponible' => false, 'mensaje' => 'Elegí un tipo de intervención.'];
            }

            return $base + ['disponible' => true] + $this->detalleIntervenciones(
                $desde,
                $hasta,
                ['tipo_intervencion' => $tipo->id] + $filtros,
                $intervalos,
                $veProfesionales,
                porTipo: false,
            );
        }

        $definicion = self::TEMAS_DETALLE[$tema];
        $base = ['tema' => $tema, 'titulo' => $definicion['titulo'], 'tipo' => null];
        $temaFiltros = $this->filtrosDelTema($definicion);

        if ($temaFiltros === null) {
            return $base + ['disponible' => false, 'mensaje' => 'Este tema no está cargado en las problemáticas del sistema.'];
        }

        $filtrosTema = $temaFiltros + $filtros;

        return $base + ['disponible' => true] + ($pagina === 'legajos'
            ? $this->detalleLegajos($desde, $hasta, $filtrosTema, $intervalos, $veProfesionales, $tema)
            : $this->detalleIntervenciones($desde, $hasta, $filtrosTema, $intervalos, $veProfesionales, porTipo: true));
    }

    /**
     * @param  array{problematica?: string, sub?: string}  $definicion
     * @return array{problematica: int|null, sub_problematica: int|null}|null
     */
    private function filtrosDelTema(array $definicion): ?array
    {
        if (isset($definicion['sub'])) {
            $sub = SubProblematica::query()->where('nombre', $definicion['sub'])->value('id');

            return $sub ? ['problematica' => null, 'sub_problematica' => (int) $sub] : null;
        }

        $problematica = Problematica::query()->where('nombre', $definicion['problematica'])->value('id');

        return $problematica ? ['problematica' => (int) $problematica, 'sub_problematica' => null] : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function detalleLegajos(CarbonInterface $desde, CarbonInterface $hasta, array $filtros, array $intervalos, bool $veProfesionales, string $tema): array
    {
        $activos = $this->legajosActivosQuery($desde, $hasta, $filtros);
        $total = (clone $activos)->count();
        $abiertos = (clone $activos)->where('estado', 'Abierto')->count();
        $aperturas = $this->legajosQuery($desde, $hasta, $filtros);
        $cierres = $this->legajosBaseQuery($filtros)
            ->whereDate('fecha_cierre', '>=', $desde->toDateString())
            ->whereDate('fecha_cierre', '<=', $hasta->toDateString());
        $porSub = $this->desglosePorEstado($activos, 'legajos', 'sub_problematica_id');
        $subs = SubProblematica::query()->whereKey($porSub->keys())->pluck('nombre', 'id');
        $desglose = $porSub
            ->map(fn (object $fila, int|string $id): array => $this->filaDetalle($subs->get($id) ?? 'Sin subproblemática', (int) $fila->total, (int) $fila->abiertos, (int) $id))
            ->sortByDesc('total')
            ->values();

        // Una sola problemática vigente por legajo: lo que no tiene subproblemática queda aparte.
        $sinSub = $total - $desglose->sum('total');

        if ($sinSub > 0 && $tema !== 'intento_suicidio') {
            $desglose->push($this->filaDetalle('Sin subproblemática', $sinSub, $abiertos - $desglose->sum('abiertos')));
        }

        if ($tema === 'medidas_abrigo') {
            $desglose = $desglose
                ->groupBy(fn (array $fila): string => match (true) {
                    $fila['id'] === null => $fila['nombre'],
                    Str::contains(Str::lower(Str::ascii($fila['nombre'])), 'ampliada') => 'Familia ampliada',
                    default => 'Institución',
                })
                ->map(fn (Collection $filas, string $nombre): array => $this->filaDetalle($nombre, $filas->sum('total'), $filas->sum('abiertos')))
                ->sortByDesc('total')
                ->values();
        }

        $personas = Persona::query()
            ->whereIn('id', (clone $activos)->select('legajos.persona_id'));

        return [
            'kpis' => [
                'total' => $total,
                'abiertos' => $abiertos,
                'cerrados' => $total - $abiertos,
                'aperturas' => (clone $aperturas)->count(),
            ],
            'desglose' => $desglose->all(),
            'evolucion' => [
                'aperturas' => $this->agruparFechas((clone $aperturas)->pluck('fecha_apertura'), $intervalos),
                'cierres' => $this->agruparFechas((clone $cierres)->pluck('fecha_cierre'), $intervalos),
            ],
            'edades' => collect(self::RANGOS_EDAD)
                ->map(function (string $nombre, string $rango) use ($desde, $hasta, $filtros): array {
                    $consulta = $this->legajosActivosQuery($desde, $hasta, ['edad' => $rango] + $filtros);
                    $totalRango = (clone $consulta)->count();

                    return $this->filaDetalle($nombre, $totalRango, (clone $consulta)->where('estado', 'Abierto')->count(), $rango);
                })
                ->values()
                ->all(),
            'generos' => (clone $personas)
                ->selectRaw('genero, COUNT(*) as total')
                ->groupBy('genero')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($fila): array => [
                    'nombre' => match ($fila->genero) {
                        'M' => 'Masculino',
                        'F' => 'Femenino',
                        'X' => 'X',
                        default => 'No especifica',
                    },
                    'total' => (int) $fila->total,
                ])
                ->values()
                ->all(),
            'barrios' => $this->barrios($activos),
            'profesionales' => $veProfesionales ? $this->legajosPorProfesional($activos) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detalleIntervenciones(CarbonInterface $desde, CarbonInterface $hasta, array $filtros, array $intervalos, bool $veProfesionales, bool $porTipo): array
    {
        $intervenciones = $this->intervencionesQuery($desde, $hasta, $filtros);
        $total = (clone $intervenciones)->count();
        $enAbiertos = (clone $intervenciones)->whereHas('legajo', fn ($legajo) => $legajo->where('estado', 'Abierto'))->count();
        $legajos = Legajo::query()->whereIn('legajos.id', (clone $intervenciones)->select('legajo_id'));
        $detalle = [
            'kpis' => [
                'total' => $total,
                'legajos' => (clone $legajos)->count(),
                'abiertos' => $enAbiertos,
                'cerrados' => $total - $enAbiertos,
            ],
            'evolucion' => [
                'intervenciones' => $this->agruparFechas((clone $intervenciones)->pluck('fecha_intervencion'), $intervalos),
            ],
            'tipos' => $porTipo ? $this->agrupacionIntervenciones(clone $intervenciones) : null,
            'profesionales' => $veProfesionales ? $this->agrupacionIntervencionesPorProfesional(clone $intervenciones) : null,
            'problematicas' => null,
            'barrios' => null,
        ];

        if (! $porTipo) {
            $porProblematica = $this->desglosePorEstado($intervenciones, 'intervenciones', 'problematica_id');
            $nombres = Problematica::query()->whereKey($porProblematica->keys())->pluck('nombre', 'id');
            $detalle['problematicas'] = $porProblematica
                ->map(fn (object $fila, int|string $id): array => $this->filaDetalle($nombres->get($id) ?? 'Sin problemática', (int) $fila->total, (int) $fila->abiertos, (int) $id))
                ->sortByDesc('total')
                ->values()
                ->all();
            $detalle['barrios'] = $this->barrios($legajos);
        }

        return $detalle;
    }

    /**
     * @return array{id: int|string|null, nombre: string, total: int, abiertos: int, cerrados: int}
     */
    private function filaDetalle(string $nombre, int $total, int $abiertos, int|string|null $id = null): array
    {
        return ['id' => $id, 'nombre' => $nombre, 'total' => $total, 'abiertos' => $abiertos, 'cerrados' => $total - $abiertos];
    }

    /**
     * Legajos por profesional a cargo. Solo se envía a admin y coordinación.
     *
     * @return array<int, array{id: int|null, nombre: string, total: int}>
     */
    private function legajosPorProfesional(Builder $legajos): array
    {
        $filas = (clone $legajos)
            ->reorder()
            ->selectRaw('legajos.profesional_id, COUNT(*) as total')
            ->groupBy('legajos.profesional_id')
            ->get();
        $nombres = User::query()->whereKey($filas->pluck('profesional_id')->filter())->pluck('name', 'id');

        return $filas
            ->map(fn ($fila): array => [
                'id' => $fila->profesional_id,
                'nombre' => $fila->profesional_id ? ($nombres->get($fila->profesional_id) ?? 'Sin profesional') : 'Sin profesional a cargo',
                'total' => (int) $fila->total,
            ])
            ->sortByDesc('total')
            ->values()
            ->all();
    }

    private function problematicaSeleccionada(?int $id): ?array
    {
        if (! $id) {
            return null;
        }

        $problematica = Problematica::query()->find($id);

        return $problematica ? ['id' => $problematica->id, 'nombre' => $problematica->nombre] : null;
    }

    private function descripcionRango(CarbonInterface $desde, CarbonInterface $hasta): string
    {
        if ($desde->isSameDay($hasta)) {
            return $desde->format('d/m/Y');
        }

        return $desde->format('d/m/Y').' al '.$hasta->format('d/m/Y');
    }
}

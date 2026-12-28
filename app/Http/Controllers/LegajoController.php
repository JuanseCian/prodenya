<?php

namespace App\Http\Controllers;

use App\Http\Requests\CambiarProblematicaRequest;
use App\Http\Requests\CerrarLegajoRequest;
use App\Http\Requests\ReabrirLegajoRequest;
use App\Http\Requests\StorePersonaRequest;
use App\Http\Requests\UpdateLegajoRequest;
use App\Models\Acta;
use App\Models\AuditoriaEvento;
use App\Models\Auh;
use App\Models\AuhArchivo;
use App\Models\CasoResponsable;
use App\Models\CoberturaSalud;
use App\Models\CudArchivo;
use App\Models\DerivacionCaso;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\LegajoProblematicaCambio;
use App\Models\MedidaAbrigo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\Provincia;
use App\Models\SubProblematica;
use App\Models\TipoIntervencion;
use App\Models\User;
use App\Models\VinculoFamiliar;
use App\Services\AuhPlanillaService;
use App\Services\CoberturaSaludService;
use App\Services\DerivacionNotificationService;
use App\Services\EntramadosLookupService;
use App\Services\GeneroLookupService;
use App\Services\LegajoEstadisticasExcelService;
use App\Services\LegajoEstadisticasService;
use App\Services\LegajoWordExportService;
use App\Services\Reuna\ReunaPendientesService;
use App\Support\Barrios;
use App\Support\MarcoNormativo;
use App\Support\UbicacionPorNombre;
use App\Support\ValidacionProblematica;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class LegajoController extends Controller
{
    private const NIVELES_RIESGO = ['Bajo', 'Medio', 'Alto', 'Critico'];

    private const INTERVENCIONES_POR_PAGINA = 20;

    private const RANGOS_EDAD = [
        '0-5' => ['label' => '0 a 5 años', 'min' => 0, 'max' => 5],
        '6-12' => ['label' => '6 a 12 años', 'min' => 6, 'max' => 12],
        '13-17' => ['label' => '13 a 17 años', 'min' => 13, 'max' => 17],
        '18-21' => ['label' => '18 a 21 años', 'min' => 18, 'max' => 21],
        '22+' => ['label' => '22 años o más', 'min' => 22, 'max' => null],
    ];

    public function index(Request $request): Response
    {
        return $this->listadoPorEdad($request, false);
    }

    public function mayores18(Request $request): Response
    {
        return $this->listadoPorEdad($request, true);
    }

    private function listadoPorEdad(Request $request, bool $mayores18): Response
    {
        $usuario = $request->user();
        $puedeVerPersona = $usuario->puedeVerSeccionLegajo('persona');
        $puedeVerSituacion = $usuario->puedeVerSeccionLegajo('situacion');
        $buscar = trim((string) $request->query('buscar', ''));
        $digitos = preg_replace('/\D/', '', $buscar);
        $nivel = in_array($request->query('nivel_riesgo'), self::NIVELES_RIESGO, true)
            ? $request->query('nivel_riesgo')
            : null;
        $estado = $request->query('estado') ?: null;
        $numeroLegajo = trim((string) $request->query('numero_legajo', ''));
        $problematicaId = $request->integer('problematica');
        $problematicaId = $problematicaId > 0 ? $problematicaId : null;
        $edad = (string) $request->query('edad', '');
        $edad = array_key_exists($edad, self::RANGOS_EDAD) ? $edad : null;
        $fechaLimite = now()->subYears(18)->toDateString();
        $operadorEdad = $mayores18 ? '<=' : '>';
        $baseQuery = Legajo::query()
            ->whereHas('persona', fn ($persona) => $persona->where('activo', true)
                ->whereNotNull('fecha_nacimiento')
                ->whereDate('fecha_nacimiento', $operadorEdad, $fechaLimite));

        $legajos = (clone $baseQuery)
            ->with(['persona', 'problematicas', 'profesional'])
            ->when($numeroLegajo !== '', fn ($query) => $query->where('numero_legajo', 'like', "%{$numeroLegajo}%"))
            ->when($problematicaId, fn ($query) => $query->whereHas('problematicas', fn ($problematica) => $problematica->whereKey($problematicaId)))
            ->when($edad, fn ($query) => $query->whereHas('persona', fn ($persona) => $this->aplicarRangoEdad($persona, $edad)))
            ->when($buscar !== '', function ($query) use ($buscar, $digitos, $puedeVerPersona, $puedeVerSituacion) {
                $query->where(function ($query) use ($buscar, $digitos, $puedeVerPersona, $puedeVerSituacion) {
                    $query->where('numero_legajo', 'like', "%{$buscar}%");

                    if ($puedeVerPersona) {
                        $query->orWhereHas('persona', fn ($persona) => $persona->where('nombre', 'like', "%{$buscar}%")
                            ->orWhere('apellido', 'like', "%{$buscar}%"));
                    }

                    if ($puedeVerSituacion) {
                        $query->orWhereHas('problematicas', fn ($problematica) => $problematica->where('nombre', 'like', "%{$buscar}%"));
                    }

                    if ($puedeVerPersona && $digitos !== '') {
                        $query->orWhereHas('persona', fn ($persona) => $persona->where('dni', 'like', "%{$digitos}%"));
                    }
                });
            })
            ->when($nivel, fn ($query, $value) => $query->where('nivel_riesgo', $value))
            ->when($estado, fn ($query, $value) => $query->where('estado', $value))
            ->latest('fecha_apertura')
            ->paginate(15)
            ->withQueryString();

        $legajos->through(fn (Legajo $legajo) => $this->filaLegajo($legajo, $usuario));

        return Inertia::render('legajos/index', [
            'legajos' => $legajos,
            'seccion' => $mayores18 ? 'mayores18' : 'legajos',
            'puedeExportarWord' => $usuario->tieneRol('admin', 'coordinador', 'profesional', 'administrativo')
                && collect([
                    'persona',
                    'seguimiento',
                    'situacion',
                    'vinculos',
                    'intervenciones',
                    'derivaciones',
                    'estadisticas',
                ])->every(fn (string $seccion): bool => $usuario->puedeVerSeccionLegajo($seccion)),
            'filtros' => [
                'buscar' => $buscar !== '' ? $buscar : null,
                'numero_legajo' => $numeroLegajo !== '' ? $numeroLegajo : null,
                'problematica' => $problematicaId,
                'edad' => $edad,
                'nivel_riesgo' => $nivel,
                'estado' => $estado,
            ],
            'estados' => (clone $baseQuery)->distinct()->orderBy('estado')->pluck('estado'),
            'problematicas' => Problematica::orderBy('nombre')->get(['id', 'nombre']),
            'edades' => collect(self::RANGOS_EDAD)
                ->map(fn (array $rango, string $valor) => [
                    'value' => $valor,
                    'label' => $rango['label'],
                ])
                ->values()
                ->all(),
            'status' => session('status'),
        ]);
    }

    public function create(Request $request): Response
    {
        $usuario = $request->user();
        $personaPedida = $request->filled('persona');
        // Solo quien ve los datos personales de un legajo puede precargar los de una persona registrada.
        $personaExistente = $personaPedida && $usuario->puedeVerSeccionLegajo('persona')
            ? Persona::query()->sinLegajo()->where('activo', true)->find($request->integer('persona'))
            : null;
        $dniInicial = $request->query('dni');

        return Inertia::render('personas/create', [
            'modoLegajo' => true,
            'personaExistente' => $personaExistente ? $this->datosPersonaExistente($personaExistente, $usuario) : null,
            'avisoPersona' => $personaPedida && $personaExistente === null
                ? 'La persona elegida no está disponible: puede que ya tenga un legajo. Completá los datos o buscala desde Legajos.'
                : null,
            'dniInicial' => is_string($dniInicial) ? mb_substr(preg_replace('/\D/', '', $dniInicial), 0, 10) : '',
            'problematicaOtrosId' => Problematica::idOtros(),
            'motivosSinDni' => Persona::MOTIVOS_SIN_DNI,
            'provincias' => Provincia::orderBy('nombre')->get(['id', 'nombre']),
            'problematicas' => ValidacionProblematica::catalogo(),
            'requiereResponsable' => $usuario->tieneRol('administrativo'),
            'responsables' => $usuario->tieneRol('administrativo')
                ? $this->responsablesActivos()
                : [],
        ]);
    }

    /**
     * Personas registradas sin legajo (por ejemplo, un familiar cargado en la red de otro legajo)
     * que coinciden con lo que se está escribiendo al crear un legajo: por DNI, o por apellido y
     * nombre (y fecha de nacimiento, si las dos la tienen).
     *
     * Devuelve lo mínimo para reconocerla; los datos completos se cargan recién al elegirla.
     */
    public function coincidencias(Request $request): JsonResponse
    {
        $usuario = $request->user();

        if (! $usuario->puedeVerSeccionLegajo('persona')) {
            return response()->json([]);
        }

        $filtros = $request->validate([
            'dni' => ['nullable', 'string', 'max:20'],
            'apellido' => ['nullable', 'string', 'max:100'],
            'nombre' => ['nullable', 'string', 'max:100'],
            'fecha_nacimiento' => ['nullable', 'date'],
        ]);
        $dni = preg_replace('/\D/', '', $filtros['dni'] ?? '');
        $apellido = trim($filtros['apellido'] ?? '');
        $nombre = trim($filtros['nombre'] ?? '');
        $fechaNacimiento = $filtros['fecha_nacimiento'] ?? null;
        $porDni = strlen($dni) >= 7;
        $porNombre = mb_strlen($apellido) >= 2 && mb_strlen($nombre) >= 2;

        if (! $porDni && ! $porNombre) {
            return response()->json([]);
        }

        $personas = Persona::query()
            ->sinLegajo()
            ->where('activo', true)
            ->where(function ($query) use ($porDni, $dni, $porNombre, $apellido, $nombre, $fechaNacimiento) {
                if ($porDni) {
                    $query->orWhere('dni', $dni);
                }

                if ($porNombre) {
                    $query->orWhere(fn ($porNombreYFecha) => $porNombreYFecha
                        ->where('apellido', $apellido)
                        ->where('nombre', $nombre)
                        // Un homónimo con otro DNI no es la misma persona.
                        ->when($porDni, fn ($conDni) => $conDni->whereNull('dni'))
                        ->when($fechaNacimiento, fn ($conFecha) => $conFecha->where(fn ($fecha) => $fecha
                            ->whereNull('fecha_nacimiento')
                            ->orWhereDate('fecha_nacimiento', $fechaNacimiento))));
                }
            })
            ->limit(5)
            ->get();
        $redes = $this->puedeVerVinculos($usuario) ? $this->redesFamiliares($personas) : [];

        return response()->json($personas->map(fn (Persona $persona): array => [
            'id' => $persona->id,
            'nombre' => $persona->nombre,
            'apellido' => $persona->apellido,
            // Solo los últimos dígitos: alcanza para reconocerla sin exponer el documento completo.
            'dni' => $persona->dni ? '…'.substr($persona->dni, -3) : '',
            'edad' => $persona->edad,
            'red_familiar' => $redes[$persona->id] ?? [],
        ])->values());
    }

    /**
     * La red familiar solo la ven los roles que ven la sección de vínculos de un legajo.
     */
    private function puedeVerVinculos(User $usuario): bool
    {
        return $usuario->tieneRol('admin', 'coordinador', 'profesional', 'administrativo')
            && $usuario->puedeVerSeccionLegajo('vinculos');
    }

    /**
     * Vínculos activos de cada persona, vistos desde ella, en una sola consulta.
     *
     * @param  Collection<int, Persona>  $personas
     * @return array<int, list<array{tipo: string, persona: string, numero_legajo: ?string}>>
     */
    private function redesFamiliares(Collection $personas): array
    {
        $ids = $personas->map(fn (Persona $persona): int => (int) $persona->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $redes = [];

        VinculoFamiliar::query()
            ->with(['persona.legajos', 'personaRelacionada.legajos'])
            ->whereNull('desvinculado_en')
            ->where(fn ($query) => $query->whereIn('persona_id', $ids)->orWhereIn('persona_relacionada_id', $ids))
            ->get()
            ->each(function (VinculoFamiliar $vinculo) use ($ids, &$redes): void {
                foreach ([(int) $vinculo->persona_id, (int) $vinculo->persona_relacionada_id] as $personaId) {
                    if (! in_array($personaId, $ids, true)) {
                        continue;
                    }

                    $otraPersona = $vinculo->persona_id === $personaId ? $vinculo->personaRelacionada : $vinculo->persona;

                    if ($otraPersona !== null) {
                        $redes[$personaId][] = [
                            'tipo' => $vinculo->tipoDesde($personaId),
                            'persona' => "{$otraPersona->apellido}, {$otraPersona->nombre}",
                            'numero_legajo' => $otraPersona->legajos->first()?->numero_legajo,
                        ];
                    }
                }
            });

        return $redes;
    }

    /**
     * Datos de una persona ya registrada para precargar el alta de su legajo, con la red
     * familiar de la que ya forma parte (vista desde ella) si el usuario puede verla.
     *
     * @return array<string, mixed>
     */
    private function datosPersonaExistente(Persona $persona, User $usuario): array
    {
        $persona->loadMissing('localidad', 'barrio');
        // Contacto y observaciones de un familiar solo los ve quien ve la red familiar en el legajo.
        $veFamilia = $this->puedeVerVinculos($usuario);

        return [
            'id' => $persona->id,
            'nombre' => $persona->nombre,
            'apellido' => $persona->apellido,
            'dni' => (string) ($persona->dni ?? ''),
            'motivo_sin_dni' => (string) ($persona->motivo_sin_dni ?? ''),
            'fecha_nacimiento' => $persona->fecha_nacimiento?->toDateString() ?? '',
            'edad' => $persona->edad,
            'genero' => $persona->genero ?? 'NO_ESPECIFICA',
            'telefono' => (string) ($persona->telefono ?? ''),
            'email' => $veFamilia ? (string) ($persona->email ?? '') : '',
            'direccion_calle' => (string) ($persona->direccion_calle ?? ''),
            'direccion_numero' => (string) ($persona->direccion_numero ?? ''),
            'direccion_piso_depto' => (string) ($persona->direccion_piso_depto ?? ''),
            'provincia_id' => $persona->localidad?->provincia_id ? (string) $persona->localidad->provincia_id : '',
            'localidad_id' => $persona->localidad_id ? (string) $persona->localidad_id : '',
            'barrio_id' => $persona->barrio_id ? (string) $persona->barrio_id : '',
            'observaciones' => $veFamilia ? (string) ($persona->observaciones ?? '') : '',
            'red_familiar' => $veFamilia
                ? ($this->redesFamiliares(collect([$persona]))[$persona->id] ?? [])
                : [],
        ];
    }

    /**
     * Datos para abrir el legajo sobre una persona ya registrada: la identidad (nombre, apellido y,
     * si ya los tenía, DNI y fecha de nacimiento) no cambia, y un dato vacío no borra uno cargado.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function datosPersonaReutilizada(Persona $persona, array $datos): array
    {
        $nuevos = array_filter($this->datosPersonales($datos), fn (mixed $valor): bool => filled($valor));

        unset($nuevos['nombre'], $nuevos['apellido']);

        if (filled($persona->dni)) {
            unset($nuevos['dni'], $nuevos['motivo_sin_dni']);
        } elseif (filled($nuevos['dni'] ?? null)) {
            $nuevos['motivo_sin_dni'] = null;
        }

        if ($persona->fecha_nacimiento !== null) {
            unset($nuevos['fecha_nacimiento']);
        }

        return $nuevos;
    }

    public function store(StorePersonaRequest $request, EntramadosLookupService $entramados)
    {
        $datos = $request->validated();

        try {
            $legajo = DB::transaction(function () use ($datos, $request) {
                // Si ya estaba registrada (por ejemplo, como familiar en otra red), se usa la misma
                // persona: así conserva sus vínculos familiares.
                if (filled($datos['persona_id'] ?? null)) {
                    // Se bloquea la fila para que dos altas simultáneas no abran dos legajos.
                    $persona = Persona::query()->lockForUpdate()->findOrFail($datos['persona_id']);

                    if ($persona->legajos()->exists()) {
                        throw ValidationException::withMessages(['persona_id' => 'Esta persona ya tiene un legajo.']);
                    }

                    $persona->update($this->datosPersonaReutilizada($persona, $datos));
                } else {
                    $persona = Persona::create($this->datosPersonales($datos));
                }
                $profesionalId = $request->user()->tieneRol('administrativo')
                    ? (int) $datos['legajo_profesional_id']
                    : $request->user()->id;
                $legajo = Legajo::crearConNumeroUnico($persona, $this->datosLegajo($datos, $profesionalId));
                $legajo->asignarProblematica(
                    (int) $datos['legajo_problematica_id'],
                    isset($datos['legajo_sub_problematica_id']) ? (int) $datos['legajo_sub_problematica_id'] : null,
                    $datos['legajo_problematica_otros'] ?? null,
                );
                CasoResponsable::create([
                    'legajo_id' => $legajo->id,
                    'usuario_id' => $profesionalId,
                    'asignado_por' => $request->user()->id,
                    'es_principal' => true,
                    'activo' => true,
                    'asignado_en' => now(),
                ]);

                return $legajo->fresh();
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors([
                'general' => config('app.debug')
                    ? 'No se pudo guardar: '.$e->getMessage()
                    : 'No se pudo crear el legajo. Intentá nuevamente; si el problema continúa, avisá al administrador.',
            ]);
        }

        $vinculoEntramados = filled($datos['entramados_legajo_id'] ?? null)
            ? $this->vincularAlCrear($legajo, (int) $datos['entramados_legajo_id'], $entramados)
            : null;

        Inertia::flash('toast', [
            'type' => $vinculoEntramados === false ? 'warning' : 'success',
            'title' => 'Legajo creado',
            'message' => collect([
                filled($datos['persona_id'] ?? null)
                    ? "El legajo {$legajo->numero_legajo} quedó abierto y conserva su red familiar."
                    : "El legajo {$legajo->numero_legajo} quedó abierto y listo para trabajar.",
                match ($vinculoEntramados) {
                    true => 'Quedó vinculado con su legajo de Entramados.',
                    false => 'No se pudo vincular con Entramados: podés hacerlo desde el legajo.',
                    null => null,
                },
            ])->filter()->join(' '),
        ]);

        return redirect()->route('legajos.show', $legajo);
    }

    /**
     * Vincula el legajo recién creado con el de Entramados elegido en el alta, verificando
     * en Entramados que sea de la misma persona (mismo DNI).
     */
    private function vincularAlCrear(Legajo $legajo, int $entramadosLegajoId, EntramadosLookupService $entramados): bool
    {
        $legajo->loadMissing('persona');
        $resultado = $entramados->buscarPorDni((string) $legajo->persona?->dni);

        if ($resultado['estado'] !== EntramadosLookupService::ESTADO_ENCONTRADO
            || (int) $resultado['legajo']['id'] !== $entramadosLegajoId) {
            return false;
        }

        $entramados->vincular($legajo, $resultado['legajo']);

        return true;
    }

    /**
     * Al crear un legajo: ¿este DNI ya tiene legajo en Entramados? Devuelve lo necesario para
     * avisar y precargar (datos personales y problemática), sin causas ni intervenciones.
     */
    public function entramadosPorDni(Request $request, EntramadosLookupService $entramados): JsonResponse
    {
        $usuario = $request->user();

        if (! $usuario->puedeVerSeccionLegajo('persona') || ! $usuario->puedeVerSeccionLegajo('situacion')) {
            return response()->json(['estado' => EntramadosLookupService::ESTADO_SIN_LEGAJO]);
        }

        $dni = $request->validate(['dni' => ['required', 'string', 'regex:/^[\d.\s]{7,12}$/']])['dni'];
        $resultado = $entramados->buscarPorDni($dni);
        $legajo = $resultado['legajo'];

        return response()->json([
            'estado' => $resultado['estado'],
            'legajo' => $legajo === null ? null : [
                ...collect($legajo)->only([
                    'id', 'numero', 'url', 'organismo', 'archivado', 'nombre', 'apellido',
                    'fecha_nacimiento', 'telefono', 'direccion', 'problematica', 'sub_problematica',
                ])->all(),
                ...UbicacionPorNombre::resolver($legajo['provincia'] ?? null, $legajo['localidad'] ?? null, $legajo['barrio'] ?? null),
            ],
        ]);
    }

    /**
     * Datos personales de la Dirección de Género para precargar el alta. No devuelve casos:
     * las marcas de víctima o agresor solo se ven dentro del legajo.
     */
    public function generoPorDni(Request $request, GeneroLookupService $genero): JsonResponse
    {
        $usuario = $request->user();

        if (! $usuario->puedeVerSeccionLegajo('persona') || ! $usuario->puedeVerSeccionLegajo('situacion')) {
            return response()->json(['estado' => GeneroLookupService::ESTADO_SIN_REGISTRO, 'persona' => null]);
        }

        $dni = $request->validate(['dni' => ['required', 'string', 'regex:/^[\d.\s]{7,12}$/']])['dni'];
        $resultado = $genero->personaPorDni($dni);

        if ($resultado['persona'] !== null) {
            $persona = $resultado['persona'];
            $resultado['persona'] = [
                ...collect($persona)->except(['provincia', 'localidad', 'barrio'])->all(),
                ...UbicacionPorNombre::resolver($persona['provincia'], $persona['localidad'], $persona['barrio']),
            ];
        }

        AuditoriaEvento::registrar('legajo.genero_consultado_alta', null, null, [
            'dni' => preg_replace('/\D/', '', $dni),
            'estado' => $resultado['estado'],
        ]);

        return response()->json($resultado);
    }

    /**
     * Marcas de la Dirección de Género del niño y de su red familiar. Solo se consultan con la
     * sección «situación»; la red llega vacía a quien no ve «vínculos». La marca de IVE solo
     * llega a admin y coordinación. Cada consulta queda en la auditoría.
     *
     * @param  list<array<string, mixed>>  $vinculos
     * @return array{estado: string, personas: list<array<string, mixed>>}
     */
    private function marcasGenero(Legajo $legajo, User $usuario, array $vinculos, GeneroLookupService $genero): array
    {
        $personas = collect();

        if (filled($legajo->persona?->dni)) {
            $personas->push([
                'rol' => 'Persona del legajo',
                // Sin la sección «persona» no se muestra el nombre, solo el rol.
                'nombre' => $usuario->puedeVerSeccionLegajo('persona')
                    ? "{$legajo->persona->apellido}, {$legajo->persona->nombre}"
                    : 'Persona del legajo',
                'dni' => preg_replace('/\D/', '', (string) $legajo->persona->dni),
            ]);
        }

        foreach ($vinculos as $vinculo) {
            if (filled($vinculo['persona']['dni'] ?? null)) {
                $personas->push([
                    'rol' => ucfirst((string) $vinculo['tipo']),
                    'nombre' => $vinculo['persona']['nombre'],
                    'dni' => preg_replace('/\D/', '', (string) $vinculo['persona']['dni']),
                ]);
            }
        }

        $personas = $personas->unique('dni')->values();
        $resultado = $genero->marcas($personas->pluck('dni')->all());
        $verIve = $usuario->tieneRol('admin', 'coordinador');

        $conMarcas = $personas
            ->map(function (array $persona) use ($resultado, $verIve) {
                $marcas = $resultado['personas'][$persona['dni']] ?? null;

                if ($marcas === null) {
                    return null;
                }

                $victima = (array) ($marcas['victima'] ?? []);
                $masculinidades = (array) ($marcas['agresor']['masculinidades'] ?? []);
                $fila = [
                    'rol' => $persona['rol'],
                    'nombre' => $persona['nombre'],
                    'url' => $marcas['url'] ?? null,
                    'victima' => ['casos' => (int) ($victima['casos'] ?? 0), 'abiertos' => (int) ($victima['abiertos'] ?? 0)],
                    'agresor_genero' => (bool) ($marcas['agresor']['genero'] ?? false),
                    'masculinidades' => ['casos' => (int) ($masculinidades['casos'] ?? 0), 'abiertos' => (int) ($masculinidades['abiertos'] ?? 0)],
                    'ive_menor' => $verIve && ($marcas['ive_menor'] ?? false) === true,
                ];

                $tieneMarcas = $fila['victima']['casos'] > 0 || $fila['agresor_genero']
                    || $fila['masculinidades']['casos'] > 0 || $fila['ive_menor'];

                return $tieneMarcas ? $fila : null;
            })
            ->filter()
            ->values();

        AuditoriaEvento::registrar('legajo.genero_consultado', $legajo, null, [
            'personas_consultadas' => $personas->count(),
            'personas_con_marcas' => $conMarcas->count(),
            'estado' => $resultado['estado'],
        ]);

        return ['estado' => $resultado['estado'], 'personas' => $conMarcas->all()];
    }

    /**
     * Copia en Prodenya la problemática que tiene el legajo en Entramados (se consulta de nuevo,
     * no se confía en lo que manda el navegador). Queda en el historial de problemáticas.
     */
    public function problematicaDesdeEntramados(Request $request, Legajo $legajo, EntramadosLookupService $entramados): RedirectResponse
    {
        abort_unless($request->user()->puedeVerSeccionLegajo('situacion') && $legajo->entramados_legajo_id !== null, 403);

        $resumen = $entramados->resumenPenal($legajo);
        $problematicaId = $resumen['legajo']['problematica']['id'] ?? null;
        $subId = $resumen['legajo']['sub_problematica']['id'] ?? null;

        if ($resumen['estado'] !== EntramadosLookupService::ESTADO_ENCONTRADO || $problematicaId === null) {
            return back()->withErrors(['entramados' => 'No se pudo obtener la problemática de Entramados. Intentá de nuevo en unos minutos.']);
        }

        if (! Problematica::query()->whereKey($problematicaId)->exists()) {
            return back()->withErrors(['entramados' => 'La problemática de Entramados no existe en Prodenya.']);
        }

        $subValida = $subId !== null && SubProblematica::query()->whereKey($subId)->where('problematica_id', $problematicaId)->exists();

        DB::transaction(fn () => $legajo->cambiarProblematica(
            (int) $problematicaId,
            $subValida ? (int) $subId : null,
            null,
            'Actualizada para coincidir con Entramados.',
            today(),
            $request->user(),
        ));

        return back()->with('status', 'Problemática actualizada con la de Entramados.');
    }

    /**
     * ¿La problemática vigente en Prodenya es distinta de la del legajo de Entramados?
     *
     * @param  array<string, mixed>  $resumen
     */
    private function problematicaDistintaDeEntramados(Legajo $legajo, array $resumen): bool
    {
        $enEntramados = $resumen['legajo']['problematica']['id'] ?? null;

        if ($resumen['estado'] !== EntramadosLookupService::ESTADO_ENCONTRADO || $enEntramados === null) {
            return false;
        }

        $vigente = $legajo->problematicaVigente();
        $subEnEntramados = $resumen['legajo']['sub_problematica']['id'] ?? null;

        return $vigente === null
            || (int) $vigente->id !== (int) $enEntramados
            || ($subEnEntramados !== null && (int) $vigente->pivot->sub_problematica_id !== (int) $subEnEntramados);
    }

    public function estadisticas(Request $request, Legajo $legajo, LegajoEstadisticasService $estadisticas): Response
    {
        $usuario = $request->user();
        $this->autorizarEstadisticas($usuario);

        return Inertia::render('legajos/estadisticas', [
            'legajo' => $this->datosLegajoEstadisticas($legajo, $usuario),
            'estadisticas' => $estadisticas->calcular($legajo, $usuario),
            'marcoNormativo' => [
                'leyes' => MarcoNormativo::leyes(),
                'leyenda' => MarcoNormativo::leyendaConfidencialidad(),
            ],
        ]);
    }

    /**
     * Descarga las estadísticas del legajo en Excel y deja registrada la descarga en la auditoría del legajo.
     */
    public function exportarEstadisticas(
        Request $request,
        Legajo $legajo,
        LegajoEstadisticasService $estadisticas,
        LegajoEstadisticasExcelService $excel,
    ): BinaryFileResponse {
        $usuario = $request->user();
        $this->autorizarEstadisticas($usuario);

        $ruta = $excel->generar(
            $this->datosLegajoEstadisticas($legajo, $usuario),
            $estadisticas->calcular($legajo, $usuario),
        );
        $legajo->registrarAcceso($usuario, 'Descarga');

        return response()
            ->download($ruta, "estadisticas-legajo-{$legajo->numero_legajo}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }

    private function autorizarEstadisticas(User $usuario): void
    {
        abort_unless($usuario->puedeVerSeccionLegajo('estadisticas'), 403, 'No tenés permiso para ver las estadísticas de este legajo.');
    }

    /**
     * @return array{id: int, numero_legajo: string, nombre: ?string, estado: string, nivel_riesgo: ?string}
     */
    private function datosLegajoEstadisticas(Legajo $legajo, User $usuario): array
    {
        $legajo->loadMissing('persona');
        $puedeVerPersona = $usuario->puedeVerSeccionLegajo('persona');

        return [
            'id' => $legajo->id,
            'numero_legajo' => $legajo->numero_legajo,
            'nombre' => $puedeVerPersona && $legajo->persona ? "{$legajo->persona->apellido}, {$legajo->persona->nombre}" : null,
            'estado' => $legajo->estado,
            'nivel_riesgo' => $usuario->puedeVerSeccionLegajo('situacion') ? $legajo->nivel_riesgo : null,
        ];
    }

    /**
     * Vincula a mano el legajo con uno de Entramados por su número (por ejemplo, si la persona
     * no tiene DNI o el DNI no coincide). Solo para legajos de responsabilidad penal juvenil.
     */
    public function vincularEntramados(Request $request, Legajo $legajo, EntramadosLookupService $entramados): RedirectResponse
    {
        $usuario = $request->user();

        abort_unless(
            $usuario->tieneRol('admin', 'administrativo')
                && $usuario->puedeVerSeccionLegajo('situacion')
                && $legajo->problematicas()->where('nombre', Problematica::NOMBRE_PENAL_JUVENIL)->exists(),
            403,
        );

        $datos = $request->validate(
            ['numero_entramados' => ['required', 'string', 'max:50']],
            ['numero_entramados.required' => 'Ingresá el número de legajo de Entramados.'],
        );

        $resultado = $entramados->buscarPorNumero($datos['numero_entramados']);

        if ($resultado['estado'] !== EntramadosLookupService::ESTADO_ENCONTRADO) {
            throw ValidationException::withMessages(['numero_entramados' => match ($resultado['estado']) {
                EntramadosLookupService::ESTADO_SIN_LEGAJO => 'No hay un legajo con ese número en Entramados.',
                default => 'No se pudo consultar Entramados. Intentá de nuevo en unos minutos.',
            }]);
        }

        $entramados->vincular($legajo, $resultado['legajo']);

        return back()->with('status', "Legajo vinculado con Entramados ({$resultado['legajo']['numero']}).");
    }

    public function show(
        Request $request,
        Legajo $legajo,
        CoberturaSaludService $coberturaSaludService,
        EntramadosLookupService $entramadosLookupService,
        GeneroLookupService $generoLookupService,
    ): Response {
        $legajo->load([
            'persona.localidad.provincia',
            'persona.barrio',
            'problematicas',
            'profesional',
            'cerradoPor',
            'derivaciones.destinatario',
            'derivaciones.solicitante',
            'responsablesActivos.usuario.rol',
            'medidasAbrigo.actas',
        ]);
        $usuario = $request->user();
        $secciones = [
            'persona' => $usuario->puedeVerSeccionLegajo('persona'),
            'seguimiento' => $usuario->puedeVerSeccionLegajo('seguimiento'),
            'situacion' => $usuario->puedeVerSeccionLegajo('situacion'),
            'vinculos' => $usuario->tieneRol('admin', 'coordinador', 'profesional', 'administrativo')
                && $usuario->puedeVerSeccionLegajo('vinculos'),
            'intervenciones' => $usuario->puedeVerSeccionLegajo('intervenciones'),
            'derivaciones' => $usuario->puedeVerSeccionLegajo('derivaciones'),
            'medidas_abrigo' => $usuario->puedeVerSeccionLegajo('medidas_abrigo'),
            'auh' => $usuario->puedeVerSeccionLegajo('auh'),
            'estadisticas' => $usuario->puedeVerSeccionLegajo('estadisticas'),
        ];
        $puedeVerVinculos = $secciones['vinculos'];
        // Un legajo cerrado queda en solo lectura: se ve y se descarga, pero no acepta cargas nuevas.
        $abierto = $legajo->estaAbierto();
        $puedeIniciarDerivaciones = $abierto && $secciones['derivaciones'] && (
            $usuario->tieneRol('admin', 'coordinador')
            || ($usuario->tieneRol('profesional') && (int) $legajo->profesional_id === (int) $usuario->id)
        );
        $puedeEditarLegajo = $abierto
            && $usuario->tieneRol('admin', 'administrativo')
            && $secciones['seguimiento']
            && $secciones['situacion'];
        $cudActual = $secciones['persona']
            ? $legajo->cudActual()->with('archivos')->first()
            : null;
        $auhActual = $secciones['auh']
            ? $legajo->auhActual()->with('archivosActivos')->first()
            : null;
        $coberturaActual = $secciones['persona'] && $legajo->persona
            ? $coberturaSaludService->actual($legajo->persona)
            : null;
        $coberturaHistorial = $secciones['persona'] && $legajo->persona
            ? $coberturaSaludService->historial($legajo->persona)
            : collect();
        $vinculos = [];

        if ($puedeVerVinculos) {
            $vinculos = VinculoFamiliar::query()
                ->with(['grupo', 'persona.legajos', 'persona.barrio', 'personaRelacionada.legajos', 'personaRelacionada.barrio'])
                ->whereNull('desvinculado_en')
                ->where(function ($query) use ($legajo) {
                    $query->where('persona_id', $legajo->persona_id)
                        ->orWhere('persona_relacionada_id', $legajo->persona_id);
                })
                ->latest()
                ->get()
                ->map(function (VinculoFamiliar $vinculo) use ($legajo) {
                    $otraPersona = $vinculo->persona_id === $legajo->persona_id
                        ? $vinculo->personaRelacionada
                        : $vinculo->persona;

                    if (! $otraPersona) {
                        return null;
                    }

                    $otroLegajo = $otraPersona->legajos->first();

                    return [
                        'id' => $vinculo->id,
                        'tipo' => $vinculo->tipoDesde($legajo->persona_id),
                        'grupo' => $vinculo->grupo?->nombre,
                        'persona' => [
                            'id' => $otraPersona->id,
                            'nombre' => "{$otraPersona->apellido}, {$otraPersona->nombre}",
                            'apellido' => $otraPersona->apellido,
                            'nombre_propio' => $otraPersona->nombre,
                            'dni' => $otraPersona->dni,
                            'fecha_nacimiento' => $otraPersona->fecha_nacimiento?->toDateString(),
                            'edad' => $otraPersona->edad,
                            'genero' => $otraPersona->genero,
                            'telefono' => $otraPersona->telefono,
                            'direccion_calle' => $otraPersona->direccion_calle,
                            'direccion_numero' => $otraPersona->direccion_numero,
                            'barrio' => $otraPersona->barrio?->nombre,
                            'observaciones' => $otraPersona->observaciones,
                            // Sin legajo propio: familiar registrado externamente.
                            'externo' => $otroLegajo === null,
                            'legajo' => $otroLegajo ? [
                                'id' => $otroLegajo->id,
                                'numero_legajo' => $otroLegajo->numero_legajo,
                            ] : null,
                        ],
                    ];
                })
                ->filter()
                ->values()
                ->all();
        }

        $tienePenalJuvenil = $secciones['situacion']
            && $legajo->problematicas->contains('nombre', Problematica::NOMBRE_PENAL_JUVENIL);
        $muestraEntramados = $secciones['situacion'] && ($tienePenalJuvenil || $legajo->entramados_legajo_id !== null);
        $entramados = $muestraEntramados && $legajo->persona
            ? $entramadosLookupService->resumenPenal($legajo)
            : null;

        if ($entramados !== null) {
            $entramados['problematica_distinta'] = $this->problematicaDistintaDeEntramados($legajo, $entramados);
        }

        return Inertia::render('legajos/show', [
            'legajo' => [
                'id' => $legajo->id,
                'numero_legajo' => $legajo->numero_legajo,
                'nivel_riesgo' => $secciones['situacion'] ? $legajo->nivel_riesgo : null,
                'estado' => $secciones['seguimiento'] ? $legajo->estado : null,
                'origen_derivacion' => $secciones['seguimiento'] ? $legajo->origen_derivacion : null,
                'observaciones' => $secciones['situacion'] ? $legajo->observaciones : null,
                'fecha_apertura' => $secciones['seguimiento'] ? $legajo->fecha_apertura?->format('d/m/Y') : null,
                'fecha_cierre' => $secciones['seguimiento'] ? $legajo->fecha_cierre?->format('d/m/Y') : null,
                'motivo_cierre' => $secciones['seguimiento'] ? $legajo->motivo_cierre : null,
                'cerrado_por' => $secciones['seguimiento'] ? $legajo->cerradoPor?->name : null,
                'profesional' => $secciones['seguimiento'] ? $legajo->profesional?->name : null,
                'profesional_avatar' => $secciones['seguimiento'] ? $legajo->profesional?->avatar : null,
                'problematicas' => $secciones['situacion']
                    ? $legajo->problematicas->map(fn (Problematica $problematica) => $problematica->etiquetaEnLegajo())->values()
                    : [],
                'problematica' => $secciones['situacion'] ? $this->problematicaVigente($legajo) : null,
                'historial_problematica' => $secciones['situacion'] ? $this->historialProblematica($legajo) : [],
                'tiene_penal_juvenil' => $tienePenalJuvenil,
                'persona' => $secciones['persona'] ? [
                    'id' => $legajo->persona->id,
                    'nombre_completo' => "{$legajo->persona->apellido}, {$legajo->persona->nombre}",
                    'dni' => $legajo->persona->dni,
                    'motivo_sin_dni' => Persona::MOTIVOS_SIN_DNI[$legajo->persona->motivo_sin_dni] ?? null,
                    'edad' => $legajo->persona->fecha_nacimiento?->age,
                    'ubicacion' => [
                        'provincia_id' => $legajo->persona->localidad?->provincia_id,
                        'provincia' => $legajo->persona->localidad?->provincia?->nombre,
                        'localidad_id' => $legajo->persona->localidad_id,
                        'localidad' => $legajo->persona->localidad?->nombre,
                        'barrio_id' => $legajo->persona->barrio_id,
                        'barrio' => $legajo->persona->barrio?->nombre,
                        'direccion_calle' => $legajo->persona->direccion_calle,
                        'direccion_numero' => $legajo->persona->direccion_numero,
                        'direccion_piso_depto' => $legajo->persona->direccion_piso_depto,
                    ],
                ] : null,
            ],
            'secciones' => $secciones,
            'provincias' => $puedeEditarLegajo && $secciones['persona']
                ? Provincia::orderBy('nombre')->get(['id', 'nombre'])
                : [],
            'puedeGestionarCud' => $abierto && ($usuario->esAdmin() || $usuario->tieneRol('coordinador')),
            'cud' => $cudActual ? [
                'id' => $cudActual->id,
                'numero_cud' => $cudActual->numero_cud,
                'fecha_vigencia' => $cudActual->fecha_vigencia?->toDateString(),
                'fecha_vencimiento' => $cudActual->fecha_vencimiento?->toDateString(),
                'observaciones' => $cudActual->observaciones,
                'estado' => $cudActual->estado(),
                'archivos' => $cudActual->archivos
                    ->where('activo', true)
                    ->map(fn (CudArchivo $archivo) => [
                        'id' => $archivo->id,
                        'tipo' => $archivo->tipo,
                        'nombre' => $archivo->nombre_archivo,
                        'mime' => $archivo->mime_type,
                        'tamanio' => $archivo->tamanio_bytes,
                        'descarga_url' => route('legajos.cud.archivos.descargar', [$legajo, $archivo]),
                    ])
                    ->values()
                    ->all(),
            ] : null,
            'coberturaSalud' => $coberturaActual
                ? $coberturaSaludService->resumen($coberturaActual, $legajo)
                : null,
            'coberturaSaludHistorial' => $coberturaHistorial
                ->map(fn (CoberturaSalud $cobertura) => $coberturaSaludService->resumen($cobertura, $legajo))
                ->values()
                ->all(),
            'puedeGestionarCoberturaSalud' => $abierto && $secciones['persona'],
            'medidasAbrigo' => $secciones['medidas_abrigo'] ? $legajo->medidasAbrigo->map(fn (MedidaAbrigo $medida) => [
                'id' => $medida->id,
                'ubicacion' => $medida->ubicacion,
                'ubicacion_label' => MedidaAbrigo::UBICACION_LABELS[$medida->ubicacion] ?? $medida->ubicacion,
                'duracion_dias' => $medida->duracion_dias,
                'fecha_inicio' => $medida->fecha_inicio?->toDateString(),
                'fecha_fin' => $medida->fecha_fin?->toDateString(),
                'estado' => $medida->estado(),
                'dias_restantes' => $medida->diasRestantes(),
                'observaciones' => $medida->observaciones,
                'actas' => $medida->actas->map(fn ($acta) => [
                    'id' => $acta->id,
                    'tipo' => $acta->tipo,
                    'tipo_label' => MedidaAbrigo::ACTA_LABELS[$acta->tipo] ?? $acta->tipo,
                    'nombre' => $acta->nombre_archivo,
                    'tamanio' => $acta->tamanio_bytes,
                    'descarga_url' => route('legajos.medidas-abrigo.actas.descargar', [$legajo, $acta]),
                ])->values()->all(),
            ])->values()->all() : [],
            'puedeGestionarAuh' => $abierto && $secciones['auh'] && $usuario->tieneRol(...Auh::ROLES_GESTION),
            'auh' => $secciones['auh'] ? $this->resumenAuh($legajo, $auhActual) : null,
            'status' => session('status'),
            'usuarioActualId' => $request->user()->id,
            'usuarioActualNombre' => $request->user()->name,
            'puedeGestionarIntervenciones' => $abierto && $secciones['intervenciones'] && $request->user()->tieneRol(...Intervencion::ROLES_GESTION),
            'puedeIniciarDerivaciones' => $puedeIniciarDerivaciones,
            'puedeValorarRechazos' => $secciones['derivaciones'] && $usuario->tieneRol('admin', 'coordinador'),
            'motivosRechazo' => collect(DerivacionCaso::MOTIVOS_RECHAZO)
                ->map(fn (array $motivo, string $codigo) => ['codigo' => $codigo, 'etiqueta' => $motivo['etiqueta']])
                ->values(),
            'puedeEditarLegajo' => $puedeEditarLegajo,
            'puedeVincularEntramados' => $abierto && $muestraEntramados && $request->user()->tieneRol('admin', 'administrativo'),
            'problematicasDisponibles' => $puedeEditarLegajo ? ValidacionProblematica::catalogo() : [],
            'problematicaOtrosId' => $puedeEditarLegajo ? Problematica::idOtros() : null,
            'entramados' => $entramados,
            'genero' => $generoLookupService->configurado() && $secciones['situacion']
                ? Inertia::defer(fn () => $this->marcasGenero($legajo, $usuario, $vinculos, $generoLookupService))
                : null,
            'puedeCambiarEstado' => $puedeCambiarEstado = $usuario->tieneRol(...Legajo::ROLES_CAMBIO_ESTADO)
                && $secciones['seguimiento'],
            'estaAbierto' => $abierto,
            'pendientesAlCerrar' => $abierto && $puedeCambiarEstado ? $legajo->pendientesAlCerrar() : null,
            'puedeExportarWord' => $request->user()->tieneRol('admin', 'coordinador', 'profesional', 'administrativo')
                && collect($secciones)->every(fn (bool $visible): bool => $visible),
            'puedePrepararReuna' => $puedePrepararReuna = $request->user()->tieneRol('admin', 'coordinador', 'profesional', 'administrativo'),
            'reunaPendientes' => $puedePrepararReuna ? count(app(ReunaPendientesService::class)->pendientesDeLegajo($request->user(), $legajo)) : 0,
            'responsablesDisponibles' => $puedeIniciarDerivaciones ? $this->responsablesActivos() : [],
            'puedeVerVinculos' => $puedeVerVinculos,
            'puedeGestionarVinculos' => $abierto && $puedeVerVinculos,
            'vinculos' => $vinculos,
            'tiposVinculo' => $puedeVerVinculos ? VinculoFamiliar::TIPOS : [],
            'barrios' => $puedeVerVinculos ? Barrios::nombres() : [],
            'intervenciones' => $secciones['intervenciones'] ? $this->paginaIntervenciones($legajo, 0)['items'] : [],
            'intervencionesTotal' => $secciones['intervenciones'] ? $legajo->intervenciones()->count() : 0,
            'tiposIntervencion' => $secciones['intervenciones'] ? $this->tiposIntervencionDelLegajo($legajo) : [],
            'responsables' => $secciones['derivaciones'] ? $legajo->responsablesActivos->map(fn ($responsable) => [
                'id' => $responsable->id,
                'usuario_id' => $responsable->usuario_id,
                'nombre' => $responsable->usuario?->name,
                'avatar' => $responsable->usuario?->avatar,
                'profesion' => $responsable->usuario?->profesion,
                'rol' => $responsable->usuario?->rol?->nombre,
                'es_principal' => $responsable->es_principal,
            ])->values() : [],
            'derivaciones' => $secciones['derivaciones'] ? $legajo->derivaciones->map(fn ($derivacion) => [
                'id' => $derivacion->id,
                'estado' => $derivacion->estado,
                'modo' => $derivacion->modo,
                'motivo' => $derivacion->motivo,
                'detalle' => $derivacion->detalle,
                'fecha_limite' => $derivacion->fecha_limite?->toDateString(),
                'creada_en' => $derivacion->created_at?->toIso8601String(),
                'destinatario_id' => $derivacion->destinatario_id,
                'destinatario' => $derivacion->destinatario?->name,
                'solicitante' => $derivacion->solicitante?->name,
                'motivo_rechazo' => $derivacion->textoRechazo(),
                'rechazo_valoracion' => $derivacion->rechazo_valoracion,
            ])->values() : [],
        ]);
    }

    /**
     * Intervenciones del legajo de a {@see self::INTERVENCIONES_POR_PAGINA}, de la más reciente a la más antigua.
     * La pantalla del legajo trae la primera página y "Ver más" pide las siguientes.
     *
     * @return array{items: list<array<string, mixed>>, hay_mas: bool}
     */
    private function paginaIntervenciones(Legajo $legajo, int $desde, ?string $tipo = null): array
    {
        $intervenciones = $legajo->intervenciones()
            ->with(['tipo', 'profesional', 'creadoPor', 'acta'])
            ->when($tipo !== null, fn ($query) => $query->whereHas('tipo', fn ($tipos) => $tipos->where('nombre', $tipo)))
            ->skip($desde)
            ->take(self::INTERVENCIONES_POR_PAGINA + 1)
            ->get();

        return [
            'items' => array_values($intervenciones
                ->take(self::INTERVENCIONES_POR_PAGINA)
                ->map(fn (Intervencion $intervencion): array => $this->filaIntervencion($intervencion))
                ->all()),
            'hay_mas' => $intervenciones->count() > self::INTERVENCIONES_POR_PAGINA,
        ];
    }

    /**
     * @return list<string>
     */
    private function tiposIntervencionDelLegajo(Legajo $legajo): array
    {
        return array_values(TipoIntervencion::query()
            ->whereIn('id', Intervencion::query()->where('legajo_id', $legajo->id)->select('tipo_intervencion_id'))
            ->orderBy('nombre')
            ->pluck('nombre')
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function filaIntervencion(Intervencion $intervencion): array
    {
        return [
            'id' => $intervencion->id,
            'fecha' => $intervencion->fecha_intervencion?->format('d/m/Y'),
            'hora' => $intervencion->hora_intervencion,
            'tipo' => $intervencion->tipo?->nombre,
            'acta' => $intervencion->acta ? [
                'etiqueta' => $intervencion->acta->etiqueta(),
                'firmado' => $intervencion->acta->firmado,
                'requiere_firma' => Acta::firmantesDe($intervencion->acta->tipo) !== [],
                'descarga_url' => route('actas.descargar', $intervencion->acta),
                'vista_url' => route('actas.vista', $intervencion->acta),
                'hoja_url' => route('actas.hoja', $intervencion->acta),
            ] : null,
            'detalle' => $intervencion->detalle,
            'profesional' => $intervencion->profesional?->name,
            'profesional_avatar' => $intervencion->profesional?->avatar,
            'creado_por' => $intervencion->creadoPor?->name,
            'firma_nombre' => $intervencion->firma_nombre,
            'firma_aclaracion' => $intervencion->firma_aclaracion,
            'tiene_firma_responsable' => filled($intervencion->firma_archivo_path),
            'firma_entrevistado_nombre' => $intervencion->firma_entrevistado_nombre,
            'firma_entrevistado_aclaracion' => $intervencion->firma_entrevistado_aclaracion,
            'tiene_firma_entrevistado' => filled($intervencion->firma_entrevistado_archivo_path),
        ];
    }

    /**
     * Página siguiente del historial de intervenciones ("Ver más"), opcionalmente filtrada por tipo.
     */
    public function intervenciones(Request $request, Legajo $legajo): JsonResponse
    {
        $this->authorizeLegajoSection($request->user(), $legajo, 'intervenciones');

        $datos = $request->validate([
            'desde' => ['nullable', 'integer', 'min:0'],
            'tipo' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json($this->paginaIntervenciones($legajo, (int) ($datos['desde'] ?? 0), $datos['tipo'] ?? null));
    }

    public function exportarWord(Request $request, Legajo $legajo, LegajoWordExportService $exportador): BinaryFileResponse
    {
        $this->authorizeCompleteLegajo($request->user(), $legajo);
        $ruta = $exportador->generar($legajo);

        return response()->download($ruta, "legajo-{$legajo->numero_legajo}.docx")->deleteFileAfterSend();
    }

    public function previsualizarWord(Request $request, Legajo $legajo, LegajoWordExportService $exportador): Response
    {
        $this->authorizeCompleteLegajo($request->user(), $legajo);

        return Inertia::render('legajos/word-preview', [
            'legajo' => $exportador->datosPrevisualizacion($legajo),
            'downloadUrl' => route('legajos.exportar-word', $legajo),
        ]);
    }

    public function edit(Request $request, Legajo $legajo): Response
    {
        abort_unless(
            $request->user()->tieneRol('admin', 'administrativo')
                && $request->user()->puedeVerSeccionLegajo('seguimiento')
                && $request->user()->puedeVerSeccionLegajo('situacion'),
            403,
        );

        $legajo->load(['persona', 'problematicas']);

        return Inertia::render('legajos/edit', [
            'legajo' => [
                'id' => $legajo->id,
                'numero_legajo' => $legajo->numero_legajo,
                'persona' => $legajo->persona ? "{$legajo->persona->apellido}, {$legajo->persona->nombre}" : null,
                'nivel_riesgo' => $legajo->nivel_riesgo,
                'origen_derivacion' => $legajo->origen_derivacion,
                'observaciones' => $legajo->observaciones,
                'problematica' => $legajo->problematicaVigente()?->etiquetaEnLegajo(),
            ],
        ]);
    }

    public function update(UpdateLegajoRequest $request, Legajo $legajo)
    {
        $datos = $request->validated();

        try {
            DB::transaction(function () use ($legajo, $datos) {
                $legajo->update([
                    'nivel_riesgo' => $datos['nivel_riesgo'],
                    'origen_derivacion' => $datos['origen_derivacion'],
                    'observaciones' => $datos['observaciones'] ?? null,
                ]);

                if (filled($datos['dni'] ?? null) && $legajo->persona) {
                    $legajo->persona->update(['dni' => $datos['dni'], 'motivo_sin_dni' => null]);
                }

                if (array_key_exists('localidad_id', $datos) && $legajo->persona) {
                    $legajo->persona->update([
                        'localidad_id' => $datos['localidad_id'],
                        'barrio_id' => $datos['barrio_id'] ?? null,
                        'direccion_calle' => $datos['direccion_calle'] ?? null,
                        'direccion_numero' => $datos['direccion_numero'] ?? null,
                        'direccion_piso_depto' => $datos['direccion_piso_depto'] ?? null,
                    ]);
                }
            });
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors([
                'general' => config('app.debug')
                    ? 'No se pudo guardar: '.$e->getMessage()
                    : 'No se pudieron guardar los cambios. Intentá nuevamente; si el problema continúa, avisá al administrador.',
            ]);
        }

        return redirect()->route('legajos.show', $legajo)
            ->with('status', 'El legajo se actualizó correctamente.');
    }

    /**
     * Problemática vigente del legajo, con su subproblemática y la especificación de «Otros».
     *
     * @return array{id: int, nombre: string, sub_problematica_id: int|null, sub_problematica: string|null, detalle: string|null, etiqueta: string}|null
     */
    private function problematicaVigente(Legajo $legajo): ?array
    {
        $problematica = $legajo->problematicaVigente();

        if ($problematica === null) {
            return null;
        }

        $subId = $problematica->pivot->sub_problematica_id;

        return [
            'id' => $problematica->id,
            'nombre' => $problematica->nombre,
            'sub_problematica_id' => $subId,
            'sub_problematica' => $subId ? SubProblematica::withTrashed()->find($subId)?->nombre : null,
            'detalle' => $problematica->pivot->detalle,
            'etiqueta' => $problematica->etiquetaEnLegajo(),
        ];
    }

    /**
     * @return array<int, array{id: int, fecha: string|null, anterior: string|null, nueva: string, motivo: string, registrado_por: string|null}>
     */
    private function historialProblematica(Legajo $legajo): array
    {
        return $legajo->cambiosProblematica()
            ->with(['problematicaAnterior', 'subProblematicaAnterior', 'problematicaNueva', 'subProblematicaNueva', 'registradoPor'])
            ->get()
            ->map(fn (LegajoProblematicaCambio $cambio): array => [
                'id' => $cambio->id,
                'fecha' => $cambio->fecha_cambio?->format('d/m/Y'),
                'anterior' => $cambio->etiquetaAnterior(),
                'nueva' => $cambio->etiquetaNueva(),
                'motivo' => $cambio->motivo,
                'registrado_por' => $cambio->registradoPor?->name,
            ])
            ->all();
    }

    /**
     * Cambia la problemática vigente y deja el cambio registrado en el historial del legajo.
     */
    public function cambiarProblematica(CambiarProblematicaRequest $request, Legajo $legajo): RedirectResponse
    {
        $datos = $request->validated();

        DB::transaction(fn () => $legajo->cambiarProblematica(
            (int) $datos['problematica_id'],
            isset($datos['sub_problematica_id']) ? (int) $datos['sub_problematica_id'] : null,
            $datos['problematica_otros'] ?? null,
            $datos['motivo'],
            Carbon::parse($datos['fecha_cambio']),
            $request->user(),
        ));

        return redirect()->route('legajos.show', $legajo)
            ->with('status', 'La problemática del legajo se actualizó y el cambio quedó registrado.');
    }

    /**
     * Cierra el legajo y cancela sus derivaciones pendientes, avisando a cada destinatario.
     * Las tareas abiertas y la medida de abrigo vigente no se tocan: el diálogo de cierre las informa.
     */
    public function cerrar(CerrarLegajoRequest $request, Legajo $legajo, DerivacionNotificationService $notificador): RedirectResponse
    {
        if (! $legajo->estaAbierto()) {
            return back()->withErrors(['general' => 'El legajo ya está cerrado.']);
        }

        $usuario = $request->user();
        $canceladas = 0;

        try {
            DB::transaction(function () use ($legajo, $request, $usuario, $notificador, &$canceladas): void {
                $legajo->update([
                    'estado' => Legajo::ESTADO_CERRADO,
                    'fecha_cierre' => today(),
                    'motivo_cierre' => $request->validated('motivo_cierre'),
                    'cerrado_por' => $usuario->id,
                ]);

                DerivacionCaso::query()
                    ->where('legajo_id', $legajo->id)
                    ->where('estado', DerivacionCaso::ESTADO_PENDIENTE)
                    ->get()
                    ->each(function (DerivacionCaso $derivacion) use ($usuario, $notificador, &$canceladas): void {
                        $derivacion->marcarCancelada();
                        $notificador->notificarCancelacion($derivacion, $usuario, 'porque se cerró el legajo');
                        $canceladas++;
                    });
            });
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['general' => 'No se pudo cerrar el legajo.']);
        }

        $mensaje = "Legajo {$legajo->numero_legajo} cerrado.";

        if ($canceladas > 0) {
            $mensaje .= $canceladas === 1
                ? ' Se canceló 1 derivación pendiente.'
                : " Se cancelaron {$canceladas} derivaciones pendientes.";
        }

        return back()->with('status', $mensaje);
    }

    public function reabrir(ReabrirLegajoRequest $request, Legajo $legajo): RedirectResponse
    {
        if ($legajo->estaAbierto()) {
            return back()->withErrors(['general' => 'El legajo ya está abierto.']);
        }

        try {
            $legajo->update([
                'estado' => Legajo::ESTADO_ABIERTO,
                'fecha_cierre' => null,
                'motivo_cierre' => null,
                'cerrado_por' => null,
            ]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['general' => 'No se pudo reabrir el legajo.']);
        }

        return back()->with('status', "Legajo {$legajo->numero_legajo} reabierto.");
    }

    private function filaLegajo(Legajo $legajo, User $usuario): array
    {
        $puedeVerPersona = $usuario->puedeVerSeccionLegajo('persona');
        $puedeVerSeguimiento = $usuario->puedeVerSeccionLegajo('seguimiento');
        $puedeVerSituacion = $usuario->puedeVerSeccionLegajo('situacion');

        return [
            'id' => $legajo->id,
            'numero_legajo' => $legajo->numero_legajo,
            'edad' => $puedeVerPersona ? $legajo->persona?->fecha_nacimiento?->age : null,
            'persona' => $puedeVerPersona ? [
                'id' => $legajo->persona?->id,
                'nombre_completo' => $legajo->persona ? "{$legajo->persona->apellido}, {$legajo->persona->nombre}" : null,
                'dni' => $legajo->persona?->dni,
            ] : null,
            'problematicas' => $puedeVerSituacion ? $legajo->problematicas->pluck('nombre')->values() : [],
            'nivel_riesgo' => $puedeVerSituacion ? $legajo->nivel_riesgo : null,
            'estado' => $puedeVerSeguimiento ? $legajo->estado : null,
            'origen_derivacion' => $puedeVerSeguimiento ? $legajo->origen_derivacion : null,
            'profesional' => $puedeVerSeguimiento ? $legajo->profesional?->name : null,
            'fecha_apertura' => $puedeVerSeguimiento ? $legajo->fecha_apertura?->format('d/m/Y') : null,
        ];
    }

    private function aplicarRangoEdad($query, string $edad)
    {
        $rango = self::RANGOS_EDAD[$edad];
        $hoy = now();

        $query->whereDate(
            'fecha_nacimiento',
            '<=',
            $hoy->copy()->subYears($rango['min'])->toDateString(),
        );

        if ($rango['max'] !== null) {
            $query->whereDate(
                'fecha_nacimiento',
                '>',
                $hoy->copy()->subYears($rango['max'] + 1)->toDateString(),
            );
        }

        return $query;
    }

    private function datosPersonales(array $datos): array
    {
        return [
            'nombre' => $datos['nombre'],
            'apellido' => $datos['apellido'],
            'dni' => ! empty($datos['sin_dni']) ? null : $datos['dni'],
            'motivo_sin_dni' => ! empty($datos['sin_dni']) ? $datos['motivo_sin_dni'] : null,
            'fecha_nacimiento' => $datos['fecha_nacimiento'],
            'genero' => $datos['genero'],
            'direccion_calle' => $datos['direccion_calle'] ?? null,
            'direccion_numero' => $datos['direccion_numero'] ?? null,
            'direccion_piso_depto' => $datos['direccion_piso_depto'] ?? null,
            'localidad_id' => $datos['localidad_id'],
            'barrio_id' => $datos['barrio_id'] ?? null,
            'telefono' => $datos['telefono'] ?? null,
            'email' => $datos['email'] ?? null,
            'observaciones' => $datos['observaciones'] ?? null,
        ];
    }

    private function datosLegajo(array $datos, int $profesionalId): array
    {
        return [
            'nivel_riesgo' => $datos['legajo_nivel_riesgo'],
            'origen_derivacion' => $datos['legajo_origen_derivacion'],
            'profesional_id' => $profesionalId,
            'estado' => 'Abierto',
            'observaciones' => $datos['legajo_observaciones'] ?? null,
        ];
    }

    /**
     * @return array{
     *     id: int|null,
     *     tipos: array<string, string>,
     *     planillas: array<int, string>,
     *     planillas_opcionales: array<int, string>,
     *     planillas_medida_abrigo: array<int, string>,
     *     documentacion: array<int, string>,
     *     tipo_otra: string,
     *     firmantes: array<string, array<string, string>>,
     *     formulario: array{datos: array<string, mixed>, personas: array<int, array<string, string>>, barrios: array<int, string>},
     *     archivos: array<int, array<string, mixed>>
     * }
     */
    private function resumenAuh(Legajo $legajo, ?Auh $auh): array
    {
        return [
            'formulario' => app(AuhPlanillaService::class)->datosIniciales($legajo, $auh),
            'id' => $auh?->id,
            'tipos' => Auh::tipoLabels(),
            'planillas' => array_keys(Auh::PLANILLAS),
            'planillas_opcionales' => Auh::PLANILLAS_OPCIONALES,
            'planillas_medida_abrigo' => Auh::PLANILLAS_MEDIDA_ABRIGO,
            'documentacion' => array_keys(Auh::DOCUMENTACION),
            'tipo_otra' => Auh::TIPO_OTRA,
            'firmantes' => Auh::FIRMANTES,
            'archivos' => $auh
                ? $auh->archivosActivos->map(fn (AuhArchivo $archivo) => [
                    'id' => $archivo->id,
                    'tipo' => $archivo->tipo,
                    'descripcion' => $archivo->descripcion,
                    'nombre' => $archivo->nombre_archivo,
                    'tamanio' => $archivo->tamanio_bytes,
                    'subido_en' => $archivo->creado_en?->toDateString(),
                    'firmado' => $archivo->firmado,
                    'firmas' => $archivo->firmas ?? [],
                    'descarga_url' => route('legajos.auh.archivos.descargar', [$legajo, $archivo]),
                    'eliminar_url' => route('legajos.auh.archivos.eliminar', [$legajo, $archivo]),
                ])->values()->all()
                : [],
        ];
    }

    private function responsablesActivos()
    {
        return User::query()
            ->with('rol')
            ->where('activo', true)
            ->where('estado_cuenta', User::ESTADO_APROBADO)
            ->whereHas('rol', fn ($query) => $query->whereIn('nombre', [
                'admin',
                'oficios',
                'coordinador',
                'profesional',
                'administrativo',
                'operador',
            ]))
            ->orderBy('name')
            ->get(['id', 'name', 'profesion', 'rol_id'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'profesion' => $user->profesion,
                'rol' => $user->rol?->nombre,
            ])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\MarcarReunaCargaRequest;
use App\Models\AuditoriaEvento;
use App\Models\Legajo;
use App\Models\ReunaCarga;
use App\Services\ConversorPdfService;
use App\Services\PuntajeService;
use App\Services\Reuna\ReunaDocumento;
use App\Services\Reuna\ReunaDocumentosService;
use App\Services\Reuna\ReunaFichaService;
use App\Services\Reuna\ReunaPendientesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Preparación de legajos y documentos para cargarlos a mano en REUNA, el registro
 * provincial de niñez (no tiene API ni importación), y bandeja de lo pendiente.
 */
class ReunaController extends Controller
{
    public function __construct(
        private readonly ReunaDocumentosService $documentos,
        private readonly ReunaPendientesService $pendientes,
        private readonly PuntajeService $puntaje,
    ) {}

    public function legajo(Request $request, Legajo $legajo, ReunaFichaService $fichas, ConversorPdfService $conversor): Response
    {
        $usuario = $request->user();
        $legajo->loadMissing('persona');
        $documentos = $this->documentos->documentos($legajo, $usuario);
        $marcas = $this->pendientes->marcas([
            ['tipo' => 'legajo', 'id' => $legajo->id],
            ...$documentos->map(fn (ReunaDocumento $documento) => ['tipo' => $documento->tipo, 'id' => $documento->id])->all(),
        ]);
        $pendientes = $this->pendientes->pendientesDeLegajo($usuario, $legajo);

        AuditoriaEvento::registrar('reuna.ficha_vista', $legajo);

        return Inertia::render('legajos/reuna', [
            'legajo' => [
                'id' => $legajo->id,
                'numero' => $legajo->numero_legajo,
                'persona' => $usuario->puedeVerSeccionLegajo('persona') && $legajo->persona
                    ? trim("{$legajo->persona->apellido}, {$legajo->persona->nombre}", ', ')
                    : null,
                'carga' => $marcas["legajo-{$legajo->id}"] ?? null,
                'pendiente' => in_array("legajo-{$legajo->id}", $pendientes, true),
            ],
            'ficha' => $fichas->datos($legajo, $usuario),
            'documentos' => $documentos->map(fn (ReunaDocumento $documento) => [
                'clave' => $documento->clave(),
                'tipo' => $documento->tipo,
                'tipo_etiqueta' => ReunaDocumentosService::TIPOS[$documento->tipo]['etiqueta'],
                'id' => $documento->id,
                'fecha' => $documento->fecha?->toDateString(),
                'titulo' => $documento->titulo,
                'extension' => $documento->extension,
                'es_word' => $documento->esWord(),
                'descarga_url' => route('legajos.reuna.documento', [$legajo, $documento->tipo, $documento->id]),
                'ver_url' => route('legajos.reuna.documento', [$legajo, $documento->tipo, $documento->id, 'ver' => 1]),
                'carga' => $marcas[$documento->clave()] ?? null,
                'pendiente' => in_array($documento->clave(), $pendientes, true),
            ])->values()->all(),
            'tipos' => collect($this->documentos->tiposVisibles($usuario))
                ->map(fn (string $tipo) => ['valor' => $tipo, 'etiqueta' => ReunaDocumentosService::TIPOS[$tipo]['etiqueta']])
                ->values()
                ->all(),
            'conversionPdf' => $conversor->disponible(),
            'puedeMarcar' => $usuario->tieneRol('admin', 'administrativo'),
            'maximoPaquete' => ReunaDocumentosService::MAXIMO_PAQUETE,
            'pendientes' => count($pendientes),
            'fechaCorte' => $this->pendientes->fechaCorte()->toDateString(),
        ]);
    }

    /**
     * Ficha de carga del legajo. Con `?ver=1` se muestra en el navegador en vez de descargarse.
     */
    public function ficha(Request $request, Legajo $legajo): HttpResponse
    {
        $archivo = $this->documentos->entregarFicha($legajo, $request->user());
        $ver = $request->boolean('ver');

        AuditoriaEvento::registrar($ver ? 'reuna.ficha_previsualizada' : 'reuna.ficha_descargada', $legajo, null, ['formato' => $archivo['formato']]);

        return $ver ? $this->documentos->vistaPrevia($archivo) : $this->descarga($archivo);
    }

    /**
     * Un documento del legajo. Con `?ver=1` se muestra en el navegador en vez de descargarse.
     */
    public function documento(Request $request, Legajo $legajo, string $tipo, int $id): HttpResponse
    {
        $this->authorizeLegajoSection($request->user(), $legajo, ReunaDocumentosService::TIPOS[$tipo]['seccion']);

        $documento = $this->documentos->buscar($legajo, $tipo, $id);
        abort_if($documento === null, 404);

        try {
            $archivo = $this->documentos->entregar($legajo, $documento);
        } catch (RuntimeException) {
            abort(404);
        }

        $ver = $request->boolean('ver');

        AuditoriaEvento::registrar($ver ? 'reuna.documento_previsualizado' : 'reuna.documento_descargado', $legajo, null, [
            'tipo' => $tipo,
            'id' => $id,
            'formato' => $archivo['formato'],
        ]);

        if ($ver) {
            return $this->documentos->vistaPrevia($archivo);
        }

        return $this->descarga($archivo, $documento->esWord() && $archivo['formato'] === 'docx');
    }

    public function paquete(Request $request, Legajo $legajo): BinaryFileResponse|RedirectResponse
    {
        $filtros = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'tipos' => ['nullable', 'array'],
            'tipos.*' => ['string', 'in:'.implode(',', array_keys(ReunaDocumentosService::TIPOS))],
        ]);

        $documentos = $this->documentos->documentos(
            $legajo,
            $request->user(),
            filled($filtros['desde'] ?? null) ? Carbon::parse($filtros['desde']) : null,
            filled($filtros['hasta'] ?? null) ? Carbon::parse($filtros['hasta']) : null,
            $filtros['tipos'] ?? null,
        );

        if ($documentos->count() > ReunaDocumentosService::MAXIMO_PAQUETE) {
            return back()->with('status', 'El paquete tiene más de '.ReunaDocumentosService::MAXIMO_PAQUETE.' documentos. Acotá las fechas o los tipos.');
        }

        $paquete = $this->documentos->armarPaquete([
            ['legajo' => $legajo, 'documentos' => $documentos, 'ficha' => true],
        ], $request->user());

        AuditoriaEvento::registrar('reuna.paquete_descargado', $legajo, null, [
            'cantidad' => $paquete['cantidad'],
            'tipos' => $documentos->pluck('tipo')->unique()->values()->all(),
            'en_word' => count($paquete['en_word']),
        ]);

        $numero = ReunaDocumentosService::numeroParaArchivo($legajo);

        return response()
            ->download($paquete['ruta'], "{$numero}_REUNA_".now()->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    public function pendientes(Request $request): Response
    {
        $filtros = $request->validate([
            'estado' => ['nullable', 'in:pendientes,cargados'],
            'tipo' => ['nullable', 'string', 'in:'.implode(',', array_keys(ReunaDocumentosService::TIPOS))],
            'buscar' => ['nullable', 'string', 'max:80'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
        ]);
        $usuario = $request->user();
        $items = $this->pendientes->listar($usuario, $filtros);

        return Inertia::render('reuna/pendientes', [
            'items' => $items,
            'filtros' => [
                'estado' => $filtros['estado'] ?? 'pendientes',
                'tipo' => $filtros['tipo'] ?? '',
                'buscar' => $filtros['buscar'] ?? '',
                'desde' => $filtros['desde'] ?? '',
                'hasta' => $filtros['hasta'] ?? '',
            ],
            'tipos' => collect($this->documentos->tiposVisibles($usuario, incluirLegajo: true))
                ->map(fn (string $tipo) => ['valor' => $tipo, 'etiqueta' => ReunaDocumentosService::TIPOS[$tipo]['etiqueta']])
                ->values()
                ->all(),
            'fechaCorte' => $this->pendientes->fechaCorte()->toDateString(),
            'totalPendientes' => $this->pendientes->contar($usuario),
            'maximoSeleccion' => min(MarcarReunaCargaRequest::MAXIMO_ITEMS, ReunaDocumentosService::MAXIMO_PAQUETE),
        ]);
    }

    /**
     * ZIP con los elementos elegidos en la bandeja, con una carpeta por legajo.
     */
    public function paquetePendientes(Request $request): BinaryFileResponse|RedirectResponse
    {
        $validados = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.ReunaDocumentosService::MAXIMO_PAQUETE],
            'items.*' => ['required', 'string', 'regex:/^[a-z_]+-\d+$/'],
        ]);
        $usuario = $request->user();
        $items = [];

        foreach (array_unique($validados['items']) as $clave) {
            [$tipo, $id] = explode('-', (string) $clave, 2);

            if (isset(ReunaDocumentosService::TIPOS[$tipo])) {
                $items[] = ['tipo' => $tipo, 'id' => (int) $id];
            }
        }

        $legajosPorClave = $this->pendientes->legajosDe($usuario, $items);

        abort_if($legajosPorClave === [], 404);

        $legajos = Legajo::query()->whereKey(array_unique($legajosPorClave))->get()->keyBy('id');
        $grupos = [];

        foreach (collect($legajosPorClave)->groupBy(fn (int $legajoId) => $legajoId, preserveKeys: true) as $legajoId => $claves) {
            $legajo = $legajos->get($legajoId);

            if ($legajo === null) {
                continue;
            }

            $documentos = collect();
            $ficha = false;

            foreach ($claves->keys() as $clave) {
                [$tipo, $id] = explode('-', (string) $clave, 2);

                if ($tipo === 'legajo') {
                    $ficha = true;

                    continue;
                }

                $documento = $this->documentos->buscar($legajo, $tipo, (int) $id);

                if ($documento !== null) {
                    $documentos->push($documento);
                }
            }

            $grupos[] = ['legajo' => $legajo, 'documentos' => $documentos, 'ficha' => $ficha];
        }

        $paquete = $this->documentos->armarPaquete($grupos, $usuario);

        AuditoriaEvento::registrar('reuna.paquete_descargado', null, null, [
            'cantidad' => $paquete['cantidad'],
            'legajos' => count($grupos),
            'en_word' => count($paquete['en_word']),
        ]);

        return response()
            ->download($paquete['ruta'], 'REUNA_pendientes_'.now()->format('Y-m-d_His').'.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    public function marcar(MarcarReunaCargaRequest $request): RedirectResponse
    {
        $usuario = $request->user();
        $legajosPorClave = $this->pendientes->legajosDe($usuario, $request->items());

        if ($legajosPorClave === []) {
            return back()->with('status', 'No se encontró ninguno de los elementos elegidos.');
        }

        $ahora = now();
        $yaCargados = ReunaCarga::query()
            ->where(function ($query) use ($legajosPorClave): void {
                foreach (array_keys($legajosPorClave) as $clave) {
                    [$tipo, $id] = explode('-', $clave, 2);
                    $query->orWhere(fn ($fila) => $fila->where('tipo', $tipo)->where('cargable_id', (int) $id));
                }
            })
            ->get(['tipo', 'cargable_id'])
            ->map(fn (ReunaCarga $carga) => "{$carga->tipo}-{$carga->cargable_id}")
            ->all();

        ReunaCarga::query()->insertOrIgnore(collect($legajosPorClave)
            ->map(function (int $legajoId, string $clave) use ($usuario, $ahora) {
                [$tipo, $id] = explode('-', $clave, 2);

                return [
                    'tipo' => $tipo,
                    'cargable_id' => (int) $id,
                    'legajo_id' => $legajoId,
                    'cargado_por' => $usuario->id,
                    'cargado_en' => $ahora,
                ];
            })
            ->values()
            ->all());

        $legajos = Legajo::query()->whereKey(array_unique($legajosPorClave))->get()->keyBy('id');

        collect($legajosPorClave)
            ->except($yaCargados)
            ->each(function (int $legajoId, string $clave) use ($usuario, $legajos): void {
                [$tipo, $id] = explode('-', $clave, 2);
                $this->puntaje->registrarCargaReuna($usuario, $tipo, (int) $id, $legajos->get($legajoId));
            });
        collect($legajosPorClave)
            ->groupBy(fn (int $legajoId) => $legajoId, preserveKeys: true)
            ->each(fn (Collection $claves, int $legajoId) => AuditoriaEvento::registrar(
                'reuna.marcado',
                $legajos->get($legajoId),
                null,
                ['items' => $claves->keys()->values()->all()],
            ));

        $this->pendientes->olvidarContador($usuario);
        $cantidad = count($legajosPorClave);

        return back()->with('status', $cantidad === 1 ? 'Marcado como cargado en REUNA.' : "{$cantidad} elementos marcados como cargados en REUNA.");
    }

    public function desmarcar(Request $request, string $tipo, int $id): RedirectResponse
    {
        abort_unless($request->user()->tieneRol('admin', 'administrativo'), 403);

        $usuario = $request->user();
        $legajoId = $this->pendientes->legajosDe($usuario, [['tipo' => $tipo, 'id' => $id]])["{$tipo}-{$id}"] ?? null;
        abort_if($legajoId === null, 404);

        $borradas = ReunaCarga::query()->where('tipo', $tipo)->where('cargable_id', $id)->delete();

        if ($borradas > 0) {
            $legajo = Legajo::find($legajoId);
            AuditoriaEvento::registrar('reuna.desmarcado', $legajo, null, ['items' => ["{$tipo}-{$id}"]]);

            if ($legajo) {
                $this->puntaje->revertirCargaReuna($tipo, $id, $legajo);
            }
        }

        $this->pendientes->olvidarContador($usuario);

        return back()->with('status', 'Volvió a quedar pendiente para REUNA.');
    }

    /**
     * @param  array{ruta: string, nombre: string, mime: string, formato: string, temporales: list<string>}  $archivo
     */
    private function descarga(array $archivo, bool $quedoEnWord = false): BinaryFileResponse
    {
        foreach ($archivo['temporales'] as $temporal) {
            if ($temporal !== $archivo['ruta']) {
                @unlink($temporal);
            }
        }

        $headers = ['Content-Type' => $archivo['mime']];

        if ($quedoEnWord) {
            $headers['X-Reuna-Formato'] = 'docx';
        }

        $respuesta = response()->download($archivo['ruta'], $archivo['nombre'], $headers);

        return in_array($archivo['ruta'], $archivo['temporales'], true)
            ? $respuesta->deleteFileAfterSend()
            : $respuesta;
    }
}

<?php

namespace App\Services\Reuna;

use App\Models\Acta;
use App\Models\Auh;
use App\Models\AuhArchivo;
use App\Models\CoberturaSaludArchivo;
use App\Models\CudArchivo;
use App\Models\Documento;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\MedidaAbrigo;
use App\Models\MedidaAbrigoActa;
use App\Models\User;
use App\Services\ConversorPdfService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;
use ZipArchive;

/**
 * Arma los documentos de un legajo para cargarlos a mano en REUNA (el registro
 * provincial de niñez, que no tiene API): los lista según las secciones que ve el
 * usuario, los nombra de forma uniforme y los entrega en PDF cuando LibreOffice
 * está disponible, o en el formato original si no.
 */
class ReunaDocumentosService
{
    private const DISCO = 'local';

    /**
     * Tipos de elemento que se cargan en REUNA. "legajo" es el alta del legajo y se
     * entrega como la ficha de carga; los demás son documentos.
     *
     * @var array<string, array{seccion: string, etiqueta: string, carpeta: string}>
     */
    public const TIPOS = [
        'legajo' => ['seccion' => 'persona', 'etiqueta' => 'Alta del legajo', 'carpeta' => '00_Legajo'],
        'intervencion' => ['seccion' => 'intervenciones', 'etiqueta' => 'Intervención', 'carpeta' => '01_Intervenciones'],
        'adjunto_intervencion' => ['seccion' => 'intervenciones', 'etiqueta' => 'Adjunto de intervención', 'carpeta' => '01_Intervenciones'],
        'acta' => ['seccion' => 'intervenciones', 'etiqueta' => 'Acta', 'carpeta' => '02_Actas'],
        'medida_acta' => ['seccion' => 'medidas_abrigo', 'etiqueta' => 'Medida de abrigo', 'carpeta' => '03_Medidas_de_abrigo'],
        'auh_archivo' => ['seccion' => 'auh', 'etiqueta' => 'AUH', 'carpeta' => '04_AUH'],
        'cud_archivo' => ['seccion' => 'persona', 'etiqueta' => 'CUD', 'carpeta' => '05_CUD'],
        'salud_archivo' => ['seccion' => 'persona', 'etiqueta' => 'Cobertura de salud', 'carpeta' => '06_Salud'],
    ];

    /** Máximo de documentos por paquete ZIP. */
    public const MAXIMO_PAQUETE = 150;

    private bool $conversionDisponible = true;

    public function __construct(
        private readonly ConversorPdfService $conversor,
        private readonly ReunaFichaService $fichas,
    ) {}

    /**
     * Tipos de documento (sin el alta del legajo) que el usuario puede ver.
     *
     * @return list<string>
     */
    public function tiposVisibles(User $usuario, bool $incluirLegajo = false): array
    {
        return array_keys(array_filter(
            self::TIPOS,
            fn (array $tipo, string $clave) => ($incluirLegajo || $clave !== 'legajo')
                && $usuario->puedeVerSeccionLegajo($tipo['seccion']),
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    /**
     * Documentos del legajo que el usuario puede ver, del más reciente al más antiguo.
     *
     * @param  list<string>|null  $tipos
     * @return Collection<int, ReunaDocumento>
     */
    public function documentos(
        Legajo $legajo,
        User $usuario,
        ?CarbonInterface $desde = null,
        ?CarbonInterface $hasta = null,
        ?array $tipos = null,
    ): Collection {
        $visibles = $this->tiposVisibles($usuario);
        $pedidos = $tipos === null ? $visibles : array_values(array_intersect($visibles, $tipos));

        return collect($pedidos)
            ->flatMap(fn (string $tipo) => $this->documentosDeTipo($legajo, $tipo))
            ->filter(fn (ReunaDocumento $documento) => $this->dentroDelRango($documento->fecha, $desde, $hasta))
            ->sortByDesc(fn (ReunaDocumento $documento) => $documento->fecha?->timestamp ?? 0)
            ->values();
    }

    /**
     * Un documento puntual del legajo, o null si no existe o es de otro legajo.
     */
    public function buscar(Legajo $legajo, string $tipo, int $id): ?ReunaDocumento
    {
        if ($tipo === 'legajo' || ! isset(self::TIPOS[$tipo])) {
            return null;
        }

        return $this->documentosDeTipo($legajo, $tipo, $id)->first();
    }

    /**
     * Nombre uniforme para REUNA: NUMERO_AAAA-MM-DD_Tipo_detalle.ext
     */
    public function nombreArchivo(Legajo $legajo, ReunaDocumento $documento, string $extension): string
    {
        $partes = [
            self::numeroParaArchivo($legajo),
            $documento->fecha?->format('Y-m-d') ?? 'sin-fecha',
            Str::studly(Str::slug(self::TIPOS[$documento->tipo]['etiqueta'], ' ')),
            Str::limit(Str::slug($documento->titulo, '-'), 60, ''),
        ];

        return implode('_', array_filter($partes)).".{$extension}";
    }

    /**
     * Archivo listo para entregar: PDF si se pudo convertir, si no el original.
     * Los archivos temporales (generados o convertidos de uno generado) se borran
     * después de enviarlos.
     *
     * @return array{ruta: string, nombre: string, mime: string, formato: string, temporales: list<string>}
     */
    public function entregar(Legajo $legajo, ReunaDocumento $documento): array
    {
        $temporales = [];
        $ruta = $documento->ruta;

        if ($documento->seGenera()) {
            $ruta = $this->generarFichaIntervencion($legajo, $documento->id);
            $temporales[] = $ruta;
        }

        $disco = Storage::disk(self::DISCO);

        if ($ruta === null || ! $disco->exists($ruta)) {
            throw new RuntimeException('El archivo del documento no está disponible.');
        }

        $extension = $documento->extension;

        if ($documento->esWord()) {
            $pdf = $this->convertir($ruta);

            if ($pdf !== null) {
                if ($documento->seGenera()) {
                    $temporales[] = $pdf;
                }
                $ruta = $pdf;
                $extension = 'pdf';
            }
        }

        return [
            'ruta' => $disco->path($ruta),
            'nombre' => $this->nombreArchivo($legajo, $documento, $extension),
            'mime' => $this->mime($extension),
            'formato' => $extension,
            'temporales' => array_map(fn (string $temporal) => $disco->path($temporal), $temporales),
        ];
    }

    /**
     * Ficha de carga del legajo en PDF (o Word si no se puede convertir).
     *
     * @return array{ruta: string, nombre: string, mime: string, formato: string, temporales: list<string>}
     */
    public function entregarFicha(Legajo $legajo, User $usuario): array
    {
        $disco = Storage::disk(self::DISCO);
        $ruta = $this->guardarWord($this->fichas->documentoWord($legajo, $usuario), 'ficha');
        $temporales = [$ruta];
        $extension = 'docx';
        $pdf = $this->convertir($ruta);

        if ($pdf !== null) {
            $temporales[] = $pdf;
            $ruta = $pdf;
            $extension = 'pdf';
        }

        $numero = self::numeroParaArchivo($legajo);

        return [
            'ruta' => $disco->path($ruta),
            'nombre' => "{$numero}_Ficha_REUNA.{$extension}",
            'mime' => $this->mime($extension),
            'formato' => $extension,
            'temporales' => array_map(fn (string $temporal) => $disco->path($temporal), $temporales),
        ];
    }

    /**
     * Arma un ZIP con la ficha y los documentos de uno o varios legajos. Con varios,
     * cada legajo va en su propia carpeta.
     *
     * @param  list<array{legajo: Legajo, documentos: Collection<int, ReunaDocumento>, ficha: bool}>  $grupos
     * @return array{ruta: string, en_word: list<string>, cantidad: int}
     */
    public function armarPaquete(array $grupos, User $usuario): array
    {
        $ruta = tempnam(sys_get_temp_dir(), 'reuna_');

        if ($ruta === false) {
            throw new RuntimeException('No se pudo crear el paquete.');
        }

        $zip = new ZipArchive;

        if ($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el paquete.');
        }

        $variosLegajos = count($grupos) > 1;
        $enWord = [];
        $listado = [];
        $cantidad = 0;
        $temporales = [];

        try {
            foreach ($grupos as $grupo) {
                $legajo = $grupo['legajo'];
                $base = $variosLegajos ? self::numeroParaArchivo($legajo).'/' : '';

                if ($grupo['ficha']) {
                    $ficha = $this->entregarFicha($legajo, $usuario);
                    $temporales = [...$temporales, ...$ficha['temporales']];
                    $nombre = $base.'00_Ficha_REUNA.'.$ficha['formato'];
                    $zip->addFile($ficha['ruta'], $nombre);
                    $listado[] = $nombre;
                    $cantidad++;

                    if ($ficha['formato'] === 'docx') {
                        $enWord[] = $nombre;
                    }
                }

                foreach ($grupo['documentos'] as $documento) {
                    try {
                        $archivo = $this->entregar($legajo, $documento);
                    } catch (RuntimeException) {
                        $listado[] = $base.self::TIPOS[$documento->tipo]['carpeta'].'/'.$this->nombreArchivo($legajo, $documento, $documento->extension).' (no disponible)';

                        continue;
                    }

                    $temporales = [...$temporales, ...$archivo['temporales']];
                    $nombre = $base.self::TIPOS[$documento->tipo]['carpeta'].'/'.$archivo['nombre'];
                    $zip->addFile($archivo['ruta'], $nombre);
                    $listado[] = $nombre;
                    $cantidad++;

                    if ($documento->esWord() && $archivo['formato'] === 'docx') {
                        $enWord[] = $nombre;
                    }
                }
            }

            $zip->addFromString('LEEME.txt', $this->leeme($listado, $enWord));
            $zip->close();
        } finally {
            foreach ($temporales as $temporal) {
                @unlink($temporal);
            }
        }

        return ['ruta' => $ruta, 'en_word' => $enWord, 'cantidad' => $cantidad];
    }

    /**
     * Número de legajo apto para nombres de archivo: sin acentos ni espacios, en
     * mayúsculas como figura en el legajo (GAR-LUZ-000).
     */
    public static function numeroParaArchivo(Legajo $legajo): string
    {
        $numero = trim((string) preg_replace('/[^A-Za-z0-9-]+/', '-', Str::ascii((string) $legajo->numero_legajo)), '-');

        return $numero !== '' ? $numero : "legajo-{$legajo->id}";
    }

    /**
     * Respuesta para ver un documento en el navegador, sin descargarlo: un PDF o una imagen
     * se muestran tal cual; un Word se pasa a HTML; otros formatos muestran un aviso. Borra
     * los archivos temporales y no deja que la página cargue nada externo ni ejecute scripts.
     *
     * @param  array{ruta: string, nombre: string, mime: string, formato: string, temporales: list<string>}  $archivo
     */
    public function vistaPrevia(array $archivo): SymfonyResponse
    {
        $seguridad = [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];
        $temporales = $archivo['temporales'];
        $borrarTemporales = function () use ($temporales): void {
            foreach ($temporales as $temporal) {
                @unlink($temporal);
            }
        };

        if (in_array($archivo['formato'], ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true)) {
            foreach ($temporales as $temporal) {
                if ($temporal !== $archivo['ruta']) {
                    @unlink($temporal);
                }
            }

            $respuesta = response()->file($archivo['ruta'], $seguridad + [
                'Content-Type' => $archivo['mime'],
                'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $archivo['nombre'], Str::ascii($archivo['nombre'])),
            ]);

            return in_array($archivo['ruta'], $temporales, true) ? $respuesta->deleteFileAfterSend() : $respuesta;
        }

        $cuerpo = '<p class="aviso">Este formato no se puede ver en el navegador. Descargalo para abrirlo.</p>';

        if ($archivo['formato'] === 'docx') {
            // El lector de PhpWord devuelve el texto todavía escapado como en el XML del Word
            // (`&lt;`, `&amp;`), así que el HTML sale escapado sin activar el escape del escritor,
            // que lo escaparía dos veces. El test de vista previa lo verifica.
            try {
                $cuerpo = IOFactory::createWriter(IOFactory::load($archivo['ruta']), 'HTML')->getContent();
            } catch (Throwable $exception) {
                Log::warning('REUNA: no se pudo previsualizar un Word.', ['error' => $exception->getMessage()]);
                $cuerpo = '<p class="aviso">No se pudo mostrar la vista previa. Descargá el documento para abrirlo.</p>';
            }
        }

        $borrarTemporales();

        return response(self::paginaVistaPrevia($cuerpo), 200, $seguridad + [
            'Content-Type' => 'text/html; charset=UTF-8',
            // Sin scripts ni recursos externos: solo estilos en línea e imágenes embebidas del propio Word.
            'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox",
        ]);
    }

    /**
     * Envuelve el HTML del Word (o un aviso) en una hoja blanca centrada, como una página impresa.
     */
    private static function paginaVistaPrevia(string $contenido): string
    {
        // El escritor HTML de PhpWord devuelve un documento completo: se toma solo el cuerpo y sus estilos.
        $estilos = preg_match_all('#<style[^>]*>.*?</style>#is', $contenido, $coincidencias) ? implode('', $coincidencias[0]) : '';
        $cuerpo = preg_match('#<body[^>]*>(.*)</body>#is', $contenido, $coincidencia) ? $coincidencia[1] : $contenido;

        return '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .$estilos
            .'<style>html{background:#eef2f0}body{box-sizing:border-box;max-width:820px;margin:16px auto;padding:48px 56px;background:#fff;color:#173247;font-family:Arial,sans-serif;font-size:14px;line-height:1.5;box-shadow:0 1px 3px rgba(0,0,0,.12)}'
            .'img{max-width:100%;height:auto}table{max-width:100%;border-collapse:collapse}.aviso{color:#4d5d64;text-align:center;margin:48px 0}'
            .'@media (max-width:640px){body{margin:0;padding:20px 16px;box-shadow:none;font-size:15px}}</style>'
            .'</head><body>'.$cuerpo.'</body></html>';
    }

    public function conversionDisponible(): bool
    {
        return $this->conversionDisponible;
    }

    /**
     * Documentos de un tipo para el legajo (o uno solo si se pasa el id).
     *
     * @return Collection<int, ReunaDocumento>
     */
    private function documentosDeTipo(Legajo $legajo, string $tipo, ?int $id = null): Collection
    {
        return match ($tipo) {
            'intervencion' => Intervencion::query()
                ->where('legajo_id', $legajo->id)
                ->when($id, fn ($query) => $query->whereKey($id))
                ->with(['tipo', 'acta'])
                ->get()
                ->map(fn (Intervencion $intervencion) => new ReunaDocumento(
                    tipo: 'intervencion',
                    id: $intervencion->id,
                    legajoId: $legajo->id,
                    fecha: $intervencion->fecha_intervencion,
                    titulo: $intervencion->acta?->etiqueta() ?? ($intervencion->tipo->nombre ?? 'Intervención'),
                    ruta: $intervencion->acta && Storage::disk(self::DISCO)->exists((string) $intervencion->acta->ruta_archivo)
                        ? $intervencion->acta->ruta_archivo
                        : null,
                    extension: $intervencion->acta
                        ? $this->extension($intervencion->acta->nombre_archivo, 'docx')
                        : 'docx',
                )),
            'adjunto_intervencion' => Documento::query()
                ->whereNotNull('intervencion_id')
                ->where('activo', true)
                ->whereIn('intervencion_id', Intervencion::query()->select('id')->where('legajo_id', $legajo->id))
                ->when($id, fn ($query) => $query->whereKey($id))
                ->get()
                ->map(fn (Documento $adjunto) => new ReunaDocumento(
                    tipo: 'adjunto_intervencion',
                    id: $adjunto->id,
                    legajoId: $legajo->id,
                    fecha: $adjunto->fecha_subida,
                    titulo: pathinfo((string) $adjunto->nombre_archivo, PATHINFO_FILENAME),
                    ruta: $adjunto->ruta_archivo,
                    extension: $this->extension($adjunto->nombre_archivo),
                )),
            'acta' => Acta::query()
                ->where('legajo_id', $legajo->id)
                ->whereNull('intervencion_id')
                ->when($id, fn ($query) => $query->whereKey($id))
                ->get()
                ->map(fn (Acta $acta) => new ReunaDocumento(
                    tipo: 'acta',
                    id: $acta->id,
                    legajoId: $legajo->id,
                    fecha: $acta->fecha ?? $acta->creado_en,
                    titulo: $acta->titulo ?: $acta->etiqueta(),
                    ruta: $acta->ruta_archivo,
                    extension: $this->extension($acta->nombre_archivo, 'docx'),
                )),
            'medida_acta' => MedidaAbrigoActa::query()
                ->whereIn('medida_abrigo_id', MedidaAbrigo::query()->select('id')->where('legajo_id', $legajo->id))
                ->when($id, fn ($query) => $query->whereKey($id))
                ->get()
                ->map(fn (MedidaAbrigoActa $acta) => new ReunaDocumento(
                    tipo: 'medida_acta',
                    id: $acta->id,
                    legajoId: $legajo->id,
                    fecha: $acta->creado_en,
                    titulo: MedidaAbrigo::ACTA_LABELS[$acta->tipo] ?? (string) $acta->tipo,
                    ruta: $acta->ruta_archivo,
                    extension: $this->extension($acta->nombre_archivo),
                )),
            'auh_archivo' => AuhArchivo::query()
                ->where('activo', true)
                ->whereIn('auh_id', Auh::query()->select('id')->where('legajo_id', $legajo->id))
                ->when($id, fn ($query) => $query->whereKey($id))
                ->get()
                ->map(fn (AuhArchivo $archivo) => new ReunaDocumento(
                    tipo: 'auh_archivo',
                    id: $archivo->id,
                    legajoId: $legajo->id,
                    fecha: $archivo->creado_en,
                    titulo: $this->tituloAuh($archivo),
                    ruta: $archivo->ruta_archivo,
                    extension: $this->extension($archivo->nombre_archivo),
                )),
            'cud_archivo' => CudArchivo::query()
                ->where('activo', true)
                ->whereHas('certificado', fn ($query) => $query->where('legajo_id', $legajo->id))
                ->when($id, fn ($query) => $query->whereKey($id))
                ->get()
                ->map(fn (CudArchivo $archivo) => new ReunaDocumento(
                    tipo: 'cud_archivo',
                    id: $archivo->id,
                    legajoId: $legajo->id,
                    fecha: $archivo->creado_en,
                    titulo: 'Certificado '.pathinfo((string) $archivo->nombre_archivo, PATHINFO_FILENAME),
                    ruta: $archivo->ruta_archivo,
                    extension: $this->extension($archivo->nombre_archivo),
                )),
            'salud_archivo' => CoberturaSaludArchivo::query()
                ->where('activo', true)
                ->whereHas('cobertura', fn ($query) => $query->where('persona_id', $legajo->persona_id))
                ->when($id, fn ($query) => $query->whereKey($id))
                ->get()
                ->map(fn (CoberturaSaludArchivo $archivo) => new ReunaDocumento(
                    tipo: 'salud_archivo',
                    id: $archivo->id,
                    legajoId: $legajo->id,
                    fecha: $archivo->creado_en,
                    titulo: pathinfo((string) $archivo->nombre_archivo, PATHINFO_FILENAME),
                    ruta: $archivo->ruta_archivo,
                    extension: $this->extension($archivo->nombre_archivo),
                )),
            default => collect(),
        };
    }

    private function tituloAuh(AuhArchivo $archivo): string
    {
        return $archivo->descripcion
            ?: (Auh::PLANILLAS[$archivo->tipo] ?? Auh::DOCUMENTACION[$archivo->tipo] ?? pathinfo((string) $archivo->nombre_archivo, PATHINFO_FILENAME));
    }

    private function dentroDelRango(?CarbonInterface $fecha, ?CarbonInterface $desde, ?CarbonInterface $hasta): bool
    {
        if ($desde === null && $hasta === null) {
            return true;
        }

        if ($fecha === null) {
            return false;
        }

        return ($desde === null || $fecha->greaterThanOrEqualTo($desde->copy()->startOfDay()))
            && ($hasta === null || $fecha->lessThanOrEqualTo($hasta->copy()->endOfDay()));
    }

    /**
     * Convierte un Word a PDF. Tras la primera falla no vuelve a intentar en esta
     * solicitud: si LibreOffice no está, cada intento solo suma demora.
     */
    private function convertir(string $rutaWord): ?string
    {
        if (! $this->conversionDisponible) {
            return null;
        }

        try {
            return $this->conversor->pdfDe($rutaWord);
        } catch (Throwable $exception) {
            $this->conversionDisponible = false;
            Log::warning('REUNA: no se pudo convertir a PDF; se entrega en Word.', ['error' => $exception->getMessage()]);

            return null;
        }
    }

    /**
     * Ficha en Word de una intervención que no tiene acta.
     */
    private function generarFichaIntervencion(Legajo $legajo, int $intervencionId): string
    {
        $intervencion = Intervencion::query()
            ->where('legajo_id', $legajo->id)
            ->with(['tipo', 'profesional'])
            ->findOrFail($intervencionId);

        $campos = [
            'Legajo' => $legajo->numero_legajo,
            'Fecha' => $intervencion->fecha_intervencion?->format('d/m/Y'),
            'Hora' => $intervencion->hora_intervencion ? substr((string) $intervencion->hora_intervencion, 0, 5) : null,
            'Tipo de intervención' => $intervencion->tipo?->nombre,
            'Profesional' => $intervencion->profesional?->name,
            'Firma del responsable' => $this->firma($intervencion->firma_nombre, $intervencion->firma_aclaracion),
            'Firma de la persona entrevistada' => $this->firma($intervencion->firma_entrevistado_nombre, $intervencion->firma_entrevistado_aclaracion),
        ];

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(11);
        $section = $phpWord->addSection();
        $section->addText('Registro de intervención', ['size' => 16, 'bold' => true], ['spaceAfter' => 240]);

        foreach (array_filter($campos, fn ($valor) => filled($valor)) as $etiqueta => $valor) {
            $linea = $section->addTextRun(['spaceAfter' => 80]);
            $linea->addText("{$etiqueta}: ", ['bold' => true]);
            $linea->addText((string) $valor);
        }

        $section->addText('Detalle', ['bold' => true], ['spaceBefore' => 240, 'spaceAfter' => 80]);

        foreach (preg_split('/\R/', (string) $intervencion->detalle) ?: [] as $parrafo) {
            $section->addText($parrafo);
        }

        return $this->guardarWord($phpWord, 'intervencion');
    }

    private function firma(?string $nombre, ?string $aclaracion): ?string
    {
        $partes = array_filter([trim((string) $nombre), trim((string) $aclaracion)]);

        return $partes === [] ? null : implode(' — ', $partes);
    }

    /**
     * Guarda un Word generado en una carpeta temporal del disco local y devuelve su ruta.
     */
    private function guardarWord(PhpWord $phpWord, string $prefijo): string
    {
        $disco = Storage::disk(self::DISCO);
        $ruta = "reuna/tmp/{$prefijo}-".Str::uuid().'.docx';
        $disco->makeDirectory('reuna/tmp');
        IOFactory::createWriter($phpWord, 'Word2007')->save($disco->path($ruta));

        return $ruta;
    }

    private function extension(?string $nombre, string $porDefecto = 'pdf'): string
    {
        $extension = strtolower(pathinfo((string) $nombre, PATHINFO_EXTENSION));

        return $extension !== '' ? $extension : $porDefecto;
    }

    private function mime(string $extension): string
    {
        return match ($extension) {
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }

    /**
     * @param  list<string>  $listado
     * @param  list<string>  $enWord
     */
    private function leeme(array $listado, array $enWord): string
    {
        $lineas = [
            'Documentos preparados en Prodenya para cargar en REUNA.',
            'Generado el '.now()->format('d/m/Y H:i').'.',
            '',
            'Contenido:',
            ...array_map(fn (string $linea) => "- {$linea}", $listado),
        ];

        if ($enWord !== []) {
            $lineas = [
                ...$lineas,
                '',
                'No se pudieron convertir a PDF y van en Word:',
                ...array_map(fn (string $linea) => "- {$linea}", $enWord),
            ];
        }

        return implode("\r\n", $lineas)."\r\n";
    }
}

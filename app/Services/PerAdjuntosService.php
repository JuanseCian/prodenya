<?php

namespace App\Services;

use App\Models\AuditoriaEvento;
use App\Models\Auh;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Archivos que se adjuntan en «Documentación que se adjunta» del PER inicial.
 * Se guardan con el acta o la planilla y pasan a la sección AUH del legajo
 * como «Otra documentación», con el nombre del documento como descripción.
 */
class PerAdjuntosService
{
    /** Tipos de archivo que se pueden adjuntar (Word, PDF y JPG). */
    public const EXTENSIONES = ['pdf', 'doc', 'docx', 'jpg', 'jpeg'];

    /** Tamaño máximo de cada archivo, en KB. */
    public const TAMANIO_MAXIMO_KB = 20480;

    private const PREFIJO_DESCRIPCION = 'PER inicial · ';

    /**
     * Guarda los archivos elegidos en la carpeta indicada. Cada archivo toma el
     * nombre del documento de la lista en la misma posición o, si no lo tiene,
     * el nombre del archivo.
     *
     * @param  array<int|string, UploadedFile|null>  $archivos
     * @param  array<int|string, string|null>  $documentos
     * @param  array<int, string>  $rutas  Archivos escritos, para limpiarlos si algo falla.
     * @return array<int, array{documento: string, nombre_archivo: string, ruta: string, mime_type: string, tamanio_bytes: int}>
     */
    public function guardar(array $archivos, array $documentos, string $carpeta, array &$rutas = []): array
    {
        $adjuntos = [];

        foreach ($archivos as $indice => $archivo) {
            if (! $archivo instanceof UploadedFile) {
                continue;
            }

            $extension = strtolower($archivo->getClientOriginalExtension() ?: 'bin');
            $ruta = $archivo->storeAs($carpeta, Str::uuid().'.'.$extension, 'local');

            if (! is_string($ruta)) {
                throw new \RuntimeException('No se pudo guardar un archivo adjunto del PER inicial.');
            }

            $rutas[] = $ruta;
            $nombreOriginal = Str::limit($archivo->getClientOriginalName(), 255, '');
            $documento = trim((string) ($documentos[$indice] ?? ''));

            $adjuntos[] = [
                'documento' => Str::limit($documento !== '' ? $documento : $nombreOriginal, 200, ''),
                'nombre_archivo' => $nombreOriginal,
                'ruta' => $ruta,
                'mime_type' => $archivo->getMimeType() ?: 'application/octet-stream',
                'tamanio_bytes' => (int) ($archivo->getSize() ?: 0),
            ];
        }

        return $adjuntos;
    }

    /**
     * Copia los adjuntos de un acta a la sección AUH de un legajo.
     *
     * @param  array<int, array{documento: string, nombre_archivo: string, ruta: string, mime_type: string, tamanio_bytes: int}>  $adjuntos
     * @param  array<int, string>  $rutas
     */
    public function copiarAlAuh(array $adjuntos, Auh $auh, int $usuarioId, array &$rutas = []): void
    {
        $disco = Storage::disk('local');

        foreach ($adjuntos as $adjunto) {
            if (! $disco->exists($adjunto['ruta'])) {
                continue;
            }

            $extension = pathinfo($adjunto['ruta'], PATHINFO_EXTENSION) ?: 'bin';
            $ruta = "legajos/{$auh->legajo_id}/auh/{$auh->id}/".Str::uuid().'.'.$extension;
            $disco->copy($adjunto['ruta'], $ruta);
            $rutas[] = $ruta;

            $this->registrarEnAuh([['ruta' => $ruta] + $adjunto], $auh, $usuarioId);
        }
    }

    /**
     * Da de alta en la sección AUH adjuntos que ya están guardados en su carpeta.
     *
     * @param  array<int, array{documento: string, nombre_archivo: string, ruta: string, mime_type: string, tamanio_bytes: int}>  $adjuntos
     */
    public function registrarEnAuh(array $adjuntos, Auh $auh, int $usuarioId): void
    {
        foreach ($adjuntos as $adjunto) {
            $archivo = $auh->archivos()->create([
                'tipo' => Auh::TIPO_OTRA,
                'descripcion' => Str::limit(self::PREFIJO_DESCRIPCION.$adjunto['documento'], 255, ''),
                'nombre_archivo' => $adjunto['nombre_archivo'],
                'ruta_archivo' => $adjunto['ruta'],
                'mime_type' => $adjunto['mime_type'],
                'tamanio_bytes' => $adjunto['tamanio_bytes'],
                'firmado' => false,
                'activo' => true,
                'subido_por' => $usuarioId,
            ]);

            AuditoriaEvento::registrar('auh.archivo_cargado', $archivo, null, $archivo->only(['tipo', 'descripcion', 'nombre_archivo']));
        }
    }
}

<?php

namespace App\Services;

use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Firma electrónica guardada de un usuario: una imagen PNG en el disco privado,
 * dentro de la carpeta "firmas". Nunca se sirve públicamente.
 */
class FirmaUsuarioService
{
    public const DISCO = 'local';

    public const CARPETA = 'firmas';

    private const ANCHO_MAXIMO = 600;

    private const ALTO_MAXIMO = 200;

    /** Los píxeles más claros que esto se vuelven transparentes (fondo del papel escaneado). */
    private const UMBRAL_FONDO = 225;

    /**
     * Guarda la firma normalizada (PNG, tamaño acotado, fondo transparente) y borra la anterior.
     */
    public function guardar(User $usuario, UploadedFile $archivo): void
    {
        $png = $this->normalizar((string) file_get_contents($archivo->getRealPath()));
        $ruta = self::CARPETA.'/'.$usuario->getKey().'-'.Str::random(24).'.png';
        $anterior = $usuario->firma_path;

        Storage::disk(self::DISCO)->put($ruta, $png);
        $usuario->forceFill(['firma_path' => $ruta, 'firma_actualizada_en' => now()])->save();

        if ($anterior && $anterior !== $ruta) {
            Storage::disk(self::DISCO)->delete($anterior);
        }
    }

    public function borrar(User $usuario): void
    {
        if ($usuario->firma_path) {
            Storage::disk(self::DISCO)->delete($usuario->firma_path);
        }

        $usuario->forceFill(['firma_path' => null, 'firma_actualizada_en' => null])->save();
    }

    public function tiene(User $usuario): bool
    {
        return filled($usuario->firma_path) && Storage::disk(self::DISCO)->exists($usuario->firma_path);
    }

    /**
     * La imagen de la firma, sin caché compartida. 404 si el usuario no tiene firma.
     */
    public function respuesta(User $usuario): StreamedResponse
    {
        abort_unless($this->tiene($usuario), 404);

        return Storage::disk(self::DISCO)->response((string) $usuario->firma_path, 'firma.png', [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Vuelve a dibujar la imagen como PNG: descarta metadatos y cualquier contenido que no sea la imagen,
     * la achica a 600 × 200 como máximo y pasa el fondo claro a transparente.
     */
    private function normalizar(string $contenido): string
    {
        $origen = @imagecreatefromstring($contenido);

        if (! $origen instanceof GdImage) {
            throw ValidationException::withMessages(['firma' => 'No se pudo leer la imagen de la firma.']);
        }

        $ancho = imagesx($origen);
        $alto = imagesy($origen);
        $escala = min(1, self::ANCHO_MAXIMO / $ancho, self::ALTO_MAXIMO / $alto);
        $nuevoAncho = max(1, (int) round($ancho * $escala));
        $nuevoAlto = max(1, (int) round($alto * $escala));

        $destino = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        imagealphablending($destino, false);
        imagesavealpha($destino, true);
        $transparente = (int) imagecolorallocatealpha($destino, 255, 255, 255, 127);
        imagefill($destino, 0, 0, $transparente);
        imagealphablending($destino, true);
        imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
        imagealphablending($destino, false);

        for ($x = 0; $x < $nuevoAncho; $x++) {
            for ($y = 0; $y < $nuevoAlto; $y++) {
                $color = imagecolorat($destino, $x, $y);
                $rojo = ($color >> 16) & 0xFF;
                $verde = ($color >> 8) & 0xFF;
                $azul = $color & 0xFF;

                if ($rojo > self::UMBRAL_FONDO && $verde > self::UMBRAL_FONDO && $azul > self::UMBRAL_FONDO) {
                    imagesetpixel($destino, $x, $y, $transparente);
                }
            }
        }

        ob_start();
        imagepng($destino, null, 9);

        return (string) ob_get_clean();
    }
}

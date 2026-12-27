<?php

namespace App\Services;

use App\Models\FirmaUsuario;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Firmas electrónicas guardadas de un usuario: hasta {@see FirmaUsuario::MAXIMO_POR_USUARIO},
 * dibujadas con el mouse o subidas como foto. Cada una es un PNG en el disco privado,
 * dentro de la carpeta "firmas". Nunca se sirven públicamente.
 */
class FirmaUsuarioService
{
    public const DISCO = 'local';

    public const CARPETA = 'firmas';

    private const ANCHO_MAXIMO = 600;

    private const ALTO_MAXIMO = 200;

    /** Margen transparente que queda alrededor del trazo después de recortar. */
    private const MARGEN = 6;

    /** Los píxeles más claros que esto se vuelven transparentes (fondo del papel escaneado). */
    private const UMBRAL_FONDO = 225;

    /**
     * Guarda una firma nueva a partir de una foto o del dibujo (data URL PNG del lienzo).
     * Falla si el usuario ya tiene el máximo de firmas.
     */
    public function agregar(User $usuario, ?UploadedFile $archivo, ?string $dibujo = null): FirmaUsuario
    {
        $origen = $archivo ? FirmaUsuario::ORIGEN_IMAGEN : FirmaUsuario::ORIGEN_DIBUJO;
        $contenido = $archivo
            ? (string) file_get_contents($archivo->getRealPath())
            : $this->decodificarDibujo((string) $dibujo);
        $png = $this->normalizar($contenido);

        return DB::transaction(function () use ($usuario, $png, $origen): FirmaUsuario {
            $cantidad = FirmaUsuario::query()->where('user_id', $usuario->getKey())->lockForUpdate()->count();

            if ($cantidad >= FirmaUsuario::MAXIMO_POR_USUARIO) {
                throw ValidationException::withMessages([
                    'firma' => 'Ya hay '.FirmaUsuario::MAXIMO_POR_USUARIO.' firmas guardadas. Quitá una para agregar otra.',
                ]);
            }

            $ruta = self::CARPETA.'/'.$usuario->getKey().'-'.Str::random(24).'.png';
            Storage::disk(self::DISCO)->put($ruta, $png);

            return FirmaUsuario::query()->create([
                'user_id' => $usuario->getKey(),
                'path' => $ruta,
                'origen' => $origen,
            ]);
        });
    }

    public function borrar(FirmaUsuario $firma): void
    {
        Storage::disk(self::DISCO)->delete($firma->path);
        $firma->delete();
    }

    /**
     * Las firmas del usuario para la interfaz: sin la ruta del archivo.
     *
     * @return list<array{id: int, origen: string, creadaEn: string|null}>
     */
    public function listado(User $usuario): array
    {
        return array_values($usuario->firmas()->get()
            ->map(fn (FirmaUsuario $firma): array => [
                'id' => $firma->id,
                'origen' => $firma->origen,
                'creadaEn' => $firma->creado_en?->toIso8601String(),
            ])
            ->all());
    }

    /**
     * La imagen de la firma, sin caché compartida. 404 si el archivo no existe.
     */
    public function respuesta(FirmaUsuario $firma): StreamedResponse
    {
        abort_unless(Storage::disk(self::DISCO)->exists($firma->path), 404);

        return Storage::disk(self::DISCO)->response($firma->path, 'firma.png', [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function decodificarDibujo(string $dibujo): string
    {
        $prefijo = 'data:image/png;base64,';
        $binario = str_starts_with($dibujo, $prefijo)
            ? base64_decode(substr($dibujo, strlen($prefijo)), true)
            : false;

        if ($binario === false || $binario === '') {
            throw ValidationException::withMessages(['firma' => 'No se pudo leer la firma dibujada.']);
        }

        return $binario;
    }

    /**
     * Vuelve a dibujar la imagen como PNG: descarta metadatos y cualquier contenido que no sea la imagen,
     * la achica a 600 × 200 como máximo, pasa el fondo claro a transparente y recorta el espacio vacío.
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

        $minX = $nuevoAncho;
        $minY = $nuevoAlto;
        $maxX = -1;
        $maxY = -1;

        for ($x = 0; $x < $nuevoAncho; $x++) {
            for ($y = 0; $y < $nuevoAlto; $y++) {
                $color = imagecolorat($destino, $x, $y);
                $alfa = ($color >> 24) & 0x7F;
                $rojo = ($color >> 16) & 0xFF;
                $verde = ($color >> 8) & 0xFF;
                $azul = $color & 0xFF;

                if ($alfa >= 120 || ($rojo > self::UMBRAL_FONDO && $verde > self::UMBRAL_FONDO && $azul > self::UMBRAL_FONDO)) {
                    imagesetpixel($destino, $x, $y, $transparente);

                    continue;
                }

                $minX = min($minX, $x);
                $minY = min($minY, $y);
                $maxX = max($maxX, $x);
                $maxY = max($maxY, $y);
            }
        }

        if ($maxX < 0) {
            throw ValidationException::withMessages(['firma' => 'La firma está vacía.']);
        }

        $recorteX = max(0, $minX - self::MARGEN);
        $recorteY = max(0, $minY - self::MARGEN);
        $recortada = imagecrop($destino, [
            'x' => $recorteX,
            'y' => $recorteY,
            'width' => min($nuevoAncho, $maxX + self::MARGEN + 1) - $recorteX,
            'height' => min($nuevoAlto, $maxY + self::MARGEN + 1) - $recorteY,
        ]);

        if ($recortada instanceof GdImage) {
            imagealphablending($recortada, false);
            imagesavealpha($recortada, true);
            $destino = $recortada;
        }

        ob_start();
        imagepng($destino, null, 9);

        return (string) ob_get_clean();
    }
}

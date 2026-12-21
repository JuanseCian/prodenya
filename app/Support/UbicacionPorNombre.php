<?php

namespace App\Support;

use App\Models\Barrio;
use App\Models\Localidad;
use App\Models\Provincia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Entramados y Género tienen sus propios ids de provincia, localidad y barrio: se buscan
 * en Prodenya por nombre (sin distinguir mayúsculas ni acentos).
 */
class UbicacionPorNombre
{
    /**
     * @return array{provincia_id: ?int, localidad_id: ?int, barrio_id: ?int}
     */
    public static function resolver(?string $provincia, ?string $localidad, ?string $barrio): array
    {
        $provinciaId = self::buscar(Provincia::query()->get(['id', 'nombre']), $provincia);

        $localidades = Localidad::query()
            ->when($provinciaId, fn ($query) => $query->where('provincia_id', $provinciaId))
            ->get(['id', 'nombre', 'provincia_id']);
        $localidadEncontrada = self::modelo($localidades, $localidad);
        $localidadId = $localidadEncontrada?->id;

        // Con la localidad se completa la provincia si no vino o no coincidió.
        $provinciaId ??= $localidadEncontrada?->provincia_id;

        $barrioId = $localidadId
            ? self::buscar(Barrio::query()->where('localidad_id', $localidadId)->get(['id', 'nombre']), $barrio)
            : null;

        return ['provincia_id' => $provinciaId, 'localidad_id' => $localidadId, 'barrio_id' => $barrioId];
    }

    /**
     * @param  iterable<Model>  $opciones
     */
    private static function buscar(iterable $opciones, ?string $nombre): ?int
    {
        return self::modelo($opciones, $nombre)?->id;
    }

    /**
     * @param  iterable<Model>  $opciones
     */
    private static function modelo(iterable $opciones, ?string $nombre): mixed
    {
        $buscado = self::normalizar($nombre);

        if ($buscado === '') {
            return null;
        }

        foreach ($opciones as $opcion) {
            if (self::normalizar($opcion->nombre) === $buscado) {
                return $opcion;
            }
        }

        return null;
    }

    private static function normalizar(?string $texto): string
    {
        return Str::of((string) $texto)->ascii()->lower()->squish()->toString();
    }
}

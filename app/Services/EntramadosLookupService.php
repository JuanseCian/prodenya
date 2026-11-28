<?php

namespace App\Services;

use App\Models\Entramados\CausaPenal;
use App\Models\Entramados\Legajo as EntramadosLegajo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Consulta de solo lectura al sistema Entramados (responsabilidad penal
 * juvenil), que vive en la misma base Hostinger que Prodenya.
 */
class EntramadosLookupService
{
    /**
     * Causas penales registradas en Entramados para una persona, buscando
     * por DNI. Si la conexión falla (por ejemplo, credenciales no
     * configuradas en este entorno), devuelve una colección vacía en lugar
     * de romper el legajo de Prodenya.
     *
     * @return Collection<int, array{nombre: string, articulo: string|null, ipp: string|null, fecha: string|null, descripcion: string|null}>
     */
    public function causasPenalesPorDni(?string $dni): Collection
    {
        $dni = preg_replace('/\D/', '', (string) $dni);

        if ($dni === '') {
            return collect();
        }

        try {
            return EntramadosLegajo::query()
                ->where('dni', $dni)
                ->with('causasPenales')
                ->get()
                ->flatMap(fn (EntramadosLegajo $legajo) => $legajo->causasPenales)
                ->map(fn (CausaPenal $causa) => [
                    'nombre' => $causa->nombre,
                    'articulo' => $causa->articulo,
                    'ipp' => $causa->pivot->IPP,
                    'fecha' => $causa->pivot->fecha ? Carbon::parse($causa->pivot->fecha)->format('d/m/Y') : null,
                    'descripcion' => $causa->pivot->descripcion,
                ])
                ->values();
        } catch (Throwable $e) {
            report($e);

            return collect();
        }
    }
}

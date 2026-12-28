<?php

namespace App\Http\Middleware;

use App\Models\Legajo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un legajo cerrado o archivado queda en solo lectura: se puede ver y descargar,
 * pero no acepta cargas nuevas hasta que se reabre.
 */
class EnsureLegajoAbierto
{
    public const MENSAJE = 'El legajo está cerrado. Reabrilo para cargar información.';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $legajo = $request->route('legajo');

        if ($legajo instanceof Legajo && ! $legajo->estaAbierto()) {
            if ($request->expectsJson()) {
                abort(422, self::MENSAJE);
            }

            return $request->isMethod('GET')
                ? redirect()->route('legajos.show', $legajo)->withErrors(['general' => self::MENSAJE])
                : back()->withErrors(['general' => self::MENSAJE]);
        }

        return $next($request);
    }
}

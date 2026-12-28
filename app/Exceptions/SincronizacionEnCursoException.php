<?php

namespace App\Exceptions;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Ya hay una sincronización de esa casilla en curso (otro usuario o la tarea programada).
 * Evita que dos sincronizaciones descarguen los mismos correos a la vez.
 */
class SincronizacionEnCursoException extends RuntimeException
{
    /** Segundos que dura el candado si el proceso que lo tomó muere sin liberarlo. */
    public const DURACION_CANDADO = 300;

    public function __construct()
    {
        parent::__construct('Ya se están trayendo los correos de esta casilla. Esperá unos segundos y volvé a actualizar.');
    }

    /**
     * Toma el candado de la casilla o falla si otra sincronización lo tiene.
     */
    public static function tomarCandado(string $casilla): Lock
    {
        $candado = Cache::lock("mailbox-sync:{$casilla}", self::DURACION_CANDADO);

        if (! $candado->get()) {
            throw new self;
        }

        return $candado;
    }
}

<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Falla al conectar con el correo institucional por IMAP. Su mensaje se puede
 * mostrar en el buzón: dice qué revisar sin exponer datos internos.
 */
class CorreoInstitucionalException extends RuntimeException
{
    public static function desdeConexion(Throwable $error, string $servidor): self
    {
        $detalle = strtolower($error->getMessage());
        $credencialesRechazadas = str_contains($detalle, 'authenticationfailed')
            || str_contains($detalle, 'authentication failed')
            || str_contains($detalle, 'login failed');

        return new self(
            $credencialesRechazadas
                ? 'El servidor de correo rechazó el usuario o la contraseña de la casilla institucional.'
                : "No se pudo conectar con el servidor de correo {$servidor}. Revisá el nombre del servidor y el puerto.",
            previous: $error,
        );
    }
}

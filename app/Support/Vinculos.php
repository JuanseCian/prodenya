<?php

namespace App\Support;

use App\Models\TipoVinculo;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * Vínculos del compareciente con el niño/a en las actas, tomados de la tabla tipos_vinculo.
 */
class Vinculos
{
    /**
     * Vínculos activos, en el orden del catálogo ("Otro" al final).
     *
     * @return array<int, string>
     */
    public static function nombres(): array
    {
        return TipoVinculo::query()
            ->where('activo', true)
            ->orderBy('orden')
            ->orderBy('nombre')
            ->pluck('nombre')
            ->all();
    }

    public static function regla(): In
    {
        return Rule::in(self::nombres());
    }

    /**
     * Texto del vínculo para el documento y la ficha: el escrito a mano si es "Otro",
     * el del catálogo en minúscula para que se lea en la frase ("en carácter de madre"),
     * o el texto libre de actas anteriores al catálogo.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function texto(array $datos): ?string
    {
        $vinculo = trim((string) ($datos['vinculo'] ?? ''));

        if ($vinculo === TipoVinculo::OTRO) {
            return filled($datos['vinculo_otro'] ?? null) ? trim((string) $datos['vinculo_otro']) : null;
        }

        if ($vinculo === '') {
            return null;
        }

        return in_array($vinculo, self::nombres(), true) ? mb_strtolower($vinculo) : $vinculo;
    }
}

<?php

namespace App\Rules;

use App\Models\Legajo;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * El legajo elegido tiene que estar abierto: uno cerrado queda en solo lectura hasta reabrirlo.
 * No valida que exista; eso lo hace la regla "exists" que la acompaña.
 */
class LegajoAbierto implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $estado = Legajo::query()->whereKey((int) $value)->value('estado');

        if ($estado !== null && $estado !== Legajo::ESTADO_ABIERTO) {
            $fail('El legajo elegido está cerrado. Reabrilo para vincularle información.');
        }
    }
}

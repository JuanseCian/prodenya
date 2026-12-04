<?php

namespace App\Http\Requests;

use App\Models\Legajo;
use App\Models\Problematica;
use App\Support\ValidacionProblematica;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Cambio de la problemática vigente de un legajo: pide la nueva problemática, la fecha y el motivo.
 */
class CambiarProblematicaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->tieneRol('admin', 'administrativo')
            && $this->route('legajo') instanceof Legajo
            && $this->user()->puedeVerSeccionLegajo('seguimiento')
            && $this->user()->puedeVerSeccionLegajo('situacion');
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...ValidacionProblematica::reglas($this->all()),
            'fecha_cambio' => ['required', 'date', 'before_or_equal:today'],
            'motivo' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Legajo $legajo */
                $legajo = $this->route('legajo');
                $actual = $legajo->problematicas()->first();
                $detalleNuevo = $this->integer('problematica_id') === Problematica::idOtros()
                    ? trim((string) $this->input('problematica_otros', ''))
                    : '';

                if (
                    $actual
                    && $actual->id === $this->integer('problematica_id')
                    && (int) $actual->pivot->sub_problematica_id === $this->integer('sub_problematica_id')
                    && trim((string) $actual->pivot->detalle) === $detalleNuevo
                ) {
                    $validator->errors()->add('problematica_id', 'Elegí una problemática o subproblemática distinta de la actual.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ValidacionProblematica::mensajes() + [
            'fecha_cambio.required' => 'Indicá la fecha del cambio.',
            'fecha_cambio.date' => 'La fecha del cambio no es válida.',
            'fecha_cambio.before_or_equal' => 'La fecha del cambio no puede ser posterior a hoy.',
            'motivo.required' => 'Contá el motivo del cambio de problemática.',
            'motivo.min' => 'Contá el motivo con un poco más de detalle.',
            'motivo.max' => 'El motivo puede tener hasta 2000 caracteres.',
        ];
    }
}

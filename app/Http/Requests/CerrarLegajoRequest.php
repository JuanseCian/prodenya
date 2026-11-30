<?php

namespace App\Http\Requests;

use App\Models\Legajo;
use Illuminate\Foundation\Http\FormRequest;

class CerrarLegajoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $legajo = $this->route('legajo');

        return $legajo instanceof Legajo
            && $this->user()?->tieneRol(
                'admin',
                'operador',
                'coordinador',
                'administrativo',
            )
            && $this->user()->puedeVerSeccionLegajo('seguimiento');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'motivo_cierre' => trim((string) $this->input('motivo_cierre', '')),
        ]);
    }

    public function rules(): array
    {
        return [
            'motivo_cierre' => ['required', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo_cierre.required' => 'Indicá el motivo por el que se cierra el legajo.',
            'motivo_cierre.max' => 'El motivo de cierre no puede superar los 2000 caracteres.',
        ];
    }
}

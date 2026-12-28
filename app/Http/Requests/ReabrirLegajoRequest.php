<?php

namespace App\Http\Requests;

use App\Models\Legajo;
use Illuminate\Foundation\Http\FormRequest;

class ReabrirLegajoRequest extends FormRequest
{
    /**
     * Reabren los mismos roles que pueden cerrar el legajo.
     */
    public function authorize(): bool
    {
        return $this->route('legajo') instanceof Legajo
            && $this->user()?->tieneRol(...Legajo::ROLES_CAMBIO_ESTADO)
            && $this->user()->puedeVerSeccionLegajo('seguimiento');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}

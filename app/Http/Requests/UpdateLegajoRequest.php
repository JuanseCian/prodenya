<?php

namespace App\Http\Requests;

use App\Models\Barrio;
use App\Models\Legajo;
use App\Models\Localidad;
use App\Models\Persona;
use App\Models\Provincia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLegajoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $legajo = $this->route('legajo');

        return $this->user()?->tieneRol('admin', 'administrativo')
            && $legajo instanceof Legajo
            && $this->user()->puedeVerSeccionLegajo('seguimiento')
            && $this->user()->puedeVerSeccionLegajo('situacion');
    }

    protected function prepareForValidation(): void
    {
        // El DNI se guarda solo con dígitos (acepta que lo escriban con puntos).
        if ($this->filled('dni')) {
            $this->merge(['dni' => preg_replace('/\D/', '', (string) $this->input('dni'))]);
        }
    }

    public function rules(): array
    {
        return [
            'nivel_riesgo' => ['required', 'in:Bajo,Medio,Alto,Critico'],
            'origen_derivacion' => ['required', 'string', 'max:255'],
            'profesional_id' => ['prohibited'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'dni' => $this->reglasDni(),
            ...$this->reglasUbicacion(),
        ];
    }

    /**
     * El DNI solo se puede completar cuando la persona se registró sin DNI; una vez cargado no se cambia desde acá.
     *
     * @return array<int, mixed>
     */
    private function reglasDni(): array
    {
        $persona = $this->route('legajo')?->persona;

        if (! $this->user()?->puedeVerSeccionLegajo('persona') || $persona === null || filled($persona->dni)) {
            return ['prohibited'];
        }

        return ['nullable', 'regex:/^\d{7,8}$/', Rule::unique(Persona::class, 'dni')];
    }

    /**
     * El domicilio de la persona es opcional en la petición, pero si se envía
     * la localidad debe pertenecer a la provincia y el barrio a la localidad.
     * Sólo quien ve la sección "persona" puede modificarla.
     *
     * @return array<string, array<int, mixed>>
     */
    private function reglasUbicacion(): array
    {
        if (! $this->user()?->puedeVerSeccionLegajo('persona')) {
            return [
                'provincia_id' => ['prohibited'],
                'localidad_id' => ['prohibited'],
                'barrio_id' => ['prohibited'],
                'direccion_calle' => ['prohibited'],
                'direccion_numero' => ['prohibited'],
                'direccion_piso_depto' => ['prohibited'],
            ];
        }

        return [
            'provincia_id' => ['sometimes', 'required', 'integer', Rule::exists(Provincia::class, 'id')],
            'localidad_id' => [
                'required_with:provincia_id',
                'integer',
                Rule::exists(Localidad::class, 'id')->where('provincia_id', $this->integer('provincia_id')),
            ],
            'barrio_id' => [
                'nullable',
                'integer',
                Rule::exists(Barrio::class, 'id')
                    ->where('localidad_id', $this->integer('localidad_id'))
                    ->whereNull('deleted_at'),
            ],
            'direccion_calle' => ['nullable', 'string', 'max:150'],
            'direccion_numero' => ['nullable', 'string', 'max:20'],
            'direccion_piso_depto' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'dni.prohibited' => 'El DNI de esta persona ya está cargado.',
            'dni.regex' => 'El DNI debe tener 7 u 8 dígitos, solo números (sin puntos ni espacios).',
            'dni.unique' => 'Ya existe otra persona registrada con ese DNI.',
            'nivel_riesgo.required' => 'Seleccioná el nivel de riesgo (Bajo, Medio, Alto o Crítico).',
            'nivel_riesgo.in' => 'El nivel de riesgo debe ser Bajo, Medio, Alto o Crítico.',
            'origen_derivacion.required' => 'Indicá la institución o referente que deriva el caso.',
            'origen_derivacion.max' => 'El origen de la derivación no puede superar los 255 caracteres.',
            'profesional_id.prohibited' => 'El responsable sólo puede modificarse mediante una derivación.',
            'observaciones.max' => 'Las observaciones no pueden superar los 2000 caracteres.',
            'provincia_id.required' => 'Seleccioná una provincia.',
            'provincia_id.exists' => 'La provincia seleccionada no es válida.',
            'localidad_id.required_with' => 'Seleccioná una ciudad o localidad.',
            'localidad_id.exists' => 'La localidad no pertenece a la provincia seleccionada.',
            'barrio_id.exists' => 'El barrio no pertenece a la localidad seleccionada.',
            'direccion_calle.max' => 'La calle no puede superar los 150 caracteres.',
            'direccion_numero.max' => 'El número no puede superar los 20 caracteres.',
            'direccion_piso_depto.max' => 'Piso / Depto no puede superar los 20 caracteres.',
            'direccion_calle.prohibited' => 'No tenés permiso para modificar el domicilio de la persona.',
            'direccion_numero.prohibited' => 'No tenés permiso para modificar el domicilio de la persona.',
            'direccion_piso_depto.prohibited' => 'No tenés permiso para modificar el domicilio de la persona.',
            'provincia_id.prohibited' => 'No tenés permiso para modificar la ubicación de la persona.',
            'localidad_id.prohibited' => 'No tenés permiso para modificar la ubicación de la persona.',
            'barrio_id.prohibited' => 'No tenés permiso para modificar la ubicación de la persona.',
        ];
    }
}

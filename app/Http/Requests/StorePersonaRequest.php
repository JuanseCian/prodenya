<?php

namespace App\Http\Requests;

use App\Models\Barrio;
use App\Models\Localidad;
use App\Models\Persona;
use App\Models\Provincia;
use App\Models\Rol;
use App\Models\User;
use App\Support\ValidacionProblematica;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePersonaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // El DNI se guarda solo con dígitos (acepta que lo escriban con puntos).
        if ($this->has('dni')) {
            $this->merge(['dni' => preg_replace('/\D/', '', (string) $this->input('dni'))]);
        }
    }

    public function rules(): array
    {
        $conLegajo = $this->boolean('abrir_legajo');
        $sinDni = $this->boolean('sin_dni');
        $personaExistenteId = $this->filled('persona_id') ? $this->integer('persona_id') : null;

        return [
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
            // Persona ya registrada sin legajo (por ejemplo, un familiar de otra red) sobre la que se abre el legajo.
            'persona_id' => [
                'nullable',
                'integer',
                Rule::exists(Persona::class, 'id')->where('activo', true),
                function (string $atributo, mixed $valor, Closure $fallar): void {
                    if (Persona::query()->whereKey($valor)->whereHas('legajos')->exists()) {
                        $fallar('Esta persona ya tiene un legajo.');
                    }
                },
            ],
            // Legajo de Entramados con el que se vincula al crear (se verifica contra Entramados).
            'entramados_legajo_id' => ['nullable', 'integer', 'min:1'],
            'sin_dni' => ['nullable', 'boolean'],
            'dni' => $sinDni
                ? ['prohibited']
                : ['required', 'regex:/^\d{7,8}$/', Rule::unique(Persona::class, 'dni')->ignore($personaExistenteId)],
            'motivo_sin_dni' => $sinDni
                ? ['required', Rule::in(array_keys(Persona::MOTIVOS_SIN_DNI))]
                : ['prohibited'],
            'fecha_nacimiento' => ['required', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'genero' => ['required', 'in:M,F,X,NO_ESPECIFICA'],
            'telefono' => ['nullable', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            'email' => ['nullable', 'email', 'max:150'],

            'direccion_calle' => ['nullable', 'string', 'max:150'],
            'direccion_numero' => ['nullable', 'string', 'max:20'],
            'direccion_piso_depto' => ['nullable', 'string', 'max:20'],
            'provincia_id' => ['required', Rule::exists(Provincia::class, 'id')],
            'localidad_id' => [
                'required',
                Rule::exists(Localidad::class, 'id')->where('provincia_id', $this->integer('provincia_id')),
            ],
            'barrio_id' => [
                'nullable',
                Rule::exists(Barrio::class, 'id')->where('localidad_id', $this->integer('localidad_id')),
            ],
            'observaciones' => ['nullable', 'string', 'max:2000'],

            'abrir_legajo' => ['required', 'accepted'],
            ...ValidacionProblematica::reglas(
                $this->all(),
                'legajo_problematica_id',
                'legajo_sub_problematica_id',
                'legajo_problematica_otros',
                $conLegajo,
            ),
            'legajo_nivel_riesgo' => $conLegajo ? ['required', 'in:Bajo,Medio,Alto,Critico'] : ['nullable'],
            'legajo_origen_derivacion' => $conLegajo ? ['required', 'string', 'max:255'] : ['nullable'],
            'legajo_profesional_id' => [
                'nullable',
                'integer',
                Rule::requiredIf(fn (): bool => $conLegajo && $this->user()?->tieneRol('administrativo')),
                Rule::prohibitedIf(fn (): bool => $conLegajo && ! $this->user()?->tieneRol('administrativo')),
                Rule::exists(User::class, 'id')->whereIn(
                    'rol_id',
                    Rol::query()->whereIn('nombre', [
                        'admin',
                        'oficios',
                        'coordinador',
                        'profesional',
                        'administrativo',
                        'operador',
                    ])->pluck('id'),
                )->where('activo', true)->where('estado_cuenta', User::ESTADO_APROBADO),
            ],
            'legajo_observaciones' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Al abrir el legajo sobre una persona ya registrada no se puede cambiar su documento:
     * si ya tenía DNI, tiene que ser el mismo y no se puede marcar «sin DNI».
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->filled('persona_id') || $validator->errors()->has('persona_id')) {
                    return;
                }

                $dniRegistrado = Persona::query()->whereKey($this->integer('persona_id'))->value('dni');

                if (blank($dniRegistrado)) {
                    return;
                }

                if ($this->boolean('sin_dni')) {
                    $validator->errors()->add('sin_dni', 'Esta persona ya tiene DNI cargado: no se puede marcar «sin DNI».');
                } elseif ($this->input('dni') !== $dniRegistrado) {
                    $validator->errors()->add('dni', 'El DNI no coincide con el de la persona registrada.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return ValidacionProblematica::mensajes('legajo_problematica_id', 'legajo_sub_problematica_id', 'legajo_problematica_otros') + [
            'nombre.required' => 'Ingresá el nombre.',
            'nombre.max' => 'El nombre no puede superar los 100 caracteres.',
            'apellido.required' => 'Ingresá el apellido.',
            'apellido.max' => 'El apellido no puede superar los 100 caracteres.',

            'dni.required' => 'Ingresá el DNI.',
            'dni.regex' => 'El DNI debe tener 7 u 8 dígitos, solo números (sin puntos ni espacios).',
            'dni.unique' => 'Ya existe una persona registrada con ese DNI.',
            'persona_id.exists' => 'La persona elegida ya no está disponible.',
            'dni.prohibited' => 'Quitá el DNI o desmarcá «No tiene DNI o está en trámite».',
            'motivo_sin_dni.required' => 'Indicá por qué la persona no tiene DNI.',
            'motivo_sin_dni.in' => 'Elegí uno de los motivos disponibles.',
            'motivo_sin_dni.prohibited' => 'El motivo solo se indica cuando la persona no tiene DNI.',

            'fecha_nacimiento.required' => 'Ingresá la fecha de nacimiento.',
            'fecha_nacimiento.date' => 'La fecha de nacimiento no es una fecha válida.',
            'fecha_nacimiento.before_or_equal' => 'La fecha de nacimiento no puede ser posterior a hoy.',
            'fecha_nacimiento.after' => 'La fecha de nacimiento no puede ser anterior al año 1900.',

            'genero.required' => 'Seleccioná una opción de género.',
            'genero.in' => 'Elegí una de las opciones de género disponibles.',

            'telefono.regex' => 'El teléfono debe tener entre 6 y 30 caracteres y solo puede contener números, espacios y los signos + - ( ).',
            'email.email' => 'Ingresá un correo electrónico válido (ej.: nombre@dominio.com).',
            'email.max' => 'El correo electrónico no puede superar los 150 caracteres.',

            'direccion_calle.max' => 'La calle no puede superar los 150 caracteres.',
            'direccion_numero.max' => 'El número no puede superar los 20 caracteres.',
            'direccion_piso_depto.max' => 'Piso / Depto no puede superar los 20 caracteres.',
            'provincia_id.required' => 'Seleccioná una provincia.',
            'provincia_id.exists' => 'La provincia seleccionada no es válida.',
            'localidad_id.required' => 'Seleccioná una localidad (primero elegí la provincia).',
            'localidad_id.exists' => 'La localidad seleccionada no es válida.',
            'barrio_id.exists' => 'El barrio seleccionado no es válido.',
            'observaciones.max' => 'Las observaciones no pueden superar los 2000 caracteres.',

            'legajo_nivel_riesgo.required' => 'Seleccioná el nivel de riesgo (Bajo, Medio, Alto o Crítico).',
            'legajo_nivel_riesgo.in' => 'El nivel de riesgo debe ser Bajo, Medio, Alto o Crítico.',
            'legajo_origen_derivacion.required' => 'Indicá la institución o referente que deriva el caso.',
            'legajo_origen_derivacion.max' => 'El origen de la derivación no puede superar los 255 caracteres.',
            'legajo_profesional_id.required' => 'Seleccioná un responsable para el legajo.',
            'legajo_profesional_id.prohibited' => 'El responsable se asigna automáticamente según tu rol.',
            'legajo_profesional_id.integer' => 'El responsable seleccionado no es válido.',
            'legajo_profesional_id.exists' => 'El responsable seleccionado no está habilitado.',
            'legajo_observaciones.max' => 'Las observaciones del legajo no pueden superar los 2000 caracteres.',
        ];
    }
}

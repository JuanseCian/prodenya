<?php

namespace App\Http\Requests;

use App\Models\Auh;
use App\Models\Legajo;
use App\Services\PerAdjuntosService;
use App\Support\Barrios;
use Illuminate\Foundation\Http\FormRequest;

class GenerarAuhPlanillaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('legajo') instanceof Legajo
            && array_key_exists((string) $this->route('tipo'), Auh::PLANILLAS)
            && (bool) $this->user()?->tieneRol(...Auh::ROLES_GESTION)
            && $this->user()->puedeVerSeccionLegajo('auh');
    }

    /**
     * Todos los campos son opcionales: lo que falte se completa a mano en la planilla impresa.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $texto = ['nullable', 'string', 'max:255'];

        return [
            'fecha' => ['nullable', 'date'],
            'ciudad' => $texto,
            'provincia' => $texto,
            'nino_nombre' => $texto,
            'nino_dni' => ['nullable', 'string', 'max:20'],
            'responsable' => ['nullable', 'array'],
            'responsable.nombre' => $texto,
            'responsable.dni' => ['nullable', 'string', 'max:20'],
            'responsable.cuil' => ['nullable', 'string', 'max:20'],
            'responsable.fecha_nacimiento' => ['nullable', 'date'],
            'responsable.nacionalidad' => $texto,
            'responsable.domicilio' => $texto,
            'responsable.barrio' => ['nullable', 'string', Barrios::regla()],
            'responsable.localidad' => $texto,
            'responsable.provincia' => $texto,
            'responsable.telefono' => ['nullable', 'string', 'max:50'],
            'no_conviviente_nombre' => $texto,
            'no_conviviente_dni' => ['nullable', 'string', 'max:20'],
            'no_conviviente_desde' => ['nullable', 'integer', 'between:1900,'.now()->year],
            'referencia_detalle' => ['nullable', 'string', 'max:1000'],
            'grupo_familiar' => ['nullable', 'array', 'max:20'],
            'grupo_familiar.*.nombre' => $texto,
            'grupo_familiar.*.vinculo' => ['nullable', 'string', 'max:100'],
            'grupo_familiar.*.fecha_relacion' => ['nullable', 'date'],
            'grupo_familiar.*.dni' => ['nullable', 'string', 'max:20'],
            'grupo_familiar.*.fecha_nacimiento' => ['nullable', 'date'],
            'motivos' => ['nullable', 'string', 'max:5000'],
            ...$this->reglasPer(),
        ];
    }

    /**
     * Campos del PER inicial: textos del diagnóstico y listas que se pueden ampliar.
     *
     * @return array<string, mixed>
     */
    private function reglasPer(): array
    {
        $texto = ['nullable', 'string', 'max:255'];
        $parrafo = ['nullable', 'string', 'max:10000'];
        $lista = ['nullable', 'array', 'max:30'];

        return [
            'per_origen' => $parrafo,
            'per_origen_denunciante' => $texto,
            'per_origen_hecho' => $texto,
            'per_conclusiones' => $parrafo,
            'per_potencialidades' => $parrafo,
            'per_conclusion_diagnostica' => $parrafo,
            'per_resultados' => $parrafo,
            'per_final_presentacion' => $texto,
            'per_final_ninos' => $texto,
            'per_final_causales' => $parrafo,
            'per_final_conclusion' => $parrafo,
            'per_final_cese_nino' => $texto,
            'per_final_guarda' => $texto,
            'per_adop_evaluacion' => $parrafo,
            'per_adop_estrategias' => $parrafo,
            'per_adop_trabajo' => $parrafo,
            'per_adop_causales' => $parrafo,
            'per_adop_irreversibilidad' => $parrafo,
            'per_adop_peticion' => $parrafo,
            'per_instituciones' => $lista,
            'per_instituciones.*' => $texto,
            'per_sujetos' => $lista,
            'per_sujetos.*' => $texto,
            'per_lugar_institucion' => $texto,
            'per_lugar_calle' => $texto,
            'per_lugar_cp' => ['nullable', 'string', 'max:20'],
            'per_lugar_ciudad' => $texto,
            'per_lugar_telefonos' => $lista,
            'per_lugar_telefonos.*' => ['nullable', 'string', 'max:100'],
            'per_lugar_sujetos' => $lista,
            'per_lugar_sujetos.*' => $texto,
            'per_documentacion' => $lista,
            'per_documentacion.*' => $texto,
            'per_archivos' => $lista,
            'per_archivos.*' => ['nullable', 'file', 'mimes:'.implode(',', PerAdjuntosService::EXTENSIONES), 'max:'.PerAdjuntosService::TAMANIO_MAXIMO_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fecha.date' => 'La fecha no es válida.',
            'responsable.barrio.in' => 'Elegí un barrio de la lista.',
            'responsable.fecha_nacimiento.date' => 'La fecha de nacimiento del responsable no es válida.',
            'no_conviviente_desde.integer' => 'Ingresá un año válido (por ejemplo, 2022).',
            'no_conviviente_desde.between' => 'Ingresá un año válido (por ejemplo, 2022).',
            'grupo_familiar.max' => 'Podés cargar hasta 20 integrantes del grupo familiar.',
            'grupo_familiar.*.fecha_relacion.date' => 'Revisá las fechas de relación del grupo familiar.',
            'grupo_familiar.*.fecha_nacimiento.date' => 'Revisá las fechas de nacimiento del grupo familiar.',
            'motivos.max' => 'Los motivos pueden tener hasta 5000 caracteres.',
            'per_archivos.*.file' => 'No se pudo leer uno de los archivos adjuntos.',
            'per_archivos.*.mimes' => 'Los archivos adjuntos deben ser Word, PDF o JPG.',
            'per_archivos.*.max' => 'Cada archivo adjunto puede pesar hasta 20 MB.',
            'per_archivos.*.uploaded' => 'No se pudo subir uno de los archivos adjuntos: puede pesar hasta 20 MB.',
            'per_*.max' => 'Revisá el PER inicial: hay un texto o una lista demasiado larga.',
            'per_*.*.max' => 'Revisá el PER inicial: hay un ítem demasiado largo.',
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Models\Acta;
use App\Models\User;
use App\Rules\LegajoAbierto;
use App\Support\ValidacionActa;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreActaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return array_key_exists($this->tipo(), Acta::TIPOS)
            && (bool) $this->user()?->tieneRol(...Acta::ROLES);
    }

    protected function prepareForValidation(): void
    {
        if (array_key_exists($this->tipo(), Acta::TIPOS)) {
            $this->replace(ValidacionActa::prepararFirmas($this->tipo(), $this->all()));
        }
    }

    /**
     * Todos los campos son opcionales: lo que falte se completa a mano en el acta impresa.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'legajo_id' => ['nullable', 'integer', 'exists:legajos,id', new LegajoAbierto],
            'legajos_adicionales' => ['nullable', 'array', 'max:20'],
            'legajos_adicionales.*' => ['integer', 'distinct', 'exists:legajos,id', new LegajoAbierto],
            'persona_id' => ['nullable', 'integer', 'exists:personas,id'],
            // El profesional responsable: figura como operador/a, firma por el Servicio y es el
            // profesional de la intervención. Al guardar es obligatorio; en el borrador, opcional.
            'profesional_id' => Acta::esAuh($this->tipo())
                ? ['prohibited']
                : [
                    $this->routeIs('actas.store') ? 'required' : 'nullable',
                    'integer',
                    Rule::exists(User::class, 'id')->where(fn ($query) => $query
                        ->whereIn('id', User::query()->profesionalesActivos()->select('id'))),
                ],
        ] + ValidacionActa::reglas($this->tipo());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'legajo_id.exists' => 'El legajo elegido no existe.',
            'legajos_adicionales.max' => 'Podés vincular el acta a 20 legajos como máximo.',
            'legajos_adicionales.*.exists' => 'Uno de los legajos elegidos no existe.',
            'legajos_adicionales.*.distinct' => 'Elegiste el mismo legajo dos veces.',
            'profesional_id.required' => 'Elegí el profesional responsable del acta.',
            'profesional_id.exists' => 'El profesional elegido no es válido o está inactivo.',
        ] + ValidacionActa::mensajes($this->tipo());
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => ValidacionActa::validarFirmas($validator, $this->tipo(), $this->all()),
        ];
    }

    /**
     * Legajos donde se guarda el acta: el principal primero y luego los adicionales, sin repetir.
     *
     * @return array<int, int>
     */
    public function legajoIds(): array
    {
        return collect([$this->input('legajo_id'), ...(array) $this->input('legajos_adicionales', [])])
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Profesional responsable elegido, si se indicó.
     */
    public function profesional(): ?User
    {
        return $this->filled('profesional_id') ? User::query()->find($this->integer('profesional_id')) : null;
    }

    public function tipo(): string
    {
        return (string) $this->route('tipo');
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        return ValidacionActa::datos($this->validated());
    }

    /**
     * @return array<string, array{nombre: string, png: string}>
     */
    public function firmas(): array
    {
        return ValidacionActa::firmas($this->tipo(), $this->all());
    }
}

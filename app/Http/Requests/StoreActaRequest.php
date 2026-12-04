<?php

namespace App\Http\Requests;

use App\Models\Acta;
use App\Support\ValidacionActa;
use Illuminate\Foundation\Http\FormRequest;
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
            'legajo_id' => ['nullable', 'integer', 'exists:legajos,id'],
            'legajos_adicionales' => ['nullable', 'array', 'max:20'],
            'legajos_adicionales.*' => ['integer', 'distinct', 'exists:legajos,id'],
            'persona_id' => ['nullable', 'integer', 'exists:personas,id'],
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
        ] + ValidacionActa::mensajes($this->tipo());
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => ValidacionActa::validarFirmas($validator, $this->tipo(), $this->all()),
            function (Validator $validator) {
                // Un administrativo carga actas de otra persona: tiene que indicar quién es la responsable.
                if (
                    $this->routeIs('actas.store')
                    && ! Acta::esAuh($this->tipo())
                    && $this->user()?->tieneRol('administrativo')
                    && blank($this->input('operador'))
                ) {
                    $validator->errors()->add('operador', 'Indicá quién realizó el acta: es su responsable.');
                }
            },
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

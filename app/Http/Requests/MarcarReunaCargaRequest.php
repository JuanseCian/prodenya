<?php

namespace App\Http\Requests;

use App\Services\Reuna\ReunaDocumentosService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Marca uno o varios elementos como cargados en REUNA (solo admin y administrativo).
 */
class MarcarReunaCargaRequest extends FormRequest
{
    public const MAXIMO_ITEMS = 200;

    public function authorize(): bool
    {
        return (bool) $this->user()?->tieneRol('admin', 'administrativo');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.self::MAXIMO_ITEMS],
            'items.*.tipo' => ['required', 'string', Rule::in(array_keys(ReunaDocumentosService::TIPOS))],
            'items.*.id' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Elegí al menos un elemento.',
            'items.max' => 'Se pueden marcar hasta '.self::MAXIMO_ITEMS.' elementos por vez.',
            'items.*.tipo.in' => 'Hay un elemento de un tipo que no se carga en REUNA.',
        ];
    }

    /**
     * @return list<array{tipo: string, id: int}>
     */
    public function items(): array
    {
        $items = [];

        foreach ((array) $this->validated('items') as $item) {
            $items["{$item['tipo']}-{$item['id']}"] = ['tipo' => (string) $item['tipo'], 'id' => (int) $item['id']];
        }

        return array_values($items);
    }
}

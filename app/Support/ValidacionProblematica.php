<?php

namespace App\Support;

use App\Models\Problematica;
use App\Models\SubProblematica;
use Illuminate\Validation\Rule;

/**
 * Reglas para elegir la problemática de un legajo: una sola problemática, su subproblemática
 * (obligatoria cuando la problemática tiene) y la especificación cuando es «Otros».
 */
class ValidacionProblematica
{
    /**
     * @param  array<string, mixed>  $datos  Datos del request.
     * @return array<string, array<int, mixed>>
     */
    public static function reglas(
        array $datos,
        string $campo = 'problematica_id',
        string $campoSub = 'sub_problematica_id',
        string $campoDetalle = 'problematica_otros',
        bool $requerida = true,
    ): array {
        $problematicaId = (int) ($datos[$campo] ?? 0);

        return [
            $campo => [$requerida ? 'required' : 'nullable', 'integer', Rule::exists(Problematica::class, 'id')->whereNull('deleted_at')],
            $campoSub => [
                Rule::requiredIf(fn (): bool => $requerida && self::tieneSubProblematicas($problematicaId)),
                'nullable',
                'integer',
                Rule::exists(SubProblematica::class, 'id')
                    ->where('problematica_id', $problematicaId)
                    ->whereNull('deleted_at'),
            ],
            $campoDetalle => [
                Rule::requiredIf(fn (): bool => $requerida && $problematicaId !== 0 && $problematicaId === Problematica::idOtros()),
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function mensajes(
        string $campo = 'problematica_id',
        string $campoSub = 'sub_problematica_id',
        string $campoDetalle = 'problematica_otros',
    ): array {
        return [
            "{$campo}.required" => 'Elegí la problemática del legajo.',
            "{$campo}.exists" => 'La problemática elegida no es válida.',
            "{$campoSub}.required" => 'Elegí la subproblemática.',
            "{$campoSub}.exists" => 'La subproblemática no corresponde a la problemática elegida.',
            "{$campoDetalle}.required" => 'Contá brevemente cuál es la problemática «Otros».',
            "{$campoDetalle}.max" => 'La especificación de «Otros» puede tener hasta 255 caracteres.',
        ];
    }

    public static function tieneSubProblematicas(int $problematicaId): bool
    {
        return $problematicaId > 0
            && SubProblematica::query()->where('problematica_id', $problematicaId)->exists();
    }

    /**
     * Problemáticas con sus subproblemáticas, para los selectores.
     *
     * @return array<int, array{id: int, nombre: string, sub_problematicas: array<int, array{id: int, nombre: string}>}>
     */
    public static function catalogo(): array
    {
        return Problematica::query()
            ->with('subProblematicas:id,problematica_id,nombre')
            ->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(fn (Problematica $problematica): array => [
                'id' => $problematica->id,
                'nombre' => $problematica->nombre,
                'sub_problematicas' => $problematica->subProblematicas
                    ->map(fn (SubProblematica $sub): array => ['id' => $sub->id, 'nombre' => $sub->nombre])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }
}

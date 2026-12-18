<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VinculoFamiliar extends Model
{
    public const TIPOS = [
        'hermano/a',
        'primo/a',
        'tío/a',
        'sobrino/a',
        'madre',
        'padre',
        'hijo/a',
        'abuelo/a',
        'nieto/a',
        'tutor/a',
        'referente afectivo',
        'pareja',
        'otro familiar',
        'otro responsable',
    ];

    /**
     * Cómo se nombra el vínculo visto desde la otra persona. Los que faltan son simétricos
     * (hermano/a, primo/a, pareja, referente afectivo, otro familiar).
     *
     * @var array<string, string>
     */
    private const INVERSOS = [
        'madre' => 'hijo/a',
        'padre' => 'hijo/a',
        'abuelo/a' => 'nieto/a',
        'nieto/a' => 'abuelo/a',
        'tío/a' => 'sobrino/a',
        'sobrino/a' => 'tío/a',
        'tutor/a' => 'persona a cargo',
        'otro responsable' => 'persona a cargo',
    ];

    protected $table = 'vinculos_familiares';

    protected $fillable = [
        'grupo_familiar_id',
        'persona_id',
        'persona_relacionada_id',
        'tipo_vinculo',
        'creado_por',
        'desvinculado_en',
        'desvinculado_por',
    ];

    protected function casts(): array
    {
        return ['desvinculado_en' => 'datetime'];
    }

    /**
     * Qué es la otra persona del vínculo para la persona indicada.
     *
     * El tipo se guarda describiendo a `persona_relacionada` respecto de `persona`; visto desde
     * `persona_relacionada` se invierte (madre → hijo/a, tío/a → sobrino/a…). Al invertir «hijo/a»
     * se usa el género de quien se muestra para decir madre o padre.
     */
    public function tipoDesde(int $personaId): string
    {
        if ($personaId === $this->persona_id) {
            return $this->tipo_vinculo;
        }

        if ($this->tipo_vinculo === 'hijo/a') {
            return match ($this->persona?->genero) {
                'F' => 'madre',
                'M' => 'padre',
                default => 'madre/padre',
            };
        }

        return self::INVERSOS[$this->tipo_vinculo] ?? $this->tipo_vinculo;
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(GrupoFamiliar::class, 'grupo_familiar_id');
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    public function personaRelacionada(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_relacionada_id');
    }

    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function desvinculadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'desvinculado_por');
    }
}

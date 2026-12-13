<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Problematica extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'nombre',
        'updated_by',
        'deleted_by',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Problemática genérica que exige especificar cuál es.
     */
    public const NOMBRE_OTROS = 'Otros';

    /**
     * Problemática que habilita la consulta de causas penales en Entramados.
     */
    public const NOMBRE_PENAL_JUVENIL = 'Responsabilidad penal juvenil';

    public function subProblematicas(): HasMany
    {
        return $this->hasMany(SubProblematica::class)->orderBy('nombre');
    }

    public static function idOtros(): ?int
    {
        return static::query()->where('nombre', self::NOMBRE_OTROS)->value('id');
    }

    /**
     * Nombre para mostrar en un legajo, con la especificación de «Otros» si la hay.
     */
    public function etiquetaEnLegajo(): string
    {
        $detalle = $this->pivot?->detalle;
        $subProblematica = $this->pivot?->sub_problematica_id
            ? SubProblematica::withTrashed()->find($this->pivot->sub_problematica_id)?->nombre
            : null;

        return collect([$this->nombre, $subProblematica ?? $detalle])->filter()->join(': ');
    }
}

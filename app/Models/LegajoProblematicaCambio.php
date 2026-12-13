<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cambio de la problemática vigente de un legajo: qué tenía, qué pasó a tener, cuándo, por qué y quién.
 */
class LegajoProblematicaCambio extends Model
{
    protected $table = 'legajo_problematica_cambios';

    protected $fillable = [
        'legajo_id',
        'problematica_anterior_id',
        'sub_problematica_anterior_id',
        'detalle_anterior',
        'problematica_nueva_id',
        'sub_problematica_nueva_id',
        'detalle_nuevo',
        'fecha_cambio',
        'motivo',
        'registrado_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha_cambio' => 'date',
        ];
    }

    /**
     * «Problemática: subproblemática» (o la especificación de «Otros») antes del cambio.
     */
    public function etiquetaAnterior(): ?string
    {
        if ($this->problematicaAnterior === null) {
            return null;
        }

        return collect([$this->problematicaAnterior->nombre, $this->subProblematicaAnterior?->nombre ?? $this->detalle_anterior])
            ->filter()
            ->join(': ');
    }

    public function etiquetaNueva(): string
    {
        return collect([$this->problematicaNueva?->nombre, $this->subProblematicaNueva?->nombre ?? $this->detalle_nuevo])
            ->filter()
            ->join(': ');
    }

    public function legajo(): BelongsTo
    {
        return $this->belongsTo(Legajo::class);
    }

    public function problematicaAnterior(): BelongsTo
    {
        return $this->belongsTo(Problematica::class, 'problematica_anterior_id')->withTrashed();
    }

    public function subProblematicaAnterior(): BelongsTo
    {
        return $this->belongsTo(SubProblematica::class, 'sub_problematica_anterior_id')->withTrashed();
    }

    public function problematicaNueva(): BelongsTo
    {
        return $this->belongsTo(Problematica::class, 'problematica_nueva_id')->withTrashed();
    }

    public function subProblematicaNueva(): BelongsTo
    {
        return $this->belongsTo(SubProblematica::class, 'sub_problematica_nueva_id')->withTrashed();
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}

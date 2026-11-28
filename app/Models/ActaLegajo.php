<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un legajo adicional al que quedó vinculada un acta rápida que ya tenía su
 * primer legajo (ese primero sigue guardado en actas.legajo_id). Las actas
 * que no son de AUH generan su propia copia firmada para cada legajo nuevo
 * (acta_copia_id); las de AUH reutilizan el mismo documento.
 */
class ActaLegajo extends Model
{
    protected $table = 'acta_legajos';

    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $fillable = [
        'acta_id',
        'legajo_id',
        'intervencion_id',
        'acta_copia_id',
        'vinculado_por',
        'vinculado_en',
    ];

    protected function casts(): array
    {
        return ['vinculado_en' => 'datetime'];
    }

    public function acta(): BelongsTo
    {
        return $this->belongsTo(Acta::class, 'acta_id');
    }

    public function legajo(): BelongsTo
    {
        return $this->belongsTo(Legajo::class, 'legajo_id');
    }

    public function actaCopia(): BelongsTo
    {
        return $this->belongsTo(Acta::class, 'acta_copia_id');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Subproblemática de Entramados: detalla la problemática de un legajo.
 */
class SubProblematica extends Model
{
    use SoftDeletes;

    protected $table = 'sub_problematicas';

    protected $fillable = [
        'problematica_id',
        'nombre',
        'updated_by',
        'deleted_by',
    ];

    public function problematica(): BelongsTo
    {
        return $this->belongsTo(Problematica::class);
    }
}

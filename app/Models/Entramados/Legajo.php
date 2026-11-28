<?php

namespace App\Models\Entramados;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Legajo del sistema Entramados (responsabilidad penal juvenil).
 *
 * Modelo de solo lectura sobre la conexión `entramados`, que vive en el
 * mismo servidor que la base de Prodenya. No se usa para escribir datos.
 */
class Legajo extends Model
{
    use SoftDeletes;

    protected $connection = 'entramados';

    protected $table = 'legajo';

    public function causasPenales(): BelongsToMany
    {
        return $this->belongsToMany(
            CausaPenal::class,
            'legajo_causa_penal',
            'legajo_id',
            'causa_penal_id',
        )->withPivot(['IPP', 'fecha', 'descripcion']);
    }
}
